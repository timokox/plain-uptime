<?php

declare(strict_types=1);

use App\Checks\CheckFailure;
use App\Checks\TargetUrl;

return [
    'addresses are brought into one form' => function (): void {
        foreach ([
            'https://example.org' => 'https://example.org/',
            'HTTPS://Example.ORG:443/A?b=c#d' => 'https://example.org/A?b=c',
            'http://example.org.:8080?x=1' => 'http://example.org:8080/?x=1',
            'http://[0:0::1]:80/' => 'http://[::1]/',
            'http://1.1.1.1/ü' => 'http://1.1.1.1/%C3%BC',
            'https://xn--bcher-kva.example/@x' => 'https://xn--bcher-kva.example/@x',
            'http://my_host/' => 'http://my_host/',
        ] as $url => $expected) {
            assertSame($expected, (string) TargetUrl::parse($url), $url);
        }
    },

    'dangerous and broken addresses are refused' => function (): void {
        foreach ([
            '' => 'url_scheme',
            'example.org' => 'url_scheme',
            'ftp://example.org/' => 'url_scheme',
            'file:///etc/passwd' => 'url_scheme',
            'http://user:pass@example.org/' => 'url_credentials',
            'http://example.org\\@127.0.0.1/' => 'url_invalid',
            "http://example.org/\r\nX: y" => 'url_invalid',
            'http://example.org/a b' => 'url_invalid',
            'http://example.org:0/' => 'url_invalid',
            'http://example.org:65536/' => 'url_invalid',
            'http:///path' => 'url_host',
            'http://2130706433/' => 'url_host',
            'http://0x7f000001/' => 'url_host',
            'http://0x7f.1/' => 'url_host',
            'http://127.1/' => 'url_host',
            'http://0177.0.0.1/' => 'url_host',
            'http://127.1./' => 'url_host',
            'http://example..org/' => 'url_host',
            'http://example.org../' => 'url_host',
            'http://bücher.example/' => 'url_host',
            'http://１２７.0.0.1/' => 'url_host',
            'http://[::1%25lo0]/' => 'url_host',
            'http://[::zz]/' => 'url_host',
            'http://ex%61mple.org/' => 'url_host',
            'http://example.org:80:80/' => 'url_host',
            'http://example.org/' . str_repeat('a', 2048) => 'url_invalid',
            'http://example.org/' . str_repeat('ü', 400) => 'url_invalid',
        ] as $url => $error) {
            assertSame($error, assertThrows(CheckFailure::class, fn () => TargetUrl::parse($url))->error, $url);
        }
    },

    'redirects are resolved against the current address' => function (): void {
        $url = TargetUrl::parse('https://example.org:8443/a/b?c=d');
        foreach ([
            'http://other.example/x' => 'http://other.example/x',
            '//other.example/x' => 'https://other.example/x',
            '/x y' => 'https://example.org:8443/x%20y',
            'x?y' => 'https://example.org:8443/a/x?y',
            '?y' => 'https://example.org:8443/a/b?y',
            '#top' => 'https://example.org:8443/a/b?c=d',
        ] as $location => $expected) {
            assertSame($expected, (string) $url->resolve($location), $location);
        }
        foreach (['ftp://example.org/', 'javascript:alert(1)', '//user@example.org/', 'http://127.1/'] as $location) {
            assertThrows(CheckFailure::class, fn () => $url->resolve($location));
        }
    },

    'the origin contains scheme, host and port' => function (): void {
        assertSame('https://example.org', TargetUrl::parse('https://EXAMPLE.org:443/x')->origin());
        assertSame('http://example.org:443', TargetUrl::parse('http://example.org:443/x')->origin());
    },
];
