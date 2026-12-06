<?php
namespace AuthresStatusTests;

use stdClass;
use authres_status;
use PHPUnit\Framework\TestCase;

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
        \rcmail::$prefs = ['enable_authres_status_column' => true];
        \rcmail::$search_set = null;
    }

    protected function create_header_object($uid, $folder)
    {
        $headers = new stdClass;
        $headers->uid = $uid;
        $headers->folder = $folder;
        $headers->from = 'Test <test@email.com>';
        $headers->others = [];
        return $headers;
    }
}
