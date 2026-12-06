<?php
namespace AuthresStatusTests;

use stdClass;
use authres_status;
use PHPUnit\Framework\TestCase;

class DomainStatusTest extends TestCase
{

    public function test_pass_from_subdomain()
    {
        $headers = $this->create_header_object(
            'mail.domain.net; dkim=pass (1024-bit key; secure) header.d=email.com header.i=@email.com header.b=XXXXXXXX; dkim-atps=neutral',
            'Test <test@subdomain.email.com>'
        );

        $plugin = new authres_status();
        $result = $plugin->get_authentication_status($headers);

        $expected = <<<EOT
<img src="plugins/authres_status/images/status_pass.png" alt="Valid signature(s) from the sender's domain. verified by dkim=pass (1024-bit key; secure)" title="Valid signature(s) from the sender's domain. verified by dkim=pass (1024-bit key; secure)" class="authres-status-img authres-status-signaturepass"> 
EOT;

        $this->assertEquals($expected, $result);
    }

    public function test_pass_single_signature()
    {
        $headers = $this->create_header_object(
            'mail.domain.net; dkim=pass (1024-bit key; secure) header.d=email.com header.i=@email.com header.b=XXXXXXXX; dkim-atps=neutral'
        );

        $plugin = new authres_status();
        $result = $plugin->get_authentication_status($headers);

        $expected = <<<EOT
<img src="plugins/authres_status/images/status_pass.png" alt="Valid signature(s) from the sender's domain. verified by dkim=pass (1024-bit key; secure)" title="Valid signature(s) from the sender's domain. verified by dkim=pass (1024-bit key; secure)" class="authres-status-img authres-status-signaturepass"> 
EOT;

        $this->assertEquals($expected, $result);
    }

    public function test_pass_multiple_signatures()
    {
        $headers = $this->create_header_object('mail.domain.net; dkim=pass header.i=@smtpcorp.com; dkim=pass header.i=@email.com; dkim=pass header.i=@email.com');

        $plugin = new authres_status();
        $result = $plugin->get_authentication_status($headers);

        $expected = <<<EOT
<img src="plugins/authres_status/images/status_pass.png" alt="Valid signature(s) from the sender's domain. verified by dkim=pass; dkim=pass" title="Valid signature(s) from the sender's domain. verified by dkim=pass; dkim=pass" class="authres-status-img authres-status-signaturepass"> 
EOT;

        $this->assertEquals($expected, $result);
    }

    public function test_third_signature()
    {
        $headers = $this->create_header_object('mail.domain.net; dkim=pass (1024-bit key; unprotected) header.d=mail.3rdparty.com header.i=@mail.3rdparty.com header.b=XXXXXXXX;');

        $plugin = new authres_status();
        $result = $plugin->get_authentication_status($headers);

        $expected = <<<EOT
<img src="plugins/authres_status/images/status_third.png" alt="Signed by third party, signature is present but for different domain than from address. verified for mail.3rdparty.com by dkim=pass (1024-bit key; unprotected)" title="Signed by third party, signature is present but for different domain than from address. verified for mail.3rdparty.com by dkim=pass (1024-bit key; unprotected)" class="authres-status-img authres-status-thirdparty"> 
EOT;

        $this->assertEquals($expected, $result);
    }

    public function test_smtp_auth_valid_signature()
    {
        $headers = $this->create_header_object('auth=pass smtp.auth=test@email.com smtp.mailfrom=test@email.com');

        $plugin = new authres_status();
        $result = $plugin->get_authentication_status($headers);

        $expected = <<<EOT
<img src="plugins/authres_status/images/status_pass.png" alt="Valid signature(s) from the sender's domain. verified by auth=pass" title="Valid signature(s) from the sender's domain. verified by auth=pass" class="authres-status-img authres-status-signaturepass"> 
EOT;

        $this->assertEquals($expected, $result);
    }

    public function test_smtp_auth_thirdparty_signature()
    {
        $headers = $this->create_header_object('auth=pass smtp.auth=sendonly smtp.mailfrom=mail@example.com');

        $plugin = new authres_status();
        $result = $plugin->get_authentication_status($headers);

        $expected = <<<EOT
<img src="plugins/authres_status/images/status_third.png" alt="Signed by third party, signature is present but for different domain than from address. verified for sendonly by auth=pass" title="Signed by third party, signature is present but for different domain than from address. verified for sendonly by auth=pass" class="authres-status-img authres-status-thirdparty"> 
EOT;

        $this->assertEquals($expected, $result);
    }

    public function test_dmarc_signature()
    {
        $headers = $this->create_header_object('dmarc=pass (p=none dis=none) header.from=email.com');

        $plugin = new authres_status();
        $result = $plugin->get_authentication_status($headers);

        $expected = <<<EOT
<img src="plugins/authres_status/images/status_pass.png" alt="Valid signature(s) from the sender's domain. verified by dmarc=pass (p=none dis=none)" title="Valid signature(s) from the sender's domain. verified by dmarc=pass (p=none dis=none)" class="authres-status-img authres-status-signaturepass"> 
EOT;

        $this->assertEquals($expected, $result);
    }

    public function test_arc_failed_header()
    {
        $headers = $this->create_header_object('arc=fail (signature failed)');

        $plugin = new authres_status();
        $result = $plugin->get_authentication_status($headers);

        $expected = <<<EOT
<img src="plugins/authres_status/images/status_fail.png" alt="Signature is not valid! verified by arc=fail (signature failed)" title="Signature is not valid! verified by arc=fail (signature failed)" class="authres-status-img authres-status-invalidsignature"> 
EOT;

        $this->assertEquals($expected, $result);
    }

    public function test_arc_none_header()
    {
        $headers = $this->create_header_object('arc=none');

        $plugin = new authres_status();
        $result = $plugin->get_authentication_status($headers);

        $expected = <<<EOT
<img src="plugins/authres_status/images/status_nosig.png" alt="No signature information arc=none" title="No signature information arc=none" class="authres-status-img authres-status-nosignature"> 
EOT;

        $this->assertEquals($expected, $result);
    }

    public function test_dkim_with_arc_none_header()
    {
        $headers = $this->create_header_object('mail.domain.net; dkim=pass (1024-bit key; secure) header.d=email.com header.i=@email.com header.b=XXXXXXXX; dkim-atps=neutral; arc=none');

        $plugin = new authres_status();
        $result = $plugin->get_authentication_status($headers);

        $expected = <<<EOT
<img src="plugins/authres_status/images/status_pass.png" alt="Valid signature(s) from the sender's domain. verified by dkim=pass (1024-bit key; secure); arc=none" title="Valid signature(s) from the sender's domain. verified by dkim=pass (1024-bit key; secure); arc=none" class="authres-status-img authres-status-signaturepass"> 
EOT;

        $this->assertEquals($expected, $result);
    }

    public function test_dkim_ok_but_dmarc_fail()
    {
        $headers = $this->create_header_object('mail.domain.net; dkim=pass header.d=email.com header.i=@email.com; dmarc=fail');

        $plugin = new authres_status();
        $result = $plugin->get_authentication_status($headers);

        $expected = <<<EOT
<img src="plugins/authres_status/images/status_fail.png" alt="Signature is not valid! verified by dkim=pass; dmarc=fail" title="Signature is not valid! verified by dkim=pass; dmarc=fail" class="authres-status-img authres-status-invalidsignature"> 
EOT;

        $this->assertEquals($expected, $result);
    }

    public function test_signature_without_authres_header()
    {
        $headers = $this->create_header_object(null);
        $headers->others['dkim-signature'] = 'v=1; a=rsa-sha256; d=email.com; s=default; b=XXXXXXXX';

        $plugin = new authres_status();
        $result = $plugin->get_authentication_status($headers);

        $expected = <<<EOT
<img src="plugins/authres_status/images/status_nores.png" alt="Signature found but no auth. results header. Server configuration problem?" title="Signature found but no auth. results header. Server configuration problem?" class="authres-status-img authres-status-noauthresults"> 
EOT;

        $this->assertEquals($expected, $result);
    }

    public function test_result_comment_is_escaped()
    {
        $headers = $this->create_header_object('mail.domain.net; dkim=fail ("body hash" <b>did</b> not verify) header.d=email.com');

        $plugin = new authres_status();
        $result = $plugin->get_authentication_status($headers);

        $expected = <<<EOT
<img src="plugins/authres_status/images/status_fail.png" alt="Signature is not valid! verified by dkim=fail (&quot;body hash&quot; &lt;b&gt;did&lt;/b&gt; not verify)" title="Signature is not valid! verified by dkim=fail (&quot;body hash&quot; &lt;b&gt;did&lt;/b&gt; not verify)" class="authres-status-img authres-status-invalidsignature"> 
EOT;

        $this->assertEquals($expected, $result);
    }

    public function test_translation_with_quotes()
    {
        global $labels;
        include __DIR__ . '/../localization/de_DE.inc';

        $headers = $this->create_header_object(null);
        $headers->others['dkim-signature'] = 'v=1; a=rsa-sha256; d=email.com; s=default; b=XXXXXXXX';

        $plugin = new authres_status();
        $result = $plugin->get_authentication_status($headers);

        $expected = <<<EOT
<img src="plugins/authres_status/images/status_nores.png" alt="Signatur gefunden aber keinen &quot;auth. results header&quot;. Serverkonfiguration korrekt?" title="Signatur gefunden aber keinen &quot;auth. results header&quot;. Serverkonfiguration korrekt?" class="authres-status-img authres-status-noauthresults"> 
EOT;

        $this->assertEquals($expected, $result);
    }

    public function test_translation_without_trailing_space()
    {
        global $labels;
        include __DIR__ . '/../localization/de_DE.inc';

        $headers = $this->create_header_object('mail.domain.net; dkim=pass header.d=email.com');

        $plugin = new authres_status();
        $result = $plugin->get_authentication_status($headers);

        $expected = <<<EOT
<img src="plugins/authres_status/images/status_pass.png" alt="Gültige Signatur(en) von der Domain des Absenders. Verifiziert durch dkim=pass" title="Gültige Signatur(en) von der Domain des Absenders. Verifiziert durch dkim=pass" class="authres-status-img authres-status-signaturepass"> 
EOT;

        $this->assertEquals($expected, $result);
    }

    protected function tearDown(): void
    {
        // back to the en_US labels
        unset($GLOBALS['labels']);
    }

    protected function create_header_object($authres_header, $from = 'Test <test@email.com>')
    {
        $headers = new stdClass;
        $headers->from = $from;
        $headers->others = [
            'authentication-results' => $authres_header
        ];
        return $headers;
    }
}
