<?php
namespace AuthresStatusTests;

use stdClass;
use authres_status;
use PHPUnit\Framework\TestCase;

class BadgeStatusTest extends TestCase
{

    /**
     * @dataProvider provide_messages
     */
    public function test_status_for_author($from, $authres_header, $expected)
    {
        $headers = $this->create_header_object($authres_header, $from);

        $plugin = new authres_status();
        $result = $plugin->get_authentication_status($headers);

        $this->assertStringContainsString('authres-status-img authres-status-' . $expected . '"', $result);
    }

    public static function provide_messages()
    {
        $alice = 'Alice <alice@example.org>';
        $ceo = 'CEO <ceo@victim.example>';

        return [
            // gmail
            'gmail' => [$alice, 'mx.google.com; dkim=pass header.i=@example.org header.s=google header.b=AbCdEfGh; arc=pass (i=1 spf=pass spfdomain=example.org dkim=pass dkdomain=example.org dmarc=pass fromdomain=example.org); spf=pass (google.com: domain of alice@example.org designates 209.85.220.41 as permitted sender) smtp.mailfrom=alice@example.org; dmarc=pass (p=REJECT sp=REJECT dis=NONE) header.from=example.org', 'signaturepass'],
            'gmail, esp signs first and uses its own bounce domain' => [$alice, 'mx.google.com; dkim=pass header.i=@sendgrid.net header.s=smtpapi header.b=AAAA; dkim=pass header.i=@example.org header.s=s1 header.b=BBBB; spf=pass (google.com: domain of bounces@em.sendgrid.net designates 203.0.113.5 as permitted sender) smtp.mailfrom=bounces@em.sendgrid.net; dmarc=pass (p=QUARANTINE sp=QUARANTINE dis=NONE) header.from=example.org', 'signaturepass'],
            'gmail, only spf of another domain' => [$ceo, 'mx.google.com; spf=pass (google.com: domain of bounce@evil.example designates 203.0.113.5 as permitted sender) smtp.mailfrom=bounce@evil.example', 'thirdparty'],
            'gmail, dkim and spf of another domain' => [$ceo, 'mx.google.com; dkim=pass header.i=@mailer.example header.s=s1 header.b=AbCdEfGh; spf=pass (google.com: domain of bounce@mailer.example designates 203.0.113.5 as permitted sender) smtp.mailfrom=bounce@mailer.example', 'thirdparty'],
            'gmail, arc and spf of another domain' => [$ceo, 'mx.google.com; arc=pass (i=1); spf=pass (google.com: domain of x@evil.example designates 203.0.113.5 as permitted sender) smtp.mailfrom=x@evil.example', 'thirdparty'],
            'gmail, dmarc fail' => [$ceo, 'mx.google.com; dkim=pass header.i=@evil.example header.s=s1 header.b=AbCdEfGh; spf=pass (google.com: domain of x@evil.example designates 203.0.113.5 as permitted sender) smtp.mailfrom=x@evil.example; dmarc=fail (p=NONE sp=NONE dis=NONE) header.from=victim.example', 'invalidsignature'],
            'gmail, dkim temperror but spf of the author' => [$alice, 'mx.google.com; dkim=temperror (no key for signature) header.i=@example.org header.s=s1 header.b=AbCdEfGh; spf=pass (google.com: domain of alice@example.org designates 203.0.113.5 as permitted sender) smtp.mailfrom=alice@example.org', 'partialpass'],
            'gmail, mailing list broke the signature' => [$alice, 'mx.google.com; dkim=neutral (body hash did not verify) header.i=@example.org header.s=s1 header.b=AbCdEfGh; arc=pass (i=1 spf=pass spfdomain=example.org dkim=pass dkdomain=example.org dmarc=pass fromdomain=example.org); spf=pass (google.com: domain of list-bounces@lists.example designates 203.0.113.5 as permitted sender) smtp.mailfrom=list-bounces@lists.example', 'thirdparty'],

            // microsoft 365
            'm365' => ['Bob <bob@contoso.com>', 'spf=pass (sender IP is 40.107.22.50) smtp.mailfrom=contoso.com; dkim=pass (signature was verified) header.d=contoso.com;dmarc=pass action=none header.from=contoso.com;compauth=pass reason=100', 'signaturepass'],
            'm365, mixed case' => ['Bob <Bob@Contoso.com>', 'spf=pass (sender IP is 40.107.22.50) smtp.mailfrom=Contoso.com; dkim=pass (signature was verified) header.d=contoso.com;dmarc=pass action=none header.from=Contoso.com;compauth=pass reason=100', 'signaturepass'],
            'm365, dkim of another domain and dmarc none' => [$ceo, 'spf=pass (sender IP is 203.0.113.5) smtp.mailfrom=evil.example; dkim=pass (signature was verified) header.d=evil.example;dmarc=none action=none header.from=victim.example;compauth=fail reason=001', 'thirdparty'],
            'm365, not signed and spf of another domain' => [$ceo, 'spf=pass (sender IP is 203.0.113.5) smtp.mailfrom=evil.example; dkim=none (message not signed) header.d=none;dmarc=none action=none header.from=victim.example;compauth=fail reason=001', 'thirdparty'],
            'm365, dmarc fail' => [$ceo, 'spf=fail (sender IP is 203.0.113.5) smtp.mailfrom=victim.example; dkim=none (message not signed) header.d=none;dmarc=fail action=quarantine header.from=victim.example;compauth=fail reason=000', 'invalidsignature'],
            'm365, forwarded' => [$alice, 'spf=softfail (sender IP is 203.0.113.5) smtp.mailfrom=example.org; dkim=pass (signature was verified) header.d=example.org;dmarc=pass action=none header.from=example.org;compauth=pass reason=100', 'partialpass'],

            // rspamd
            'rspamd' => [$alice, 'mail.example.net; dkim=pass header.d=example.org header.s=sel header.b=AbCdEfGh; dmarc=pass (policy=reject) header.from=example.org; spf=pass (mail.example.net: domain of alice@example.org designates 198.51.100.7 as permitted sender) smtp.mailfrom=alice@example.org; arc=none', 'signaturepass'],
            'rspamd, dkim of another domain and arc none' => [$ceo, 'mail.example.net; dkim=pass header.d=evil.example header.s=sel header.b=AbCdEfGh; spf=pass (mail.example.net: domain of x@evil.example designates 203.0.113.5 as permitted sender) smtp.mailfrom=x@evil.example; arc=none', 'thirdparty'],
            'rspamd, nothing found' => [$alice, 'mail.example.net; dkim=none; dmarc=none; spf=none (mail.example.net: domain of alice@example.org has no SPF policy when checking 198.51.100.7) smtp.mailfrom=alice@example.org', 'nosignature'],
            'rspamd, mailing list signed and broke the signature of the author' => [$alice, 'mail.example.net; dkim=pass header.d=lists.example header.s=sel header.b=AAAA; dkim=fail ("body hash did not verify") header.d=example.org header.s=sel header.b=BBBB; dmarc=none; spf=pass (mail.example.net: domain of bounces@lists.example designates 203.0.113.5 as permitted sender) smtp.mailfrom=bounces@lists.example', 'invalidsignature'],
            'rspamd, one of two signatures of the author fails' => [$alice, 'mail.example.net; dkim=pass header.d=example.org header.s=rsa header.b=AAAA; dkim=fail ("unsupported key type") header.d=example.org header.s=ed header.b=BBBB; dmarc=pass (policy=reject) header.from=example.org; spf=pass (mail.example.net: domain of alice@example.org designates 198.51.100.7 as permitted sender) smtp.mailfrom=alice@example.org', 'signaturepass'],
            'rspamd, dmarc temperror' => [$alice, 'mail.example.net; dkim=pass header.d=example.org header.s=sel header.b=AAAA; dmarc=temperror reason="DNS lookup failed" header.from=example.org; spf=pass (x) smtp.mailfrom=alice@example.org', 'partialpass'],
            'rspamd, authenticated author' => [$alice, 'mail.example.net; dkim=none; spf=none; auth=pass smtp.auth=alice@example.org smtp.mailfrom=alice@example.org', 'signaturepass'],
            'rspamd, authenticated other user' => [$ceo, 'mail.example.net; dkim=none; auth=pass smtp.auth=mallory@example.org smtp.mailfrom=mallory@example.org', 'thirdparty'],

            // opendkim, opendmarc and policyd-spf each add their own header
            'opendkim' => [$alice, 'mail.example.net; dkim=pass (2048-bit key; unprotected) header.d=example.org header.i=@example.org header.a=rsa-sha256 header.s=sel header.b="AbCdEfGh"; dkim-atps=neutral', 'signaturepass'],
            'opendkim, only header.i' => [$alice, 'mail.example.net; dkim=pass (1024-bit key) header.i=@example.org; dkim-adsp=pass', 'signaturepass'],
            'opendkim, fail' => [$alice, 'mail.example.net; dkim=fail reason="signature verification failed" (2048-bit key; unprotected) header.d=example.org header.i=@example.org header.a=rsa-sha256 header.s=sel header.b="AbCdEfGh"; dkim-atps=neutral', 'invalidsignature'],
            'three headers' => [$alice, [
                'mail.example.net; dmarc=pass (p=reject dis=none) header.from=example.org',
                'mail.example.net; spf=pass (sender SPF authorized) smtp.mailfrom=example.org (client-ip=198.51.100.7; helo=mail.example.org; envelope-from=alice@example.org; receiver=<UNKNOWN>)',
                'mail.example.net; dkim=pass (2048-bit key; unprotected) header.d=example.org header.i=@example.org header.a=rsa-sha256 header.s=sel header.b="AbCdEfGh"; dkim-atps=neutral',
            ], 'signaturepass'],
            'three headers, another domain and dmarc none' => [$ceo, [
                'mail.example.net; dmarc=none (p=none dis=none) header.from=victim.example',
                'mail.example.net; spf=pass (sender SPF authorized) smtp.mailfrom=evil.example (client-ip=203.0.113.5; helo=mail.evil.example; envelope-from=x@evil.example; receiver=<UNKNOWN>)',
                'mail.example.net; dkim=pass (2048-bit key; unprotected) header.d=evil.example header.i=@evil.example header.a=rsa-sha256 header.s=sel header.b="AbCdEfGh"; dkim-atps=neutral',
            ], 'thirdparty'],
            'two headers, another domain and spf none' => [$ceo, [
                'mail.example.net; spf=none (no SPF record) smtp.mailfrom=evil.example (client-ip=203.0.113.5; helo=mail.evil.example; envelope-from=x@evil.example; receiver=<UNKNOWN>)',
                'mail.example.net; dkim=pass (2048-bit key; unprotected) header.d=evil.example header.i=@evil.example header.a=rsa-sha256 header.s=sel header.b="AbCdEfGh"; dkim-atps=neutral',
            ], 'thirdparty'],
            'three headers, forwarded' => [$alice, [
                'mail.example.net; dmarc=pass (p=reject dis=none) header.from=example.org',
                'mail.example.net; spf=softfail (domain owner discourages use of this host) smtp.mailfrom=example.org (client-ip=203.0.113.5; helo=fwd.example; envelope-from=alice@example.org; receiver=<UNKNOWN>)',
                'mail.example.net; dkim=pass (2048-bit key; unprotected) header.d=example.org header.i=@example.org header.a=rsa-sha256 header.s=sel header.b="AbCdEfGh"; dkim-atps=neutral',
            ], 'partialpass'],

            // exim
            'exim, spf of the author but dkim fail' => [$alice, 'mail.example.net; iprev=pass (mail.example.org) smtp.remote-ip=198.51.100.7; spf=pass smtp.mailfrom=example.org; dkim=fail (body hash mismatch; body probably modified in transit) header.d=example.org header.s=sel header.a=rsa-sha256', 'partialpass'],
            'exim, no known method' => [$alice, 'mail.example.net; iprev=pass (mail.example.org) smtp.remote-ip=198.51.100.7', 'nosignature'],

            // the author's domain
            'author uses a subdomain' => ['News <news@news.example.org>', 'mail.example.net; dkim=pass header.d=example.org header.s=sel header.b=AAAA', 'signaturepass'],
            'signed by a subdomain' => [$alice, 'mail.example.net; dkim=pass header.d=em.example.org header.s=sel header.b=AAAA', 'thirdparty'],
            'author domain ends with signing domain' => ['Alice <alice@notexample.org>', 'mail.example.net; dkim=pass header.d=example.org header.s=sel header.b=AAAA', 'thirdparty'],
            'signing domain starts with author domain' => [$alice, 'mail.example.net; dkim=pass header.d=example.org.evil.example header.s=sel header.b=AAAA', 'thirdparty'],
            'uppercase in from' => ['Alice <Alice@Example.ORG>', 'mail.example.net; dkim=pass header.d=example.org header.s=sel header.b=AAAA', 'signaturepass'],
            'uppercase in smtp.mailfrom' => [$alice, 'mail.example.net; spf=pass smtp.mailfrom=Example.ORG', 'signaturepass'],
            'uppercase in header.d' => [$alice, 'mail.example.net; dkim=pass header.d=Example.ORG header.s=sel header.b=AAAA', 'signaturepass'],

            // a pass that says nothing about the author
            'dkim without properties' => [$ceo, 'mail.example.net; dkim=pass', 'thirdparty'],
            'dkim with only header.from' => [$ceo, 'mail.example.net; dkim=pass header.from=victim.example', 'thirdparty'],
            'dkim without properties and no author' => ['', 'mail.example.net; dkim=pass', 'thirdparty'],
            'dmarc without properties' => [$ceo, 'mail.example.net; dmarc=pass', 'thirdparty'],
            'only arc' => [$ceo, 'mail.example.net; arc=pass', 'thirdparty'],
            'only sender-id' => [$ceo, 'mail.example.net; sender-id=pass header.from=ceo@victim.example', 'thirdparty'],
            'domainkeys of another domain' => [$ceo, 'mail.example.net; domainkeys=pass header.d=evil.example header.from=ceo@victim.example', 'thirdparty'],

            // spf
            'spf of the author' => [$alice, 'mail.example.net; spf=pass smtp.mailfrom=alice@example.org', 'signaturepass'],
            'spf of a bounce, empty mailfrom' => ['MAILER-DAEMON@mail.example.org', 'mail.example.net; spf=pass smtp.mailfrom="" smtp.helo=mail.example.org', 'signaturepass'],
            'spf of a bounce, null mailfrom' => ['MAILER-DAEMON@mail.example.org', 'mail.example.net; spf=pass smtp.mailfrom=<> smtp.helo=mail.example.org', 'signaturepass'],
            'outlook, dkim timeout' => [$alice, 'spf=pass (sender IP is 198.51.100.7) smtp.mailfrom=example.org; dkim=timeout (key query timeout) header.d=example.org', 'partialpass'],
            'only dkim timeout' => [$alice, 'mail.example.net; dkim=timeout header.d=example.org', 'temporaryinvalid'],
            'spf of the author, mailfrom without user' => [$alice, 'mail.example.net; spf=pass smtp.mailfrom=example.org', 'signaturepass'],
            'spf of another domain' => [$ceo, 'mail.example.net; spf=pass smtp.mailfrom=evil.example', 'thirdparty'],
            'spf fail' => [$alice, 'mail.example.net; spf=fail smtp.mailfrom=alice@example.org', 'invalidsignature'],
            'spf softfail' => [$alice, 'mail.example.net; spf=softfail smtp.mailfrom=alice@example.org', 'temporaryinvalid'],

            // smtp auth
            'auth with only smtp.auth' => ['sender@example.net', 'example.com; auth=pass (cram-md5) smtp.auth=sender@example.net', 'signaturepass'],
            'auth without properties and no author' => ['', 'example.com; auth=pass', 'thirdparty'],

            // none next to other results
            'dkim of another domain and dmarc none' => [$ceo, 'mx.example.org; dkim=pass header.d=evil.example; dmarc=none', 'thirdparty'],
            'dkim of another domain and dkim none' => [$ceo, 'mx.example.org; dkim=pass header.d=evil.example; dkim=none', 'thirdparty'],

            // only a pass for the author counts
            'dkim of another domain and spf softfail of the author' => [$ceo, 'mx.example.org; dkim=pass header.d=evil.example; spf=softfail smtp.mailfrom=victim.example', 'temporaryinvalid'],
            'dkim fail of the author and spf of another domain' => [$ceo, 'mx.example.org; dkim=fail header.d=victim.example; spf=pass smtp.mailfrom=evil.example', 'invalidsignature'],
            'spf of another domain before dkim of the author' => [$alice, 'mx.example.org; spf=pass smtp.mailfrom=bounce.esp.example; dkim=pass header.d=example.org', 'signaturepass'],
            'spf of another domain after dkim of the author' => [$alice, 'mx.example.org; dkim=pass header.d=example.org; spf=pass smtp.mailfrom=bounce.esp.example', 'signaturepass'],
            'dmarc fail next to dkim and spf of the author' => [$alice, 'mx.example.org; dkim=pass header.d=example.org; spf=pass smtp.mailfrom=example.org; dmarc=fail header.from=example.org', 'invalidsignature'],

            // from with more than one address
            'two authors of another domain' => ['IT <x@evil.example>, CEO <ceo@victim.example>', 'mx.example.org; dkim=pass header.d=evil.example', 'thirdparty'],
            'two authors of the same domain' => ['Alice <alice@example.org>, Bob <bob@example.org>', 'mx.example.org; dkim=pass header.d=example.org', 'signaturepass'],
            'two authors and smtp auth' => ['Alice <alice@example.org>, Bob <bob@example.org>', 'mx.example.org; auth=pass smtp.auth=alice@example.org', 'thirdparty'],

            // neutral is the same as none (RFC 7208 section 8.2)
            'gmail, spf neutral' => [$alice, 'mx.google.com; dkim=pass header.i=@example.org; spf=neutral smtp.mailfrom=alice@example.org; dmarc=pass header.from=example.org', 'signaturepass'],
            'only spf neutral' => [$alice, 'mx.example.org; spf=neutral smtp.mailfrom=alice@example.org', 'nosignature'],

            // a result which didn't pass only counts for the author's domain
            'dkim fail of another domain next to the author' => [$alice, 'mx.example.org; dkim=pass header.i=@example.org; dkim=fail header.i=@esp.example; dmarc=pass header.from=example.org', 'signaturepass'],
            'dkim permerror of the author next to a pass of the author' => [$alice, 'mx.example.org; dkim=pass header.d=example.org header.a=rsa-sha256; dkim=permerror (unsupported algorithm) header.d=example.org header.a=ed25519-sha256', 'signaturepass'],
            'dkim fail of a subdomain of the author next to a pass of the author' => [$alice, 'mx.example.org; dkim=pass header.d=example.org; dkim=fail header.i=@example.org', 'signaturepass'],
            'dkim fail of the author next to a pass of another domain' => [$alice, 'mx.example.org; dkim=pass header.d=esp.example; dkim=fail header.d=example.org', 'invalidsignature'],
            'dkim fail of the author does not hide an spf fail' => [$alice, 'mx.example.org; dkim=pass header.d=example.org; dkim=fail header.d=example.org; spf=fail smtp.mailfrom=example.org', 'partialpass'],
            'forged older header of another authserv-id' => [$ceo, ['mx.example.com; dkim=none; spf=pass smtp.mailfrom=attacker.net; dmarc=none header.from=victim.example', 'attacker.net; dkim=pass header.d=victim.example; dmarc=pass header.from=victim.example'], 'thirdparty'],
            'only dkim fail of another domain' => [$alice, 'mx.example.org; dkim=fail header.d=esp.example', 'nosignature'],
            'dkim fail without domain' => [$alice, 'mx.example.org; dkim=fail', 'invalidsignature'],

            // smtp auth only trusts who logged in
            'auth of another user with mailfrom of the author' => [$alice, 'mail.example.net; auth=pass smtp.auth=mallory@example.org smtp.mailfrom=alice@example.org', 'thirdparty'],

            // spf of the helo for bounces (RFC 7208 section 2.3)
            'spf of the helo' => ['Mailer <mailer-daemon@mail.example.org>', 'mx.example.org; spf=pass smtp.helo=mail.example.org', 'signaturepass'],
            'spf of the helo of another domain' => [$alice, 'mx.example.org; spf=pass smtp.helo=mail.evil.example', 'thirdparty'],

            // internationalized domains are compared in their ascii form (RFC 8616)
            'idn author and ascii signing domain' => ['a@bücher.example', 'mx.example.org; dkim=pass header.d=xn--bcher-kva.example', 'signaturepass'],
            'idn signing domain and ascii author' => ['a@xn--bcher-kva.example', 'mx.example.org; dkim=pass header.d=bücher.example', 'signaturepass'],
        ];
    }

    public function test_third_party_title()
    {
        $headers = $this->create_header_object(
            'mx.example.org; dkim=pass header.i=@evil.example; spf=pass smtp.mailfrom=bounce@mail.evil.example; dmarc=none',
            'CEO <ceo@victim.example>'
        );

        $plugin = new authres_status();
        $result = $plugin->get_authentication_status($headers);

        $expected = <<<EOT
<img src="plugins/authres_status/images/status_third.png" alt="Signed by third party, signature is present but for different domain than from address. verified for evil.example by dkim=pass; for mail.evil.example by spf=pass" title="Signed by third party, signature is present but for different domain than from address. verified for evil.example by dkim=pass; for mail.evil.example by spf=pass" class="authres-status-img authres-status-thirdparty"> 
EOT;

        $this->assertEquals($expected, $result);
    }

    public function test_third_party_title_without_domain()
    {
        $headers = $this->create_header_object(
            'mx.example.org; dkim=pass header.d=evil.example; arc=pass; sender-id=pass header.from=ceo@victim.example',
            'CEO <ceo@victim.example>'
        );

        $plugin = new authres_status();
        $result = $plugin->get_authentication_status($headers);

        $expected = <<<EOT
<img src="plugins/authres_status/images/status_third.png" alt="Signed by third party, signature is present but for different domain than from address. verified for evil.example by dkim=pass; by arc=pass; by sender-id=pass" title="Signed by third party, signature is present but for different domain than from address. verified for evil.example by dkim=pass; by arc=pass; by sender-id=pass" class="authres-status-img authres-status-thirdparty"> 
EOT;

        $this->assertEquals($expected, $result);
    }

    public function test_filter_uses_shown_status()
    {
        $plugin = new authres_status();

        // shown as pass
        $headers = $this->create_header_object('mx.example.org; dkim=pass header.d=example.org; arc=pass', 'Alice <alice@example.org>');
        $this->assertNotEmpty($plugin->get_authentication_status($headers, authres_status::STATUS_PASS));
        $this->assertEmpty($plugin->get_authentication_status($headers, authres_status::STATUS_THIRD));

        // shown as temporary invalid
        $headers = $this->create_header_object('mx.example.org; dkim=pass header.d=esp.example; spf=softfail smtp.mailfrom=example.org', 'Alice <alice@example.org>');
        $this->assertNotEmpty($plugin->get_authentication_status($headers, authres_status::STATUS_WARN));
        $this->assertEmpty($plugin->get_authentication_status($headers, authres_status::STATUS_THIRD));

        // shown as invalid
        $headers = $this->create_header_object('mx.example.org; dkim=pass header.d=example.org; dmarc=fail header.from=example.org', 'Alice <alice@example.org>');
        $this->assertNotEmpty($plugin->get_authentication_status($headers, authres_status::STATUS_FAIL));
        $this->assertEmpty($plugin->get_authentication_status($headers, authres_status::STATUS_PASS));
    }

    public function test_filter_shows_nothing_without_statuses()
    {
        $headers = $this->create_header_object('mx.example.org; dkim=pass header.d=example.org', 'Alice <alice@example.org>');

        $plugin = new authres_status();
        $this->assertEmpty($plugin->get_authentication_status($headers, 0));
    }

    /**
     * @dataProvider provide_statuses
     */
    public function test_filter_shows_only_own_status($status, $authres_header)
    {
        $headers = $this->create_header_object($authres_header, 'Alice <alice@example.org>');
        // only counts without an auth results header
        $headers->others['dkim-signature'] = 'v=1; a=rsa-sha256; d=example.org; s=sel; bh=AAAA; b=BBBB';

        $plugin = new authres_status();
        foreach ([1, 2, 4, 8, 16, 32, 64] as $show_statuses) {
            $result = $plugin->get_authentication_status($headers, $show_statuses);

            $this->assertSame($show_statuses === $status, $result !== '');
        }
    }

    public static function provide_statuses()
    {
        return [
            'no signature' => [1, 'mx.example.org; dkim=none'],
            'no auth results' => [2, null],
            'pass' => [4, 'mx.example.org; dkim=pass header.d=example.org'],
            'partial pass' => [8, 'mx.example.org; dkim=pass header.d=example.org; spf=softfail smtp.mailfrom=example.org'],
            'third party' => [16, 'mx.example.org; dkim=pass header.d=esp.example'],
            'temporary invalid' => [32, 'mx.example.org; spf=softfail smtp.mailfrom=example.org'],
            'invalid' => [64, 'mx.example.org; dkim=fail header.d=example.org'],
        ];
    }

    protected function create_header_object($authres_header, $from)
    {
        $headers = new stdClass;
        $headers->from = $from;
        $headers->others = [
            'authentication-results' => $authres_header
        ];
        return $headers;
    }
}
