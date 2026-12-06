<?php

/**
 * This plugin displays an icon showing the status
 * of an authentication results header of the message
 *
 * @version 0.7.1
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

    private static $RFC5451_authentication_methods = array(
        "auth",
        "dkim",
        "domainkeys",
        "sender-id",
        "spf",
        "dmarc",
        "arc",
    );

    private static $RFC5451_authentication_results = array(
        "none"      => self::STATUS_NOSIG,
        "pass"      => self::STATUS_PASS,
        "fail"      => self::STATUS_FAIL,
        "policy"    => self::STATUS_FAIL,
        "neutral"   => self::STATUS_WARN,
        "temperror" => self::STATUS_WARN,
        "permerror" => self::STATUS_FAIL,
        "hardfail"  => self::STATUS_FAIL,
        "softfail"  => self::STATUS_WARN
    );

    private static $RFC5451_ptypes = array("smtp", "header", "body", "policy");
    private static $RFC5451_properties = array("auth", "d", "i", "from", "sender", "iprev", "mailfrom", "helo");

    private $override;
    private $img_status;
    private $message_headers_done = false;
    private $trusted_mtas = [];

    public function init()
    {
        $this->add_texts('localization', true);

        $rcmail = rcmail::get_instance();
        $this->load_config();

        $this->add_hook('storage_init', array($this, 'storage_init'));
        $this->add_hook('messages_list', array($this, 'messages_list'));
        $this->add_hook('message_headers_output', array($this, 'message_headers'));
        $this->add_hook('template_object_messagesummary', array($this, 'message_summary'));

        $dont_override = $rcmail->config->get('dont_override', array());

        $this->override = array(
            'list_cols'     => !in_array('list_cols', $dont_override),
            'column'        => !in_array('enable_authres_status_column', $dont_override),
            'fallback'      => !in_array('use_fallback_verifier', $dont_override),
            'statuses'      => !in_array('show_statuses', $dont_override),
            'trusted_mtas'    => !in_array('trusted_mtas', $dont_override),
        );

        if ($this->override['list_cols']) {
            $this->include_stylesheet($this->local_skin_path() . '/authres_status.css');
            if ($rcmail->config->get('enable_authres_status_column')) {
                $this->include_script('authres_status.js');
            }

            if ($this->override['column'] || $this->override['fallback'] || $this->override['statuses']) {
                $this->add_hook('preferences_list', array($this, 'preferences_list'));
                $this->add_hook('preferences_sections_list', array($this, 'preferences_section'));
                $this->add_hook('preferences_save', array($this, 'preferences_save'));
            }
        }

        $this->trusted_mtas = $rcmail->config->get('trusted_mtas', array());
    }

    public function storage_init($p)
    {
        $p['fetch_headers'] = trim(($p['fetch_headers'] ?? '') . ' ' . strtoupper('Authentication-Results') . ' ' . strtoupper('X-DKIM-Authentication-Results') . ' ' . strtoupper('X-Spam-Status') . ' ' . strtoupper('DKIM-Signature') . ' ' . strtoupper('DomainKey-Signature'));
        return $p;
    }

    public function preferences_list($args)
    {
        if ($args['section'] == 'authres_status') {
            $rcmail = rcmail::get_instance();

            if ($this->override['column'] || $this->override['fallback']) {
                $args['blocks']['authrescolumn']['name'] = $this->gettext('title_enable_column');

                if ($this->override['column']) {
                    $args['blocks']['authrescolumn']['options']['enable']['title'] = $this->gettext('label_enable_column');
                    $input = new html_checkbox(array('name' => '_enable_authres_status_column', 'id' => 'enable_authres_status_column', 'value' => 1));
                    $args['blocks']['authrescolumn']['options']['enable']['content'] = $input->show($rcmail->config->get('enable_authres_status_column'));
                }

                if ($this->override['fallback']) {
                    $args['blocks']['authrescolumn']['options']['fallback']['title'] = $this->gettext('label_fallback_verifier');
                    $input = new html_checkbox(array('name' => '_use_fallback_verifier', 'id' => 'use_fallback_verifier', 'value' => 1));
                    $args['blocks']['authrescolumn']['options']['fallback']['content'] = $input->show($rcmail->config->get('use_fallback_verifier'));
                }
            }

            if ($this->override['trusted_mtas']) {
                $args['blocks']['authrestrusted']['name'] = $this->gettext('title_trusted_mtas');
                
                $args['blocks']['authrestrusted']['options']['trusted_mtas']['title'] = $this->gettext('label_trusted_mtas');
                $input = new html_inputfield(array('name' => '_trusted_mtas', 'id' => 'trusted_mtas'));
                $args['blocks']['authrestrusted']['options']['trusted_mtas']['content'] = $input->show(implode(",", (array)$rcmail->config->get('trusted_mtas')));
            }

            if ($this->override['statuses']) {
                $statuses = array(1, 2, 4, 8, 16, 32, 64);
                $show_statuses = $rcmail->config->get('show_statuses');
                if ($show_statuses === null) {
                    $show_statuses = array_sum($statuses) - self::STATUS_NOSIG;
                }

                foreach ($statuses as $status) {
                    $args['blocks']['authresstatus']['name'] = $this->gettext('title_include_status');

                    $args['blocks']['authresstatus']['options']['enable' . $status]['title'] = $this->gettext('label_include_status' . $status);
                    $input = new html_checkbox(array('name' => '_show_statuses[]', 'id' => 'enable_authres_status_' . $status, 'value' => $status));
                    $args['blocks']['authresstatus']['options']['enable' . $status]['content'] = $input->show(($show_statuses & $status));
                }
            }
        }

        return $args;
    }

    public function preferences_section($args)
    {
        $args['list']['authres_status'] = array(
            'id' => 'authres_status',
            'section' => rcube_utils::rep_specialchars_output($this->gettext('section_title'))
        );

        return $args;
    }

    public function preferences_save($args)
    {
        if ($args['section'] == 'authres_status') {
            $args['prefs']['enable_authres_status_column'] = isset($_POST["_enable_authres_status_column"]) && $_POST["_enable_authres_status_column"] == 1;
            $list_cols = rcmail::get_instance()->config->get('list_cols');

            $args['prefs']['use_fallback_verifier'] = isset($_POST["_use_fallback_verifier"]) && $_POST["_use_fallback_verifier"] == 1;

            if (isset($_POST['_trusted_mtas'])) {
                $trusted_mtas = array_map(function($value) {
                    return trim($value);
                }, explode(",", $_POST["_trusted_mtas"]));

                $args['prefs']['trusted_mtas'] = array_diff($trusted_mtas, array(""));
            } else {
                $args['prefs']['trusted_mtas'] = array();
            }

            if (!is_array($list_cols)) {
                $list_cols = array();
            }

            if ($args['prefs']['enable_authres_status_column']) {
                if (!in_array('authres_status', $list_cols)) {
                    $list_cols[] = 'authres_status';
                }
            } else {
                $list_cols = array_diff($list_cols, array('authres_status'));
            }

            $args['prefs']['list_cols'] = $list_cols;

            if (is_array($_POST["_show_statuses"])) {
                $args['prefs']['show_statuses'] = (int)array_sum($_POST["_show_statuses"]);
            }
        }

        return $args;
    }

    public function messages_list($p)
    {
        if (!empty($p['messages'])) {
            $rcmail = rcmail::get_instance();
            if ($rcmail->config->get('enable_authres_status_column')) {
                $layout = $rcmail->config->get('layout');
                if ($layout == 'widescreen') {
                    $authres_flags = array();
                }

                $show_statuses = (int)$rcmail->config->get('show_statuses');
                foreach ($p['messages'] as $index => $message) {
                    $img_status = $this->get_authentication_status($message, $show_statuses, $message->uid);

                    if ($layout == 'widescreen') {
                        $authres_flags[$message->uid] = $img_status;
                    } else {
                        $p['messages'][$index]->list_cols['authres_status'] = $img_status;
                    }
                }

                if ($layout == 'widescreen') {
                    $rcmail->output->set_env('authres_flags', $authres_flags);
                }
            }
        }

        return $p;
		}
		
		private function populate_message_headers($p){
        /* We only have to check the headers once and this method is executed more than once,
        /* so let's cache the result
        */
        if (!$this->message_headers_done) {
            $this->message_headers_done = true;

            $show_statuses = (int)rcmail::get_instance()->config->get('show_statuses');
            $this->img_status = $this->get_authentication_status($p['headers'], $show_statuses, (int)$_GET["_uid"]);
        }
	}
    public function message_headers($p)
    {
        $this->populate_message_headers($p);

        $p['output']['from']['value'] = $this->img_status . $p['output']['from']['value'];
        $p['output']['from']['html'] = true;

        return $p;
    }
	
	public function message_summary($p){
	return array('content' => preg_replace('/(<span>.*)(<span class="adr">)/', '$1' . $this->img_status . ' $2 ', $p['content']));
	}
	
    /* See https://tools.ietf.org/html/rfc5451
    */
    public function rfc5451_extract_authresheader($headers)
    {
        if (!is_array($headers)) {
            $headers = array($headers);
        }

        //rfc2822 token setup
        $crlf        = "(?:\r\n)";
        $wsp         = "[\t ]";
        $text        = "[\\x01-\\x09\\x0B\\x0C\\x0E-\\x7F]";
        $quoted_pair = "(?:\\\\$text)";
        $fws         = "(?:(?:$wsp*$crlf)?$wsp+)";
        $ctext       = "[\\x01-\\x08\\x0B\\x0C\\x0E-\\x1F" . "!-'*-[\\]-\\x7F]";
        $comment     = "(\\((?:$fws?(?:$ctext|$quoted_pair|(?1)))*" . "$fws?\\))";
        $cfws        = "(?:(?:$fws?$comment)*(?:(?:$fws?$comment)|$fws))" . "?";
        $atom        = "[a-z0-9!#$%&\'*+-\/=?^_`{|}~]+";

        $results = array();
        foreach ($headers as $header) {
            $authservid = false;
            if (preg_match('/^' . $cfws . '((?=.{1,254}$)((?=[a-z0-9-]{1,63}\.)(xn--)?[a-z0-9]+(-[a-z0-9]+)*\.)+[a-z]{2,63}(\/[^\s]*)?)' . $cfws . '(\(.*?\))?' . $cfws . ';/i', trim($header), $m)) {
                $authservid = $m[3];
                $header = substr($header, strlen($m[0]));
            } elseif (count($this->trusted_mtas) && preg_match(
                '/^' . $cfws . '(?<authservid>[^\s;()]+)(?:' . $cfws . '[0-9]+)?'
                    . $cfws . '(\(.*?\))?' . $cfws . ';/i',
                trim($header),
                $m
            )) {
                // RFC 8601 allows any token as authserv-id, optionally followed by a version.
                // Only needed here to compare it with trusted_mtas.
                $authservid = $m['authservid'];
                $header = substr($header, strlen($m[0]));
            }

            // With trusted_mtas set, a header is only trusted if its authserv-id could be read and
            // is in the list. Anything else may have been added by the sender, so fail closed.
            $trusted = $authservid !== false && in_array($authservid, $this->trusted_mtas, true);
            if (!count($this->trusted_mtas) || $trusted) {
                $resinfos = array();
                $header_parts = explode(";", $header);
                while (count($header_parts)) {
                    $header_part = array_shift($header_parts);

                    // check whether part is not from within comment, eg 'dkim=pass    (1024-bit key; insecure key)' should be matched as one
                    if (preg_match('/\([^)]*$/', $header_part)) {
                        $resinfos[] = trim($header_part . ';' . array_shift($header_parts));
                    } else {
                        $resinfos[] = trim($header_part);
                    }
                }

                foreach ($resinfos as $resinfo) {
                    if (preg_match('/^(' . implode("|", self::$RFC5451_authentication_methods) . ')' . $cfws . '=' . $cfws . '(' . implode("|", array_keys(self::$RFC5451_authentication_results)) . ')' . $cfws . '(\(.*?\))?/i', $resinfo, $m, PREG_OFFSET_CAPTURE)) {
                        $parsed_resinfo = array(
                            'title'  => trim($m[0][0]),
                            'method' => $m[1][0],
                            'result' => $m[6][0],
                            'reason' => isset($m[7]) ? $m[7][0] : '',
                            'props'  => array()
                        );

                        $propspec = trim(($m[0][1] > 0 ? substr($resinfo, 0, $m[0][1]) : '') . substr($resinfo, strlen($m[0][0])));
                        if ($propspec) {
                            if (preg_match_all('/(' . implode("|", self::$RFC5451_ptypes) . ')' . $cfws . '\.' . $cfws . '(' . implode("|", self::$RFC5451_properties) . ')' . $cfws . '=' . $cfws . '([^\s]*)/i', $propspec, $m)) {
                                foreach ($m[0] as $k => $v) {
                                    if (!isset($parsed_resinfo['props'][$m[1][$k]])) {
                                        $parsed_resinfo['props'][$m[1][$k]] = array();
                                    }

                                    $parsed_resinfo['props'][$m[1][$k]] [$m[6][$k]] = $m[11][$k];
                                }
                            }
                        }

                        $results[] = $parsed_resinfo;
                    }
                }
            }
        }

        return $results;
    }

    public function get_authentication_status($headers, $show_statuses = 0, $uid = 0)
    {
        $dmarcFailed = false;
        /* If dkimproxy did not find a signature, stop here
        */
        if (($results = ($headers->others['x-dkim-authentication-results'] ?? '')) && strpos($results, 'none') !== false) {
            $status = self::STATUS_NOSIG;
        } else {
            $hasAuthenticationResultHeaders = (bool) isset($headers->others['authentication-results']);
            if ($hasAuthenticationResultHeaders) {
                $results = $this->rfc5451_extract_authresheader($headers->others['authentication-results']);
                $status = 0;
                $title = '';

                foreach ($results as $result) {
                    $status = $status | (self::$RFC5451_authentication_results[$result['result']] ?? self::STATUS_FAIL);
                    $title .= ($title ? '; ' : '') . $result['title'];

                    if ($result['method'] === 'dmarc' && !$dmarcFailed) {
                        $dmarcFailed = $result['result'] === 'fail';
                    }
                }

                if ($status === self::STATUS_PASS || $status === self::STATUS_THIRD) {
                    // Extract emailaddress from From: header
                    $authorEmail = '';
                    $authorDomain = '';

                    // Use Roundcube's address parser on the raw header, so that every valid
                    // form counts: "Name <user@example.com>", "<user@example.com>" and a bare
                    // "user@example.com" (RFC 5322, section 3.4)
                    $from = rcube_mime::decode_address_list((string) $headers->from, 1, false);
                    $authorEmail = $from[1]['mailto'] ?? '';

                    if (str_contains($authorEmail, '@')) {
                        $authorDomain = explode('@', $authorEmail, 2)[1];
                    }

                    if ($authorDomain) {
                        $title = '';
                        $authorDomainFound = false;

                        /* Verify if its an author's domain signature or a third party
                        */
                        foreach ($results as $result) {
                            if (
                                !in_array($result['method'], ['auth', 'dkim', 'dmarc', 'domainkeys'])
                                || !is_array($result['props'])
                            ) {
                                continue;
                            }

                            if ($result['method'] === 'auth') {
                                $method_props = $result['props']['smtp'] ?? '';
                            } else {
                                $method_props = $result['props']['header'];
                            }

                            if (!isset($method_props)) {
                                continue;
                            }

                            $pvalue = ''; // pvalue refers to the definition in RFC-5451 (p10)

                            if (isset($method_props['d'])) {
                                // d is required, but still not always present
                                $pvalue = $method_props['d'];
                            } elseif (isset($method_props['i'])) {
                                $pvalue = substr($method_props['i'], strpos($method_props['i'], '@') + 1);
                            } elseif ($result['method'] === 'dmarc' && isset($method_props['from'])) {
                                // from is used with dmarc results
                                $pvalue = $method_props['from'];
                            } elseif ($result['method'] === 'auth' && isset($method_props['mailfrom'])) {
                                // mailfrom is used with smtp.auth results (RFC-4954)
                                $pvalue = $method_props['mailfrom'];
                            }

                            $isAuthorValid = false;
                            if ($result['method'] === 'auth') {
                                $isAuthorValid = $pvalue === $authorEmail;
                            } else {
                                $isAuthorValid = $pvalue === $authorDomain;

                                if (!$isAuthorValid) {
                                    // Check if authorDomain is a subdomain of the signee
                                    $isAuthorValid = str_ends_with($authorDomain, '.' . str_replace('@', '', $pvalue));
                                }
                            }

                            if ($isAuthorValid) {
                                $authorDomainFound = true;

                                if ($status != self::STATUS_PASS) {
                                    $status = self::STATUS_PASS;
                                    $title = $result['title'];
                                } else {
                                    $title.= ($title ? '; ' : '') . $result['title'];
                                }
                            } else {
                                if ($status == self::STATUS_THIRD) {
                                    $title .= '; ' . $this->gettext('for') . ' ' . $pvalue . ' ' . $this->gettext('by') . ' ' . $result['title'];
                                } elseif (!$authorDomainFound) {
                                    $status = self::STATUS_THIRD;
                                    $title = $pvalue . ' ' . $this->gettext('by') . ' ' . $result['title'];
                                }
                            }
                        }
                    } elseif ($status === self::STATUS_PASS) {
                        // Without the author's domain the signature cannot be shown as the
                        // author's own, so do not report it as a pass
                        $status = self::STATUS_THIRD;
                    }
                }

                if (!$status) {
                    $status = self::STATUS_NOSIG;
                }

                /* Check for spamassassin's X-Spam-Status
                */
            } elseif ($headers->others['x-spam-status'] ?? null) {
                $status = self::STATUS_NOSIG;

                /* DKIM_* are defined at: http://search.cpan.org/~kmcgrail/Mail-SpamAssassin-3.3.2/lib/Mail/SpamAssassin/Plugin/DKIM.pm */
                $results = $headers->others['x-spam-status'];
                if (is_array($results)) {
                    $results = end($results); // Should we take first or last header found? Last has probably been added by our own MTA
                }

                if (preg_match_all('/DKIM_[^,=]+/', $results, $m)) {
                    if (array_search('DKIM_SIGNED', $m[0]) !== false) {
                        if (array_search('DKIM_VALID', $m[0]) !== false) {
                            if (array_search('DKIM_VALID_AU', $m[0])) {
                                $status = self::STATUS_PASS;
                                $title = 'DKIM_SIGNED, DKIM_VALID, DKIM_VALID_AU';
                            } else {
                                $status = self::STATUS_THIRD;
                                $title = 'DKIM_SIGNED, DKIM_VALID';
                            }
                        } else {
                            $status = self::STATUS_FAIL;
                            $title = 'DKIM_SIGNED';
                        }
                    }
                }
            } elseif (($headers->others['dkim-signature'] ?? null) || ($headers->others['domainkey-signature'] ?? null)) {
                $status = 0;

                if ($uid) {
                    $rcmail = rcmail::get_instance();
                    if (($headers->others['dkim-signature'] ?? null) && ($rcmail->config->get('use_fallback_verifier'))) {
                        if (!class_exists('Crypt_RSA')) {
                            $autoload = require __DIR__ . "/../../vendor/autoload.php";
                            $autoload->loadClass('Crypt_RSA'); // Preload for use in DKIM_Verify
                        }

                        try {
                          $dkimVerify = new DKIM_Verify($rcmail->storage->get_raw_body($uid));
                          $results = $dkimVerify->validate();
                        } catch(Exception $e) {
                          $results = [];

                          $status = self::STATUS_NOSIG;
                          $title = "Exception thrown by internal verifier: " . $e->getMessage();
                        }

                        if (count($results)) {
                            $status = 0;
                            $title = '';
                            foreach ($results as $result) {
                                foreach ($result as $res) {
                                    if (count($res)) {
                                        $status = $status | (isset(self::$RFC5451_authentication_results[$res['status']]) ? self::$RFC5451_authentication_results[$res['status']] : self::STATUS_FAIL);

                                        if ($res['status'] == 'pass') {
                                            $title .= ($title ? '; ' : '') . "dkim=pass (internal verifier)";
                                        }
                                    }
                                }
                            }

                            if (!$title) {
                                $title = $res['reason'];
                            }
                        }
                    }
                }

                if (!$status) {
                    $status = self::STATUS_NORES;
                }
            } else {
                $status = self::STATUS_NOSIG;
            }
        }

        if ($status == self::STATUS_NOSIG) {
            $image = 'status_nosig.png';
            $alt = 'nosignature';
        } elseif ($status == self::STATUS_NORES) {
            $image = 'status_nores.png';
            $alt = 'noauthresults';
        } elseif (($status == self::STATUS_PASS) || ($status == self::STATUS_PASS + self::STATUS_NOSIG)) {
            $image = 'status_pass.png';
            $alt = 'signaturepass';
        } else {
            // at least one auth method was passed, show partial pass
            // unless DMARC failed, then we should fail all auth
            // (see https://github.com/pimlie/authres_status/issues/68)
            if (($status & self::STATUS_PASS) && !$dmarcFailed) {
                $status = self::STATUS_PARS;
                $image = 'status_partial_pass.png';
                $alt = 'partialpass';
            } elseif ($status >= self::STATUS_FAIL) {
                $image = 'status_fail.png';
                $alt = 'invalidsignature';
            } elseif ($status >= self::STATUS_WARN) {
                $image = 'status_warn.png';
                $alt = 'temporaryinvalid';
            } elseif ($status >= self::STATUS_THIRD) {
                $image = 'status_third.png';
                $alt = 'thirdparty';
            }
        }

        if (!$show_statuses || ($show_statuses & $status)) {
            return '<img src="' . $this->image_url($image) . '" alt="' . $alt . '" title="' . $this->gettext($alt) . htmlentities($title ?? '') . '" class="authres-status-img" /> ';
        }

        return '';
    }

    /**
     * URL of an image in the plugin's images folder
     *
     * The HTML output knows how Roundcube serves static files: the assets_path option and,
     * since 1.7, the static.php endpoint. The JSON output, used when the message list is
     * loaded or refreshed, has no such helper, so then use the default location.
     */
    protected function image_url($image)
    {
        $path = $this->urlbase . 'images/' . $image;
        $output = $this->rcmail_output();

        if (is_object($output) && method_exists($output, 'asset_url')) {
            return $output->asset_url($path);
        }

        if (self::version_at_least($this->rcube_version(), '1.7.0')) {
            return 'static.php/' . $path;
        }

        return $path;
    }

    /**
     * Whether $version is at least $minimum, compared by major.minor.patch
     *
     * Missing parts count as 0 and anything after the numbers is ignored, so pre-releases
     * like 1.7-rc1 or 1.7-git count as 1.7.0. (PHP's version_compare() puts them before 1.7.0.)
     */
    public static function version_at_least($version, $minimum)
    {
        return version_compare(self::version_numbers($version), self::version_numbers($minimum), '>=');
    }

    /**
     * The major.minor.patch part of a version, e.g. "1.7.0" for "1.7-rc1"
     */
    private static function version_numbers($version)
    {
        preg_match('/^(\d+)(?:\.(\d+))?(?:\.(\d+))?/', trim((string) $version), $m);

        return (int) ($m[1] ?? 0) . '.' . (int) ($m[2] ?? 0) . '.' . (int) ($m[3] ?? 0);
    }

    protected function rcmail_output()
    {
        return class_exists('rcmail', false) ? rcmail::get_instance()->output : null;
    }

    protected function rcube_version()
    {
        return RCUBE_VERSION;
    }
}
