<?php
namespace AuthresStatusTests;

use stdClass;
use authres_status;
use PHPUnit\Framework\TestCase;

class ImageUrlTest extends TestCase
{

    public function test_html_output_uses_asset_url()
    {
        // like the html output with assets_path set
        $output = new class {
            public function asset_url($path)
            {
                return 'https://assets.example/' . $path;
            }
        };

        $this->assertEquals('https://assets.example/plugins/authres_status/images/status_pass.png', $this->get_src($output));
    }

    /**
     * RCUBE_VERSION is a constant, so every version needs its own process
     *
     * @dataProvider provide_versions
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function test_json_output_uses_static_php_since_17($version, $expected)
    {
        define('RCUBE_VERSION', $version);
        require __DIR__ . '/rcube_plugin.php';

        $this->assertEquals($expected, $this->get_src(new stdClass));
    }

    public static function provide_versions()
    {
        $plain = 'plugins/authres_status/images/status_pass.png';
        $static = 'static.php/plugins/authres_status/images/status_pass.png';

        return array(
            ['1.5.0', $plain],
            ['1.6.22', $plain],
            ['1.6-git', $plain],
            ['1.7-git', $static],
            ['1.7-beta', $static],
            ['1.7-rc1', $static],
            ['1.7.0', $static],
            ['1.7.7', $static],
            ['1.10.0', $static],
            ['2.0-git', $static],
        );
    }

    protected function get_src($output)
    {
        $headers = new stdClass;
        $headers->from = 'Test <test@email.com>';
        $headers->others = array(
            'authentication-results' => 'mail.domain.net; dkim=pass header.d=email.com'
        );

        $plugin = new authres_status();
        $plugin->api->output = $output;

        preg_match('/src="([^"]*)"/', $plugin->get_authentication_status($headers), $m);
        return $m[1];
    }
}
