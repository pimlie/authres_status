<?php
namespace AuthresStatusTests;

use authres_status;
use PHPUnit\Framework\TestCase;

class CheckAuthorTest extends TestCase
{

    /**
     * @dataProvider provide_results
     */
    public function test_check_author($method, $props, $author, $expected)
    {
        $result = ['method' => $method, 'props' => $props];

        $this->assertSame($expected, authres_status::check_author($result, $author));
    }

    // method, props, author => [pvalue, is the author's]
    public static function provide_results()
    {
        return [
            // dkim
            'dkim d is the author domain' => ['dkim', ['header' => ['d' => 'example.com']], 'a@example.com', ['example.com', true]],
            'dkim d in uppercase' => ['dkim', ['header' => ['d' => 'Example.COM']], 'a@example.com', ['example.com', true]],
            'dkim d of a parent domain' => ['dkim', ['header' => ['d' => 'example.com']], 'a@mail.example.com', ['example.com', true]],
            'dkim d of a subdomain' => ['dkim', ['header' => ['d' => 'mail.example.com']], 'a@example.com', ['mail.example.com', false]],
            'dkim d which only ends the same' => ['dkim', ['header' => ['d' => 'ample.com']], 'a@example.com', ['ample.com', false]],
            'dkim d of another domain' => ['dkim', ['header' => ['d' => 'other.net']], 'a@example.com', ['other.net', false]],
            'dkim i when d is missing' => ['dkim', ['header' => ['i' => '@example.com']], 'a@example.com', ['example.com', true]],
            'dkim d before i' => ['dkim', ['header' => ['d' => 'other.net', 'i' => '@example.com']], 'a@example.com', ['other.net', false]],
            'dkim without domain' => ['dkim', [], 'a@example.com', ['', false]],
            'domainkeys' => ['domainkeys', ['header' => ['d' => 'example.com']], 'a@example.com', ['example.com', true]],

            // dmarc and spf
            'dmarc from' => ['dmarc', ['header' => ['from' => 'example.com']], 'a@example.com', ['example.com', true]],
            'spf mailfrom address' => ['spf', ['smtp' => ['mailfrom' => 'bounce@example.com']], 'a@example.com', ['example.com', true]],
            'spf mailfrom in angle brackets' => ['spf', ['smtp' => ['mailfrom' => '<bounce@example.com>']], 'a@example.com', ['example.com', true]],
            'spf helo when mailfrom is missing' => ['spf', ['smtp' => ['helo' => 'mail.example.com']], 'a@mail.example.com', ['mail.example.com', true]],
            'spf helo when mailfrom is empty' => ['spf', ['smtp' => ['mailfrom' => '', 'helo' => 'mail.example.com']], 'a@mail.example.com', ['mail.example.com', true]],
            'spf helo when mailfrom is null' => ['spf', ['smtp' => ['mailfrom' => '<>', 'helo' => 'mail.example.com']], 'a@mail.example.com', ['mail.example.com', true]],
            'spf mailfrom of another domain' => ['spf', ['smtp' => ['mailfrom' => 'bounce@other.net']], 'a@example.com', ['other.net', false]],

            // smtp auth
            'auth is the author' => ['auth', ['smtp' => ['auth' => 'a@example.com']], 'a@example.com', ['a@example.com', true]],
            'auth login name with mailfrom' => ['auth', ['smtp' => ['auth' => 'alice', 'mailfrom' => 'a@example.com']], 'a@example.com', ['alice', false]],
            'auth without smtp.auth uses mailfrom' => ['auth', ['smtp' => ['mailfrom' => 'a@example.com']], 'a@example.com', ['a@example.com', true]],
            'auth of another user' => ['auth', ['smtp' => ['auth' => 'b@example.com']], 'a@example.com', ['b@example.com', false]],
            'auth without author' => ['auth', ['smtp' => ['auth' => '']], '', ['', false]],

            // no domain
            'arc' => ['arc', [], 'a@example.com', ['', false]],
            'no author' => ['dkim', ['header' => ['d' => 'example.com']], '', ['example.com', false]],
        ];
    }
}
