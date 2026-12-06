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

    public function test_some_statuses_checked()
    {
        $prefs = $this->save(array('_show_statuses' => ['4', '64']));

        $this->assertSame(68, $prefs['show_statuses']);
        $this->assertSame([4, 64], $this->checked_statuses($prefs));
    }

    public function test_status_not_a_number()
    {
        $prefs = $this->save(array('_show_statuses' => ['4', 'x']));

        $this->assertSame(4, $prefs['show_statuses']);
    }

    public function test_no_status_checked()
    {
        // browsers don't send unchecked boxes
        $prefs = $this->save(array());

        $this->assertSame(0, $prefs['show_statuses']);
        $this->assertSame([], $this->checked_statuses($prefs));
    }

    public function test_enable_column()
    {
        $this->assertTrue($this->save(array('_enable_authres_status_column' => '1'))['enable_authres_status_column']);
        $this->assertFalse($this->save(array())['enable_authres_status_column']);
    }

    public function test_trusted_mtas()
    {
        $prefs = $this->save(array('_trusted_mtas' => ' mx.example.org, ,mx2.example.org,'));
        $this->assertSame(['mx.example.org', 'mx2.example.org'], array_values($prefs['trusted_mtas']));

        $prefs = $this->save(array());
        $this->assertSame([], $prefs['trusted_mtas']);
    }

    public function test_trusted_mtas_not_a_string()
    {
        $prefs = $this->save(array('_trusted_mtas' => ['mx.example.org']));

        $this->assertSame([], $prefs['trusted_mtas']);
    }

    public function test_trusted_mtas_in_config()
    {
        $header = 'mx.example.org; dkim=pass header.d=example.org';

        \rcmail::$prefs = array('trusted_mtas' => 'mx.example.org');
        $plugin = new authres_status();
        $plugin->init();
        $this->assertNotEmpty($plugin->rfc5451_extract_authresheader($header));
        $this->assertEmpty($plugin->rfc5451_extract_authresheader('evil.example; dkim=pass header.d=example.org'));

        // an empty string is no trusted mta
        \rcmail::$prefs = array('trusted_mtas' => '');
        $plugin = new authres_status();
        $plugin->init();
        $this->assertNotEmpty($plugin->rfc5451_extract_authresheader($header));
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
        class_alias(get_class($rcmail), 'rcube'); // used by rcube_utils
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

    protected function save($post)
    {
        $_POST = $post;
        $args = $this->plugin()->preferences_save(array('section' => 'authres_status', 'prefs' => array()));

        return $args['prefs'];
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
