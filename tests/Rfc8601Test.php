<?php
namespace AuthresStatusTests;

use authres_status;
use PHPUnit\Framework\TestCase;

class Rfc8601Test extends TestCase
{

    /**
     * @dataProvider provide_headers
     */
    public function test_header_is_parsed($header, $expected)
    {
        $plugin = new authres_status();

        $results = [];
        foreach ($plugin->rfc5451_extract_authresheader($header) as $result) {
            $line = $result['method'] . '=' . $result['result'];
            foreach ($result['props'] as $ptype => $props) {
                foreach ($props as $property => $value) {
                    $line .= ' ' . $ptype . '.' . $property . '=' . $value;
                }
            }

            $results[] = $line;
        }

        $this->assertSame($expected, $results);
    }

    // header (or headers) => the results we use as 'method=result ptype.property=value ...'
    public static function provide_headers()
    {
        return [
            // examples from RFC 8601 appendix B
            'B.2 no authentication done' => [
                'example.org 1; none',
                []
            ],
            'B.3 authentication done' => [
                'example.com; spf=pass smtp.mailfrom=example.net',
                ['spf=pass smtp.mailfrom=example.net']
            ],
            'B.4 several authentications, single mta' => [
                [
                    'example.com; auth=pass (cram-md5) smtp.auth=sender@example.net; spf=pass smtp.mailfrom=example.net',
                    'example.com; iprev=pass policy.iprev=192.0.2.200'
                ],
                ['auth=pass smtp.auth=sender@example.net', 'spf=pass smtp.mailfrom=example.net']
            ],
            'B.5 several authentications, different mtas' => [
                [
                    'example.com; dkim=pass (good signature) header.d=example.com',
                    'example.com; auth=pass (cram-md5) smtp.auth=sender@example.com; spf=fail smtp.mailfrom=example.com'
                ],
                ['dkim=pass header.d=example.com', 'auth=pass smtp.auth=sender@example.com', 'spf=fail smtp.mailfrom=example.com']
            ],
            'B.6 multi-tiered authentication' => [
                [
                    'example.com; dkim=pass reason="good signature" header.i=@mail-router.example.net; dkim=fail reason="bad signature" header.i=@newyork.example.com',
                    'example.net; dkim=pass (good signature) header.i=@newyork.example.com'
                ],
                // without trusted_mtas the older header of another authserv-id is ignored
                ['dkim=pass header.i=@mail-router.example.net', 'dkim=fail header.i=@newyork.example.com']
            ],
            'B.7 comment-heavy' => [
                'foo.example.net (foobar) 1 (baz); dkim (Because I like it) / 1 (One yay) = (wait for it) fail policy (A dot can go here) . (like that) expired (this surprised me) = (as I wasn\'t expecting it) 1362471462',
                ['dkim=fail']
            ],

            // method version
            'method version' => [
                'example.com; dkim/1=pass header.d=example.com',
                ['dkim=pass header.d=example.com']
            ],
            'unknown method version' => [
                'example.com; dkim/2=pass header.d=example.com; spf=pass smtp.mailfrom=example.com',
                ['spf=pass smtp.mailfrom=example.com']
            ],

            // comments and whitespace
            'comment before method' => [
                'example.com; (c) dkim=pass header.d=example.com',
                ['dkim=pass header.d=example.com']
            ],
            'whitespace around =' => [
                'example.com; dkim = pass header . d = example.com',
                ['dkim=pass header.d=example.com']
            ],
            'comment with ;' => [
                'example.com; dkim=pass (1024-bit key; secure) header.d=example.com; spf=pass smtp.mailfrom=example.com',
                ['dkim=pass header.d=example.com', 'spf=pass smtp.mailfrom=example.com']
            ],
            'comment with more than one ;' => [
                'example.com; dkim=pass (a; b; c) header.d=other.net',
                ['dkim=pass header.d=other.net']
            ],
            'nested comment with ;' => [
                'example.com; dkim=pass (key (1024; bit) is; secure) header.d=example.com',
                ['dkim=pass header.d=example.com']
            ],
            'comment with escaped )' => [
                'example.com; dkim=pass (a \); b) header.d=example.com',
                ['dkim=pass header.d=example.com']
            ],
            'comment with a property' => [
                'example.com; dkim=pass header.i=@other.net (header.d=example.com)',
                ['dkim=pass header.i=@other.net']
            ],
            'quoted string with ;' => [
                'example.com; dkim=pass reason="ok; really" header.d=other.net; spf=pass smtp.mailfrom=example.com',
                ['dkim=pass header.d=other.net', 'spf=pass smtp.mailfrom=example.com']
            ],
            'quoted string with escaped "' => [
                'example.com; dkim=pass reason="a \"; b" header.d=other.net',
                ['dkim=pass header.d=other.net']
            ],
            'quoted string with a property' => [
                'example.com; dkim=pass reason="no header.d=example.com found" header.i=@other.net',
                ['dkim=pass header.i=@other.net']
            ],
            'quoted string with (' => [
                'example.com; dkim=pass reason="a (b" header.d=example.com; spf=pass smtp.mailfrom=example.com',
                ['dkim=pass header.d=example.com', 'spf=pass smtp.mailfrom=example.com']
            ],
            'comment which is not closed' => [
                'example.com; dkim=pass (good signature header.d=example.com; spf=pass smtp.mailfrom=example.com',
                []
            ],
            'quoted string which is not closed' => [
                'example.com; dkim=pass reason="good signature header.d=example.com; spf=fail smtp.mailfrom=example.com',
                []
            ],
            'folded header' => [
                "example.com;\r\n\tdkim=pass (good signature)\r\n\theader.d=example.com;\r\n\tspf=pass smtp.mailfrom=example.com",
                ['dkim=pass header.d=example.com', 'spf=pass smtp.mailfrom=example.com']
            ],

            // property values
            'quoted value' => [
                'example.com; dkim=pass header.d="example.com"',
                ['dkim=pass header.d=example.com']
            ],
            'quoted local-part' => [
                'example.com; auth=pass smtp.auth="first last"@example.com',
                ['auth=pass smtp.auth="first last"@example.com']
            ],
            'comment after value' => [
                'example.com; dkim=pass header.d=example.com(sig ok)',
                ['dkim=pass header.d=example.com']
            ],
            'value which looks like a property' => [
                'example.com; dkim=pass header.d=evil.example header.s=header.d=victim.example header.b=abc',
                ['dkim=pass header.d=evil.example']
            ],
            'unknown ptype which ends with a known one' => [
                'example.com; dkim=pass header.i=@other.net x-header.d=example.com',
                ['dkim=pass header.i=@other.net']
            ],
            'properties we do not use' => [
                'example.com; dkim=pass header.d=example.com header.s=sel header.a=rsa-sha256 header.b=AbCd1234; spf=pass smtp.mailfrom=example.com smtp.rcptto=rcpt@example.org',
                ['dkim=pass header.d=example.com', 'spf=pass smtp.mailfrom=example.com']
            ],
            'no properties' => [
                'example.com; dkim=pass',
                ['dkim=pass']
            ],

            // keywords are case-insensitive
            'uppercase method and result' => [
                'example.com; DKIM=Pass header.d=example.com',
                ['dkim=pass header.d=example.com']
            ],
            'uppercase ptype and property' => [
                'example.com; dkim=pass Header.D=Example.COM',
                ['dkim=pass header.d=Example.COM']
            ],

            // authserv-id
            'no authserv-id' => [
                'dkim=pass header.d=example.com; spf=pass smtp.mailfrom=example.com',
                ['dkim=pass header.d=example.com', 'spf=pass smtp.mailfrom=example.com']
            ],
            'authserv-id without a dot' => [
                'mx; dkim=pass header.d=example.com',
                ['dkim=pass header.d=example.com']
            ],
            'authserv-id with version' => [
                'example.com 1; dkim=pass header.d=example.com',
                ['dkim=pass header.d=example.com']
            ],
            'authserv-id with /' => [
                'mx.example.com/q;spf=pass; dkim=pass header.d=example.com',
                ['spf=pass', 'dkim=pass header.d=example.com']
            ],
            'quoted authserv-id' => [
                '"dkim=pass"; spf=pass smtp.mailfrom=example.com',
                ['spf=pass smtp.mailfrom=example.com']
            ],
            'more than one header' => [
                ['mx.example.com; dkim=pass header.d=example.com', 'mx.example.com; spf=fail smtp.mailfrom=example.com'],
                ['dkim=pass header.d=example.com', 'spf=fail smtp.mailfrom=example.com']
            ],

            // methods and results we do not know are ignored
            'unknown methods' => [
                'example.com; iprev=pass policy.iprev=192.0.2.200; dkim=pass header.d=example.com; dkim-atps=neutral; x-foo=fail; compauth=pass reason=100',
                ['dkim=pass header.d=example.com']
            ],
            'unknown result' => [
                'example.com; dkim=bogus header.d=example.com; spf=pass smtp.mailfrom=example.com',
                ['spf=pass smtp.mailfrom=example.com']
            ],
            'unknown result which starts with a known one' => [
                'example.com; dkim=passed header.d=example.com; spf=passive smtp.mailfrom=example.com; dmarc=failover header.from=example.com; dkim=nonexistent; dkim=pass-through',
                []
            ],
            'result followed by a comment' => [
                'example.com; dkim=pass(good signature) header.d=example.com',
                ['dkim=pass header.d=example.com']
            ],

            // headers as added by well known providers
            'microsoft 365' => [
                'spf=pass (sender IP is 203.0.113.5) smtp.mailfrom=example.com; dkim=pass (signature was verified) header.d=example.com;dmarc=pass action=none header.from=example.com;compauth=pass reason=100',
                ['spf=pass smtp.mailfrom=example.com', 'dkim=pass header.d=example.com', 'dmarc=pass header.from=example.com']
            ],
            'gmail' => [
                'mx.google.com; dkim=pass header.i=@example.com header.s=sel header.b=AbCd1234; spf=pass (google.com: domain of a@example.com designates 203.0.113.5 as permitted sender) smtp.mailfrom=a@example.com; dmarc=pass (p=REJECT sp=REJECT dis=NONE) header.from=example.com',
                ['dkim=pass header.i=@example.com', 'spf=pass smtp.mailfrom=a@example.com', 'dmarc=pass header.from=example.com']
            ],
            'gmail with arc' => [
                'mx.google.com; arc=pass (i=1 spf=pass spfdomain=example.com dkim=pass dkdomain=example.com dmarc=pass fromdomain=example.com); spf=softfail (google.com: domain of transitioning a@example.com does not designate 203.0.113.5 as permitted sender) smtp.mailfrom=a@example.com',
                ['arc=pass', 'spf=softfail smtp.mailfrom=a@example.com']
            ],
        ];
    }

    public function test_title_is_the_result_with_its_comment()
    {
        $plugin = new authres_status();
        $results = $plugin->rfc5451_extract_authresheader('example.com; (c) dkim=pass (key (1024; bit) is; secure) header.d=example.com; SPF = Pass smtp.mailfrom=example.com');

        $this->assertSame('dkim=pass (key (1024; bit) is; secure)', $results[0]['title']);
        $this->assertSame('SPF = Pass', $results[1]['title']);
    }

    public function test_long_header_is_parsed()
    {
        $plugin = new authres_status();
        $results = $plugin->rfc5451_extract_authresheader('example.com; dkim=pass (' . str_repeat('a; ', 1500) . ') header.d=example.com header.b=' . str_repeat('A', 3000));

        $this->assertSame(['d' => 'example.com'], $results[0]['props']['header']);
    }

    public function test_headers_after_the_max_size_are_ignored()
    {
        $plugin = new authres_status();
        $results = $plugin->rfc5451_extract_authresheader([
            'example.com; spf=pass smtp.mailfrom=example.com',
            'example.com; dkim=pass header.d=example.com header.b=' . str_repeat('A', 65536),
            'example.com; dmarc=pass header.from=example.com',
        ]);

        $this->assertSame(['spf'], array_column($results, 'method'));
    }

    public function test_headers_of_a_forwarded_message_are_parsed()
    {
        // one header per hop, like gmail with arc
        $header = 'mx.example.net; arc=pass (i=1 spf=pass spfdomain=example.com dkim=pass dkdomain=example.com dmarc=pass fromdomain=example.com); dkim=pass header.i=@example.com header.s=sel header.b=' . str_repeat('A', 1200) . '; spf=pass smtp.mailfrom=example.com';

        $plugin = new authres_status();
        $results = $plugin->rfc5451_extract_authresheader(array_fill(0, 30, $header));

        $this->assertCount(90, $results);
    }

    public function test_title_is_cut_off()
    {
        $plugin = new authres_status();
        $results = $plugin->rfc5451_extract_authresheader('example.com; dkim=pass (' . str_repeat('"', 1000) . ') header.d=example.com');

        $this->assertSame(200, strlen($results[0]['title']));
    }
}
