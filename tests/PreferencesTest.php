<?php
namespace AuthresStatusTests;

use Closure;
use authres_status;
use PHPUnit\Framework\TestCase;

/**
 * rcmail is replaced, keep that away from the other tests
 *
 * @runTestsInSeparateProcesses
 */
class PreferencesTest extends TestCase
{

    public function test_all_statuses_checked_by_default()
    {
        $this->assertSame([1, 2, 4, 8, 16, 32, 64], $this->checked_statuses(array()));
    }

    protected function setUp(): void
    {
        // rcmail with only a config, which returns the given prefs
        $rcmail = new class {
            public static $prefs;
            public $config;
            public $output;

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
                return self::$prefs[$name] ?? $def;
            }
        };

        class_alias(get_class($rcmail), 'rcmail');
        define('RCUBE_CHARSET', 'UTF-8');
    }

    protected function plugin()
    {
        $plugin = new authres_status();
        Closure::bind(function () {
            $this->override = array('column' => true, 'statuses' => true, 'trusted_mtas' => true);
        }, $plugin, authres_status::class)();

        return $plugin;
    }

    protected function blocks($prefs)
    {
        \rcmail::$prefs = $prefs;
        $args = $this->plugin()->preferences_list(array('section' => 'authres_status', 'blocks' => array()));

        return $args['blocks'];
    }

    protected function checked_statuses($prefs)
    {
        $checked = array();
        foreach ($this->blocks($prefs)['authresstatus']['options'] as $option) {
            if (preg_match('/value="(\d+)" checked/', $option['content'], $m)) {
                $checked[] = (int) $m[1];
            }
        }

        return $checked;
    }
}
