<?php
namespace AuthresStatusTests;

use authres_status;
use PHPUnit\Framework\TestCase;

class InitTest extends TestCase
{

    public function test_mail_task()
    {
        $plugin = $this->init('mail', ['enable_authres_status_column' => true]);

        $this->assertEquals(['storage_init', 'messages_list', 'message_headers_output', 'template_object_messagesummary'], $plugin->hooks);
        $this->assertEquals(['skins/elastic/authres_status.css', 'authres_status.js'], $plugin->includes);
    }

    public function test_mail_task_without_column()
    {
        $plugin = $this->init('mail', []);

        $this->assertEquals(['skins/elastic/authres_status.css'], $plugin->includes);
    }

    public function test_other_task()
    {
        $plugin = $this->init('addressbook', []);

        $this->assertEquals([], $plugin->includes);
    }

    public function test_settings_task()
    {
        $plugin = $this->init('settings', ['enable_authres_status_column' => true]);

        $this->assertEquals(['preferences_list', 'preferences_sections_list', 'preferences_save'], $plugin->hooks);
        $this->assertEquals(['skins/elastic/authres_status.css'], $plugin->includes);
    }

    public function test_settings_task_without_preferences()
    {
        $plugin = $this->init('settings', ['dont_override' => ['enable_authres_status_column', 'show_statuses', 'trusted_mtas']]);

        $this->assertEquals([], $plugin->hooks);
    }

    public function test_settings_task_with_dont_override_as_string()
    {
        $plugin = $this->init('settings', ['dont_override' => 'trusted_mtas']);

        $this->assertEquals(['preferences_list', 'preferences_sections_list', 'preferences_save'], $plugin->hooks);
    }

    public function test_skin_without_css()
    {
        $plugin = new class extends authres_status {
            public function local_skin_path($extra_dir = null, $skin_name = null)
            {
                return 'skins/larry';
            }
        };
        \rcmail::get_instance()->task = 'settings';
        \rcmail::$prefs = [];
        $plugin->init();

        $this->assertEquals([], $plugin->includes);
    }

    protected function init($task, $prefs)
    {
        \rcmail::get_instance()->task = $task;
        \rcmail::$prefs = $prefs;

        $plugin = new authres_status();
        $plugin->init();

        return $plugin;
    }
}
