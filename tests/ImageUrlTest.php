<?php
namespace AuthresStatusTests;

use authres_status;
use PHPUnit\Framework\TestCase;
use stdClass;

/**
 * The status image URL follows how Roundcube serves static files
 */
class ImageUrlTest extends TestCase
{
    private const AUTHRES = 'mx.example.net; dkim=pass header.d=example.com';

    /**
     * Plugin with a given output object and Roundcube version
     */
    private function plugin($output, $version = '1.6.0')
    {
        return new class ($output, $version) extends authres_status {
            private $test_output;
            private $test_version;

            public function __construct($output, $version)
            {
                $this->test_output = $output;
                $this->test_version = $version;
            }

            protected function rcmail_output()
            {
                return $this->test_output;
            }

            protected function rcube_version()
            {
                return $this->test_version;
            }
        };
    }

    private function shown_src($plugin)
    {
        $headers = new stdClass();
        $headers->from = 'Test <test@example.com>';
        $headers->others = ['x-dkim-authentication-results' => false, 'authentication-results' => self::AUTHRES];

        $html = $plugin->get_authentication_status($headers);

        return preg_match('/src="([^"]*)"/', $html, $m) ? $m[1] : '';
    }

    /**
     * With the HTML output, Roundcube's asset_url() decides the URL
     */
    public function test_html_output_uses_asset_url()
    {
        $output = new class {
            public $paths = [];

            public function asset_url($path)
            {
                $this->paths[] = $path;
                return 'https://assets.example/' . $path;
            }
        };

        $src = $this->shown_src($this->plugin($output, '1.7.0'));

        $this->assertSame(['plugins/authres_status/images/status_pass.png'], $output->paths);
        $this->assertSame('https://assets.example/plugins/authres_status/images/status_pass.png', $src);
    }

    public static function provide_versions(): iterable
    {
        return [
            '1.5.0' => ['1.5.0', 'plugins/authres_status/images/status_pass.png'],
            '1.6.11' => ['1.6.11', 'plugins/authres_status/images/status_pass.png'],
            '1.7.0' => ['1.7.0', 'static.php/plugins/authres_status/images/status_pass.png'],
            '1.7-rc1' => ['1.7-rc1', 'static.php/plugins/authres_status/images/status_pass.png'],
            '1.7-git' => ['1.7-git', 'static.php/plugins/authres_status/images/status_pass.png'],
            '1.10.0' => ['1.10.0', 'static.php/plugins/authres_status/images/status_pass.png'],
        ];
    }

    /**
     * Without asset_url() (JSON output for the message list), the default location
     * for the Roundcube version is used
     *
     * @dataProvider provide_versions
     */
    public function test_fallback_by_version($version, $expected)
    {
        $this->assertSame($expected, $this->shown_src($this->plugin(new stdClass(), $version)));
        $this->assertSame($expected, $this->shown_src($this->plugin(null, $version)));
    }

    public static function provide_version_pairs(): iterable
    {
        return [
            'equal' => ['1.7.0', '1.7.0', true],
            'missing patch is 0' => ['1.7', '1.7.0', true],
            'patch higher' => ['1.7.1', '1.7.0', true],
            'patch lower' => ['1.7.0', '1.7.1', false],
            'minor higher, patch lower' => ['1.8.0', '1.7.5', true],
            'minor lower, patch higher' => ['1.6.11', '1.7.0', false],
            'minor compared as number' => ['1.10.0', '1.9.0', true],
            'major higher' => ['2.0.0', '1.7.0', true],
            'major lower' => ['0.9.9', '1.7.0', false],
            'release candidate' => ['1.7-rc1', '1.7.0', true],
            'git build' => ['1.7-git', '1.7.0', true],
            'patch with suffix' => ['1.6.11-dev', '1.7.0', false],
            'unreadable' => ['git', '1.7.0', false],
        ];
    }

    /**
     * @dataProvider provide_version_pairs
     */
    public function test_version_at_least($version, $minimum, $expected)
    {
        $this->assertSame($expected, authres_status::version_at_least($version, $minimum));
    }
}
