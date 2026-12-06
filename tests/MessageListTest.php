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
class MessageListTest extends TestCase
{

    public function test_flags_by_uid()
    {
        $plugin = new authres_status();
        $plugin->messages_list(['messages' => [$this->create_header_object(3, 'INBOX')]]);

        $this->assertEquals([3], array_keys(\rcmail::$env['authres_flags']));
    }

    public function test_flags_of_search_in_multiple_folders()
    {
        // as rcube_result_multifolder
        \rcmail::$search_set = [1 => (object) ['multi' => true]];

        $plugin = new authres_status();
        $plugin->messages_list(['messages' => [$this->create_header_object(3, 'INBOX'), $this->create_header_object(3, 'Archive')]]);

        $this->assertEquals(['3-INBOX', '3-Archive'], array_keys(\rcmail::$env['authres_flags']));
    }

    protected function setUp(): void
    {
        // rcmail with the list badges enabled, also used as its config, storage and output
        $rcmail = new class {
            public static $search_set;
            public static $env;
            public $config;
            public $storage;
            public $output;

            public function __construct()
            {
                $this->config = $this->storage = $this->output = $this;
            }

            public static function get_instance()
            {
                return new self();
            }

            public function get($name, $def = null)
            {
                return $name === 'enable_authres_status_column' ? true : $def;
            }

            public function get_search_set()
            {
                return self::$search_set;
            }

            public function set_env($name, $value)
            {
                self::$env[$name] = $value;
            }
        };

        class_alias(get_class($rcmail), 'rcmail');
    }

    protected function create_header_object($uid, $folder)
    {
        $headers = new stdClass;
        $headers->uid = $uid;
        $headers->folder = $folder;
        $headers->from = 'Test <test@email.com>';
        $headers->others = array();
        return $headers;
    }
}
