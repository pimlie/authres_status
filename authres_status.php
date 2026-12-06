<?php

/**
 * This plugin displays an icon showing the status
 * of an authentication results header of the message
 *
 * @author pimlie
 * @mail pimlie@hotmail.com
 *
 * based on dkimstatus plugin by Julien vehent - julien@linuxwall.info
 * original plugin from Vladimir Mach - wladik@gmail.com
 *
 * icons by brankic1970: http://brankic1979.com/icons/
 *
 */

class authres_status extends rcube_plugin
{
    public $task = 'mail|settings';

    const STATUS_NOSIG = 1;
    const STATUS_NORES = 2;
    const STATUS_PASS  = 4;
    const STATUS_PARS  = 8;
    const STATUS_THIRD = 16;
    const STATUS_WARN  = 32;
    const STATUS_FAIL  = 64;
    const STATUS_ALL   = 127;

    private static $RFC5451_authentication_methods = [
        "auth",
        "dkim",
        "domainkeys",
        "sender-id",
        "spf",
        "dmarc",
        "arc",
    ];

    // result codes of RFC 8601 section 2.7
    private static $RFC5451_authentication_results = [
        "none"      => self::STATUS_NOSIG,
        "pass"      => self::STATUS_PASS,
        "fail"      => self::STATUS_FAIL,
        "policy"    => self::STATUS_FAIL,
        "neutral"   => self::STATUS_NOSIG, // same as none (RFC 7208 section 8.2, RFC 8601 section 2.7.1)
        "temperror" => self::STATUS_WARN,
        "permerror" => self::STATUS_FAIL,
        "hardfail"  => self::STATUS_FAIL,
        "softfail"  => self::STATUS_WARN,
        "timeout"   => self::STATUS_WARN, // not in the RFC, but used by Outlook, eg 'dkim=timeout (key query timeout)'
    ];

    private static $RFC5451_ptypes = ["smtp", "header", "body", "policy"];
    private static $RFC5451_properties = ["auth", "d", "i", "from", "sender", "iprev", "mailfrom", "helo"];

    private $override;
    private $img_status;
    private $trusted_mtas = [];
    private $max_header_size = 65536;

    public function init()
    {
        $this->add_texts('localization');

        $rcmail = rcmail::get_instance();
        $this->load_config();

        if ($rcmail->task == 'mail') {
            $this->add_hook('storage_init', [$this, 'storage_init']);
            $this->add_hook('messages_list', [$this, 'messages_list']);
            $this->add_hook('message_headers_output', [$this, 'message_headers']);
            $this->add_hook('template_object_messagesummary', [$this, 'message_summary']);

            if ($rcmail->config->get('enable_authres_status_column')) {
                $this->include_script('authres_status.js');
            }

            $this->trusted_mtas = array_filter((array)$rcmail->config->get('trusted_mtas'));
            $this->max_header_size = (int)$rcmail->config->get('authres_status_max_header_size', $this->max_header_size);
        } elseif ($rcmail->task == 'settings') {
            $dont_override = (array)$rcmail->config->get('dont_override');

            $this->override = [
                'column'        => !in_array('enable_authres_status_column', $dont_override),
                'statuses'      => !in_array('show_statuses', $dont_override),
                'trusted_mtas'    => !in_array('trusted_mtas', $dont_override),
            ];

            // only has the icon of our settings section, a skin can also have none
            $css = $this->local_skin_path() . '/authres_status.css';
            if (is_file($this->home . '/' . $css) || is_file(RCUBE_INSTALL_PATH . $css)) {
                $this->include_stylesheet($css);
            }

            if (in_array(true, $this->override)) {
                $this->add_hook('preferences_list', [$this, 'preferences_list']);
                $this->add_hook('preferences_sections_list', [$this, 'preferences_section']);
                $this->add_hook('preferences_save', [$this, 'preferences_save']);
            }
        }
    }

    public function storage_init($p)
    {
        $p['fetch_headers'] = trim(($p['fetch_headers'] ?? '') . ' ' . strtoupper('Authentication-Results') . ' ' . strtoupper('DKIM-Signature') . ' ' . strtoupper('DomainKey-Signature'));
        return $p;
    }

    public function preferences_list($args)
    {
        if ($args['section'] == 'authres_status') {
            $rcmail = rcmail::get_instance();

            if ($this->override['column']) {
                $input = new html_checkbox([
                    'name' => '_enable_authres_status_column',
                    'id' => 'enable_authres_status_column',
                    'value' => 1,
                ]);
                $args['blocks']['authrescolumn'] = [
                    'name' => rcube::Q($this->gettext('title_enable_column')),
                    'options' => [
                        'enable' => [
                            'title' => html::label('enable_authres_status_column', rcube::Q($this->gettext('label_enable_column'))),
                            'content' => $input->show($rcmail->config->get('enable_authres_status_column')),
                        ],
                    ],
                ];
            }

            if ($this->override['trusted_mtas']) {
                $input = new html_inputfield([
                    'name' => '_trusted_mtas',
                    'id' => 'trusted_mtas',
                ]);
                $args['blocks']['authrestrusted'] = [
                    'name' => rcube::Q($this->gettext('title_trusted_mtas')),
                    'options' => [
                        'trusted_mtas' => [
                            'title' => html::label('trusted_mtas', rcube::Q($this->gettext('label_trusted_mtas'))),
                            'content' => $input->show(implode(",", (array)$rcmail->config->get('trusted_mtas'))),
                        ],
                    ],
                ];
            }

            if ($this->override['statuses']) {
                $show_statuses = $this->show_statuses();
                $args['blocks']['authresstatus'] = [
                    'name' => rcube::Q($this->gettext('title_include_status')),
                    'options' => [],
                ];

                foreach ([1, 2, 4, 8, 16, 32, 64] as $status) {
                    $input = new html_checkbox([
                        'name' => '_show_statuses[]',
                        'id' => 'enable_authres_status_' . $status,
                        'value' => $status,
                    ]);
                    $args['blocks']['authresstatus']['options']['enable' . $status] = [
                        'title' => html::label('enable_authres_status_' . $status, rcube::Q($this->gettext('label_include_status' . $status))),
                        'content' => $input->show($show_statuses & $status),
                    ];
                }
            }
        }

        return $args;
    }

    public function preferences_section($args)
    {
        $args['list']['authres_status'] = [
            'id' => 'authres_status',
            'section' => $this->gettext('section_title')
        ];

        return $args;
    }

    public function preferences_save($args)
    {
        if ($args['section'] == 'authres_status') {
            $args['prefs']['enable_authres_status_column'] = rcube_utils::get_input_value('_enable_authres_status_column', rcube_utils::INPUT_POST) == 1;

            $trusted_mtas = array_map('trim', explode(",", rcube_utils::get_input_string('_trusted_mtas', rcube_utils::INPUT_POST)));
            $args['prefs']['trusted_mtas'] = array_diff($trusted_mtas, [""]);

            // browsers don't send unchecked boxes
            $args['prefs']['show_statuses'] = array_sum(array_map('intval', (array)rcube_utils::get_input_value('_show_statuses', rcube_utils::INPUT_POST)));
        }

        return $args;
    }

    private function show_statuses()
    {
        return (int)rcmail::get_instance()->config->get('show_statuses', self::STATUS_ALL);
    }

    public function messages_list($p)
    {
        if (!empty($p['messages'])) {
            $rcmail = rcmail::get_instance();
            if ($rcmail->config->get('enable_authres_status_column')) {
                $authres_flags = [];

                $show_statuses = $this->show_statuses();
                $search_set = $rcmail->storage->get_search_set();
                foreach ($p['messages'] as $message) {
                    $img_status = $this->get_authentication_status($message, $show_statuses);
                    // the rows of a search in multiple folders get the folder added to their uid
                    $uid = $message->uid . (empty($search_set[1]->multi) ? '' : '-' . $message->folder);
                    $authres_flags[$uid] = $img_status;
                }

                $rcmail->output->set_env('authres_flags', $authres_flags);
            }
        }

        return $p;
    }

    public function message_headers($p)
    {
        // also called for attached messages, their headers have no uid
        if (!empty($p['headers']->uid)) {
            // this method is executed more than once, so let's cache the result
            if (!isset($this->img_status)) {
                $this->img_status = $this->get_authentication_status($p['headers'], $this->show_statuses());
            }

            if (isset($p['output']['from'])) {
                $p['output']['from']['value'] = $this->img_status . $p['output']['from']['value'];
                $p['output']['from']['html'] = true;
            }
        }

        return $p;
    }

    public function message_summary($p)
    {
        // the tooltip can contain $1 or \1
        return ['content' => preg_replace('/(<span>.*?)(<span class="adr">)/', '$1' . addcslashes((string)$this->img_status, '\\$') . ' $2 ', $p['content'])];
    }

    /* See https://www.rfc-editor.org/rfc/rfc8601
    */
    public function rfc5451_extract_authresheader($headers)
    {
        if (!is_array($headers)) {
            $headers = [$headers];
        }

        // without trusted_mtas only the authserv-id of the newest header is trusted, older headers can be added by the sender (RFC 8601 section 5)
        $trusted_mtas = array_map('strtolower', $this->trusted_mtas);
        $results = [];
        $size = 0;
        foreach ($headers as $header) {
            // real headers are only a few kB, the first ones are added by our own mta
            $size += strlen($header);
            if ($size > $this->max_header_size) {
                break;
            }

            // split on ; but not within a comment or quoted string (RFC 5322 section 3.2.2 and 3.2.4), eg 'dkim=pass    (1024-bit key; insecure key)' should be matched as one
            // comments are replaced by spaces in $resinfos, $header_parts keeps them for the title
            $header_parts = $resinfos = [''];
            $n = $depth = 0;
            $quoted = $escaped = false;
            for ($i = 0, $len = strlen($header); $i < $len; $i++) {
                $char = $header[$i];
                $in_comment = $depth;
                if ($escaped) {
                    $escaped = false;
                } elseif ($char === '\\') {
                    $escaped = $depth || $quoted;
                } elseif ($char === '"' && !$depth) {
                    $quoted = !$quoted;
                } elseif ($char === '(' && !$quoted) {
                    $depth++;
                } elseif ($char === ')' && $depth) {
                    $depth--;
                } elseif ($char === ';' && !$depth && !$quoted) {
                    $n++;
                    $header_parts[$n] = $resinfos[$n] = '';
                    continue;
                }

                $header_parts[$n] .= $char;
                $resinfos[$n] .= $depth || $in_comment ? ' ' : $char;
            }

            // the header starts with an authserv-id, optionally followed by a version (RFC 8601 section 2.5)
            $authserv_id = preg_match('/^[ \t\r\n]*("?)([^\x00-\x20"\x7f]+)\1([ \t\r\n]+\d+)?[ \t\r\n]*$/', $resinfos[0], $m) ? strtolower($m[2]) : '';
            if (!$trusted_mtas) {
                $trusted_mtas = [$authserv_id];
            }

            // a comment or quoted string which is not closed could hide a result
            if ($depth || $quoted) {
                continue;
            }

            // @example.com trusts example.com and all its subdomains
            $trusted = in_array($authserv_id, $trusted_mtas, true)
                || ($authserv_id !== '' && array_filter($trusted_mtas, fn($mta) => str_starts_with($mta, '@') && str_ends_with('.' . $authserv_id, '.' . substr($mta, 1))));
            if ($trusted) {
                foreach ($resinfos as $n => $resinfo) {
                    if (preg_match('/^\s*((' . implode("|", self::$RFC5451_authentication_methods) . ')\s*(?:\/\s*1\s*)?=\s*(' . implode("|", array_keys(self::$RFC5451_authentication_results)) . ')(?![\w-])\s*)/i', $resinfo, $m, PREG_OFFSET_CAPTURE)) {
                        $parsed_resinfo = [
                            'title'  => substr(trim(substr($header_parts[$n], $m[1][1], strlen($m[1][0]))), 0, 200),
                            'method' => strtolower($m[2][0]),
                            'result' => strtolower($m[3][0]),
                            'props'  => []
                        ];

                        // only match a property at the start of a word, eg 'header.s=header.d=example.com' and 'reason="no header.d=example.com"' have no header.d
                        $propspec = substr($resinfo, strlen($m[0][0]));
                        if (preg_match_all('/\G\s*(?:(' . implode("|", self::$RFC5451_ptypes) . ')\s*\.\s*(' . implode("|", self::$RFC5451_properties) . ')\s*=\s*)?((?:"(?:[^"\\\\]++|\\\\.)*+"|[^\s"]++)++)/is', $propspec, $m)) {
                            foreach (array_filter($m[1]) as $k => $ptype) {
                                // a quoted value is used without the quotes
                                $parsed_resinfo['props'][strtolower($ptype)][strtolower($m[2][$k])] = preg_replace('/^"([^"\\\\]*)"$/', '$1', $m[3][$k]);
                            }
                        }

                        $results[] = $parsed_resinfo;
                    }
                }
            }
        }

        return $results;
    }

    public function get_authentication_status($headers, $show_statuses = self::STATUS_ALL)
    {
        $dmarcFailed = false;
        $title = $thirdTitle = '';

        // Extract emailaddress from From: header
        $from = rcube_mime::decode_address_list((string) $headers->from, null, false);
        $authorEmails = array_unique(array_map(fn($address) => strtolower($address['mailto'] ?? ''), $from));
        $authorDomains = array_unique(array_map(fn($email) => explode('@', $email, 2)[1] ?? '', $authorEmails));

        // From can have more than one address (RFC 5322 section 3.6.2), but mail clients don't send that and receivers may reject it (RFC 7489 section 6.6.1)
        // it can be used to show a spoofed second author next to a valid signature, so only check the domain when all addresses have the same domain
        if (count($authorEmails) == 1) {
            $authorEmail = reset($authorEmails);
        } elseif (count($authorDomains) == 1) {
            $authorEmail = '@' . reset($authorDomains);
        } else {
            $authorEmail = '';
        }

        $hasAuthenticationResultHeaders = (bool) isset($headers->others['authentication-results']);
        if ($hasAuthenticationResultHeaders) {
            $results = $this->rfc5451_extract_authresheader($headers->others['authentication-results']);
            $status = 0;

            // a failed signature is the same as no signature (RFC 8601 section 2.7.1), so it doesn't matter when another signature of the author passed, eg an ed25519 next to an rsa signature
            $isAuthorSigned = (bool) array_filter($results, fn($result) => in_array($result['method'], ['dkim', 'domainkeys']) && $result['result'] === 'pass' && self::check_author($result, $authorEmail)[1]);

            foreach ($results as $result) {
                $resultStatus = self::$RFC5451_authentication_results[$result['result']] ?? self::STATUS_FAIL;
                [$pvalue, $isAuthorValid] = self::check_author($result, $authorEmail);

                // a result which didn't pass for another domain says nothing about the author (RFC 8601 section 2.7.1)
                if ($resultStatus !== self::STATUS_PASS && $pvalue && !$isAuthorValid) {
                    continue;
                }

                if ($resultStatus !== self::STATUS_PASS && $isAuthorSigned && in_array($result['method'], ['dkim', 'domainkeys'])) {
                    continue;
                }

                if ($result['method'] === 'dmarc' && !$dmarcFailed) {
                    $dmarcFailed = $result['result'] === 'fail';
                }

                /* Verify if its an author's domain signature or a third party
                */
                if ($resultStatus === self::STATUS_PASS) {
                    if (!$isAuthorValid) {
                        $resultStatus = self::STATUS_THIRD;
                        $thirdTitle .= $thirdTitle ? '; ' : '';

                        // eg arc and sender-id have no domain
                        if ($pvalue) {
                            $thirdTitle .= ($thirdTitle ? $this->gettext('for') . ' ' : '') . $pvalue . ' ';
                        }

                        $thirdTitle .= $this->gettext('by') . ' ' . $result['title'];
                    }
                }

                if ($resultStatus !== self::STATUS_THIRD) {
                    $title .= ($title ? '; ' : '') . $result['title'];
                }

                // none only counts when there are no other results
                $status |= $resultStatus & ~self::STATUS_NOSIG;
            }

            if (!$status) {
                $status = self::STATUS_NOSIG;
            }
        } elseif (($headers->others['dkim-signature'] ?? null) || ($headers->others['domainkey-signature'] ?? null)) {
            $status = self::STATUS_NORES;
        } else {
            $status = self::STATUS_NOSIG;
        }

        if ($status == self::STATUS_NOSIG) {
            $image = 'status_nosig.png';
            $label = 'nosignature';
        } elseif ($status == self::STATUS_NORES) {
            $image = 'status_nores.png';
            $label = 'noauthresults';
        } elseif (($status == self::STATUS_PASS) || ($status == self::STATUS_PASS + self::STATUS_THIRD)) {
            $status = self::STATUS_PASS;
            $image = 'status_pass.png';
            $label = 'signaturepass';
        } else {
            // at least one auth method was passed, show partial pass
            // unless DMARC failed, then we should fail all auth
            // (see https://github.com/pimlie/authres_status/issues/68)
            if (($status & self::STATUS_PASS) && !$dmarcFailed) {
                $status = self::STATUS_PARS;
                $image = 'status_partial_pass.png';
                $label = 'partialpass';
            } elseif ($status >= self::STATUS_FAIL) {
                $status = self::STATUS_FAIL;
                $image = 'status_fail.png';
                $label = 'invalidsignature';
            } elseif ($status >= self::STATUS_WARN) {
                $status = self::STATUS_WARN;
                $image = 'status_warn.png';
                $label = 'temporaryinvalid';
            } elseif ($status >= self::STATUS_THIRD) {
                $title = $thirdTitle;
                $image = 'status_third.png';
                $label = 'thirdparty';
            }
        }

        if ($show_statuses & $status) {
            // not every translation ends with a space
            $title = trim(trim($this->gettext($label)) . ' ' . $title);
            return html::img([
                'src' => $this->image_url($image),
                // screen readers read the alt text, not always the title
                'alt' => $title,
                'title' => $title,
                'class' => 'authres-status-img authres-status-' . $label,
            ]) . ' ';
        }

        return '';
    }

    // returns the domain (or address for auth) a passed result is for, and whether that is the author's
    public static function check_author($result, $authorEmail)
    {
        $authorDomain = explode('@', $authorEmail, 2)[1] ?? '';
        $header = array_map('strtolower', $result['props']['header'] ?? []);
        $smtp = array_map('strtolower', $result['props']['smtp'] ?? []);
        $pvalue = ''; // pvalue refers to the definition in RFC 8601 section 2.2

        if ($result['method'] === 'dkim' || $result['method'] === 'domainkeys') {
            // d is required, but still not always present (RFC 6376 section 3.5)
            $pvalue = $header['d'] ?? $header['i'] ?? '';
        } elseif ($result['method'] === 'dmarc') {
            // from is used with dmarc results (RFC 7489 section 11.2)
            $pvalue = $header['from'] ?? '';
        } elseif ($result['method'] === 'spf') {
            // helo is checked when mailfrom is missing or empty, eg for bounces (RFC 7208 section 2.3 and 2.4)
            $pvalue = trim($smtp['mailfrom'] ?? '', '<>') ?: ($smtp['helo'] ?? '');
        } elseif ($result['method'] === 'auth') {
            // mailfrom is only the AUTH parameter of MAIL FROM, it never replaces who logged in (RFC 4954)
            $pvalue = $smtp['auth'] ?? $smtp['mailfrom'] ?? '';

            return [$pvalue, $authorDomain && $pvalue === $authorEmail];
        }

        // i and mailfrom can be an address, domains are compared in their ascii form (RFC 8616)
        $pvalue = rcube_utils::idn_to_ascii(preg_replace('/^.*@/', '', $pvalue));
        $authorDomain = rcube_utils::idn_to_ascii($authorDomain);

        // the author can also use a subdomain of the signing domain, a simpler form of relaxed alignment (RFC 7489 section 3.1.1)
        return [$pvalue, $pvalue && ($pvalue === $authorDomain || str_ends_with($authorDomain, '.' . $pvalue))];
    }

    protected function image_url($image)
    {
        $path = $this->urlbase . 'images/' . $image;

        if (method_exists($this->api->output, 'asset_url')) {
            return $this->api->output->asset_url($path);
        }

        // the json output has no asset_url, 1.7 (also -rc and -git) serves plugin files by static.php
        return (version_compare(RCUBE_VERSION, '1.6.99', '>') ? 'static.php/' : '') . $path;
    }
}
