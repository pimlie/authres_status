<?php
namespace AuthresStatusTests;

use authres_status;
use PHPUnit\Framework\TestCase;

/**
 * rcmail is replaced, keep that away from the other tests
 *
 * @runTestsInSeparateProcesses
 */
class InitTest extends TestCase
{

    public function test_mail_task()
    {
        $plugin = $this->init('mail', ['enable_authres_status_column' => true]);

        $this->assertEquals(['storage_init', 'messages_list', 'message_headers_output', 'template_object_messagesummary'], $plugin->hooks);
        $this->assertEquals(['authres_status.js'], $plugin->includes);
    }

    public function test_mail_task_without_column()
    {
        $plugin = $this->init('mail', []);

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

    protected function setUp(): void
    {
        // rcmail with a task and a config, which returns the given prefs
        $rcmail = new class {
            public static $instance;
            public $task;
            public $prefs;
            public $config;

            public function __construct()
            {
                $this->config = $this;
            }

            public static function get_instance()
            {
                return self::$instance;
            }

            public function get($name, $def = null)
            {
                return $this->prefs[$name] ?? $def;
            }
        };

        $rcmail::$instance = $rcmail;
        class_alias(get_class($rcmail), 'rcmail');
    }

    protected function init($task, $prefs)
    {
        \rcmail::get_instance()->task = $task;
        \rcmail::get_instance()->prefs = $prefs;

        $plugin = new authres_status();
        $plugin->init();

        return $plugin;
    }
}
