<?php
namespace AuthresStatusTests;

use stdClass;
use authres_status;
use PHPUnit\Framework\TestCase;

class MessageViewTest extends TestCase
{

    public function test_badge_before_sender()
    {
        $plugin = new authres_status();
        $result = $plugin->message_headers($this->create_hook_args('mail.domain.net; dkim=pass header.d=email.com'));

        $expected = <<<EOT
<img src="plugins/authres_status/images/status_pass.png" alt="Valid signature(s) from the sender's domain. verified by dkim=pass" title="Valid signature(s) from the sender's domain. verified by dkim=pass" class="authres-status-img authres-status-signaturepass"> <span class="adr">Test</span>
EOT;

        $this->assertEquals($expected, $result['output']['from']['value']);
    }

    public function test_attached_message_gets_no_badge()
    {
        $plugin = new authres_status();
        $plugin->message_headers($this->create_hook_args('mail.domain.net; dkim=pass header.d=email.com'));

        // the headers of a message/rfc822 part have no uid
        $args = $this->create_hook_args('mail.domain.net; dkim=pass header.d=email.com', null);
        $result = $plugin->message_headers($args);

        $this->assertEquals($args['output'], $result['output']);
    }

    public function test_no_from_row_is_added()
    {
        $args = $this->create_hook_args('mail.domain.net; dkim=pass header.d=email.com');
        $args['output'] = [];

        $plugin = new authres_status();
        $result = $plugin->message_headers($args);

        $this->assertEquals([], $result['output']);
    }

    public function test_summary_with_dollar_in_result_comment()
    {
        $plugin = new authres_status();
        $plugin->message_headers($this->create_hook_args('mail.domain.net; spf=pass (domain of bounce+$2@email.com \1 ${1}) smtp.mailfrom=email.com'));
        $result = $plugin->message_summary(['content' => '<div><span>From <span class="adr">Test</span> on <span>today</span></span></div>']);

        $expected = <<<'EOT'
<div><span>From <img src="plugins/authres_status/images/status_pass.png" alt="Valid signature(s) from the sender's domain. verified by spf=pass (domain of bounce+$2@email.com \1 ${1})" title="Valid signature(s) from the sender's domain. verified by spf=pass (domain of bounce+$2@email.com \1 ${1})" class="authres-status-img authres-status-signaturepass">  <span class="adr"> Test</span> on <span>today</span></span></div>
EOT;

        $this->assertEquals($expected, $result['content']);
    }

    public function test_summary_with_more_addresses()
    {
        $plugin = new authres_status();
        $plugin->message_headers($this->create_hook_args('mail.domain.net; spf=pass smtp.mailfrom=email.com'));
        $result = $plugin->message_summary(['content' => '<div><span>To <span class="adr">A</span>, 1 more<span style="display:none">, <span class="adr">B</span></span></span></div>']);

        $this->assertStringContainsString('To <img ', $result['content']);
    }

    protected function setUp(): void
    {
        \rcmail::$prefs = [];
    }

    protected function create_hook_args($authres_header, $uid = 7)
    {
        $headers = new stdClass;
        $headers->uid = $uid;
        $headers->from = 'Test <test@email.com>';
        $headers->others = [
            'authentication-results' => $authres_header
        ];

        return [
            'output' => ['from' => ['value' => '<span class="adr">Test</span>', 'html' => true]],
            'headers' => $headers,
            'uid' => '7',
        ];
    }
}
