<?php
namespace AuthresStatusTests;

use Closure;
use authres_status;
use PHPUnit\Framework\TestCase;

class PreferencesTest extends TestCase
{

    public function test_all_statuses_checked_by_default()
    {
        $this->assertSame([1, 2, 4, 8, 16, 32, 64], $this->checked_statuses([]));
    }

    public function test_some_statuses_checked()
    {
        $prefs = $this->save(['_show_statuses' => ['4', '64']]);

        $this->assertSame(68, $prefs['show_statuses']);
        $this->assertSame([4, 64], $this->checked_statuses($prefs));
    }

    public function test_status_not_a_number()
    {
        $prefs = $this->save(['_show_statuses' => ['4', 'x']]);

        $this->assertSame(4, $prefs['show_statuses']);
    }

    public function test_no_status_checked()
    {
        // browsers don't send unchecked boxes
        $prefs = $this->save([]);

        $this->assertSame(0, $prefs['show_statuses']);
        $this->assertSame([], $this->checked_statuses($prefs));
    }

    public function test_enable_column()
    {
        $this->assertTrue($this->save(['_enable_authres_status_column' => '1'])['enable_authres_status_column']);
        $this->assertFalse($this->save([])['enable_authres_status_column']);
    }

    public function test_trusted_mtas()
    {
        $prefs = $this->save(['_trusted_mtas' => ' mx.example.org, ,mx2.example.org,']);
        $this->assertSame(['mx.example.org', 'mx2.example.org'], array_values($prefs['trusted_mtas']));

        $prefs = $this->save([]);
        $this->assertSame([], $prefs['trusted_mtas']);
    }

    public function test_trusted_mtas_not_a_string()
    {
        $prefs = $this->save(['_trusted_mtas' => ['mx.example.org']]);

        $this->assertSame([], $prefs['trusted_mtas']);
    }

    public function test_trusted_mtas_in_config()
    {
        $header = 'mx.example.org; dkim=pass header.d=example.org';

        \rcmail::get_instance()->task = 'mail';
        \rcmail::$prefs = ['trusted_mtas' => 'mx.example.org'];
        $plugin = new authres_status();
        $plugin->init();
        $this->assertNotEmpty($plugin->rfc5451_extract_authresheader($header));
        $this->assertEmpty($plugin->rfc5451_extract_authresheader('evil.example; dkim=pass header.d=example.org'));

        // an empty string is no trusted mta
        \rcmail::$prefs = ['trusted_mtas' => ''];
        $plugin = new authres_status();
        $plugin->init();
        $this->assertNotEmpty($plugin->rfc5451_extract_authresheader($header));
    }

    protected function setUp(): void
    {
        \rcmail::$prefs = [];
    }

    protected function plugin()
    {
        $plugin = new authres_status();
        Closure::bind(function () {
            $this->override = ['column' => true, 'statuses' => true, 'trusted_mtas' => true];
        }, $plugin, authres_status::class)();

        return $plugin;
    }

    protected function save($post)
    {
        $_POST = $post;
        $args = $this->plugin()->preferences_save(['section' => 'authres_status', 'prefs' => []]);

        return $args['prefs'];
    }

    protected function blocks($prefs)
    {
        \rcmail::$prefs = $prefs;
        $args = $this->plugin()->preferences_list(['section' => 'authres_status', 'blocks' => []]);

        return $args['blocks'];
    }

    protected function checked_statuses($prefs)
    {
        $checked = [];
        foreach ($this->blocks($prefs)['authresstatus']['options'] as $option) {
            if (preg_match('/value="(\d+)" checked/', $option['content'], $m)) {
                $checked[] = (int) $m[1];
            }
        }

        return $checked;
    }
}
