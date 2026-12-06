<?php
namespace AuthresStatusTests;

use Closure;
use authres_status;
use PHPUnit\Framework\TestCase;

class TrustedMtasTest extends TestCase
{
    private function plugin(array $trusted_mtas)
    {
        $plugin = new authres_status();
        Closure::bind(function () use ($trusted_mtas) {
            $this->trusted_mtas = $trusted_mtas;
        }, $plugin, authres_status::class)();

        return $plugin;
    }

    private function methods(array $results)
    {
        return array_map(function ($r) {
            return $r['method'] . '=' . $r['result'];
        }, $results);
    }

    public function test_header_without_authserv_id_is_ignored_when_trusted_mtas_is_set()
    {
        $plugin = $this->plugin(['mx.example.com']);
        $results = $plugin->rfc5451_extract_authresheader('dkim=pass header.d=victim.com header.i=@victim.com');

        $this->assertSame([], $results);
    }

    public function test_header_whose_first_token_is_a_result_is_ignored_when_trusted_mtas_is_set()
    {
        $plugin = $this->plugin(['mx.example.com']);
        $results = $plugin->rfc5451_extract_authresheader('dkim=pass; spf=pass smtp.mailfrom=victim.com');

        $this->assertSame([], $results);
    }

    public function test_header_from_untrusted_authserv_id_is_ignored()
    {
        $plugin = $this->plugin(['mx.example.com']);
        $results = $plugin->rfc5451_extract_authresheader('evil.example.net; dkim=pass header.d=victim.com');

        $this->assertSame([], $results);
    }

    public function test_header_from_trusted_authserv_id_is_parsed()
    {
        $plugin = $this->plugin(['mx.example.com']);
        $results = $plugin->rfc5451_extract_authresheader('mx.example.com; dkim=pass header.d=example.org; spf=pass smtp.mailfrom=example.org');

        $this->assertSame(['dkim=pass', 'spf=pass'], $this->methods($results));
    }

    public function test_trusted_authserv_id_without_a_dot_is_still_accepted()
    {
        $plugin = $this->plugin(['mx']);
        $results = $plugin->rfc5451_extract_authresheader('mx; dkim=pass header.d=example.org');

        $this->assertSame(['dkim=pass'], $this->methods($results));
    }

    public function test_trusted_authserv_id_followed_by_a_version_is_accepted()
    {
        $plugin = $this->plugin(['mx.example.com']);
        $results = $plugin->rfc5451_extract_authresheader('mx.example.com 1; dkim=pass header.d=example.org');

        $this->assertSame(['dkim=pass'], $this->methods($results));
    }

    public function test_untrusted_authserv_id_followed_by_a_version_is_ignored()
    {
        $plugin = $this->plugin(['mx.example.com']);
        $results = $plugin->rfc5451_extract_authresheader('evil 1; dkim=pass header.d=victim.com');

        $this->assertSame([], $results);
    }

    public function test_without_trusted_mtas_a_header_without_authserv_id_is_still_parsed()
    {
        $plugin = $this->plugin([]);
        $results = $plugin->rfc5451_extract_authresheader('dkim=pass header.d=example.org');

        $this->assertSame(['dkim=pass'], $this->methods($results));
    }

    public function test_trusted_authserv_id_is_compared_case_insensitive()
    {
        $plugin = $this->plugin(['mx.Example.com']);
        $results = $plugin->rfc5451_extract_authresheader('MX.example.COM; dkim=pass header.d=example.org');

        $this->assertSame(['dkim=pass'], $this->methods($results));
    }

    public function test_quoted_trusted_authserv_id_is_accepted()
    {
        $plugin = $this->plugin(['mx.example.com']);
        $results = $plugin->rfc5451_extract_authresheader('"mx.example.com"; dkim=pass header.d=example.org');

        $this->assertSame(['dkim=pass'], $this->methods($results));
    }

    public function test_trusted_authserv_id_with_comments_is_accepted()
    {
        $plugin = $this->plugin(['mx.example.com']);
        $results = $plugin->rfc5451_extract_authresheader('(a; b) mx.example.com (foobar) 1 (baz); dkim=pass header.d=example.org');

        $this->assertSame(['dkim=pass'], $this->methods($results));
    }

    public function test_trusted_authserv_id_with_a_control_character_is_ignored()
    {
        $plugin = $this->plugin(['mx.example.com']);

        $this->assertEmpty($plugin->rfc5451_extract_authresheader("mx.example.com\x0b; dkim=pass header.d=example.org"));
        $this->assertEmpty($plugin->rfc5451_extract_authresheader("\x0cmx.example.com; dkim=pass header.d=example.org"));
    }

    public function test_folded_trusted_authserv_id_is_accepted()
    {
        $plugin = $this->plugin(['mx.example.com']);
        $results = $plugin->rfc5451_extract_authresheader("mx.example.com\r\n\t1; dkim=pass header.d=example.org");

        $this->assertSame(['dkim=pass'], $this->methods($results));
    }

    public function test_only_headers_from_trusted_authserv_id_are_used()
    {
        $plugin = $this->plugin(['mx.example.com']);
        $trusted = 'mx.example.com; dkim=fail header.d=victim.com';
        $forged = 'evil.example.net; dkim=pass header.d=victim.com';

        $this->assertSame(['dkim=fail'], $this->methods($plugin->rfc5451_extract_authresheader([$trusted, $forged])));
        $this->assertSame(['dkim=fail'], $this->methods($plugin->rfc5451_extract_authresheader([$forged, $trusted])));
    }

    /**
     * @dataProvider provide_forged_headers
     */
    public function test_forged_header_is_ignored($header)
    {
        $plugin = $this->plugin(['mx.example.com']);
        $results = $plugin->rfc5451_extract_authresheader($header);

        $this->assertSame([], $results);
    }

    public static function provide_forged_headers()
    {
        return [
            'trusted id in comment after the id' => ['evil.example.net (mx.example.com); dkim=pass header.d=victim.com'],
            'trusted id in comment before the id' => ['(mx.example.com;) evil.example.net; dkim=pass header.d=victim.com'],
            'trusted id in comment without id' => ['(mx.example.com;) dkim=pass header.d=victim.com'],
            'trusted id in quoted string' => ['"mx.example.com; " dkim=pass header.d=victim.com'],
            'trusted id is the start of the id' => ['mx.example.com.evil.example.net; dkim=pass header.d=victim.com'],
            'trusted id is the end of the id' => ['evil.mx.example.com; dkim=pass header.d=victim.com'],
            'trusted id with path' => ['mx.example.com/q; dkim=pass header.d=victim.com'],
            'trusted id after another id' => ['evil.example.net mx.example.com; dkim=pass header.d=victim.com'],
            'trusted id before another id' => ['mx.example.com evil.example.net; dkim=pass header.d=victim.com'],
            'trusted id with two versions' => ['mx.example.com 1 1; dkim=pass header.d=victim.com'],
            'trusted id without ;' => ['mx.example.com dkim=pass header.d=victim.com'],
            'trusted id after the results' => ['dkim=pass header.d=victim.com; mx.example.com'],
            'trusted id after an empty id' => ['; mx.example.com; dkim=pass header.d=victim.com'],
            'quoted trusted id with a space' => ['"mx.example.com "; dkim=pass header.d=victim.com'],
            'quoted string which is not closed' => ['"mx.example.com; dkim=pass header.d=victim.com'],
        ];
    }
}
