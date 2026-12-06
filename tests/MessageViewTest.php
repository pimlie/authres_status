<?php
namespace AuthresStatusTests;

use stdClass;
use authres_status;
use PHPUnit\Framework\TestCase;

/**
 * rcmail is replaced, keep that away from the other tests
 *
 * @runTestsInSeparateProcesses
 */
class MessageViewTest extends TestCase
{

    public function test_summary_with_dollar_in_result_comment()
    {
        $plugin = new authres_status();
        $plugin->message_headers($this->create_hook_args('mail.domain.net; spf=pass (domain of bounce+$2@email.com \1 ${1}) smtp.mailfrom=email.com'));
        $result = $plugin->message_summary(['content' => '<div><span>From <span class="adr">Test</span> on <span>today</span></span></div>']);

        $expected = <<<'EOT'
<div><span>From <img src="plugins/authres_status/images/status_pass.png" alt="signaturepass" title="Valid signature(s) from the sender's domain. verified by spf=pass (domain of bounce+$2@email.com \1 ${1})" class="authres-status-img">  <span class="adr"> Test</span> on <span>today</span></span></div>
EOT;

        $this->assertEquals($expected, $result['content']);
    }

    protected function setUp(): void
    {
        // rcmail without any setting, also used as its config
        $rcmail = new class {
            public $config;

            public function __construct()
            {
                $this->config = $this;
            }

            public static function get_instance()
            {
                return new self();
            }

            public function get($name, $def = null)
            {
                return $def;
            }
        };

        class_alias(get_class($rcmail), 'rcmail');
    }

    protected function create_hook_args($authres_header)
    {
        $headers = new stdClass;
        $headers->uid = 7;
        $headers->from = 'Test <test@email.com>';
        $headers->others = array(
            'authentication-results' => $authres_header
        );

        return array(
            'output' => array('from' => array('value' => '<span class="adr">Test</span>', 'html' => true)),
            'headers' => $headers,
            'uid' => '7',
        );
    }
}
