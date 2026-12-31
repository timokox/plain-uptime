<?php

declare(strict_types=1);

use App\Core\Signer;
use App\Status\PageAccess;

$access = new PageAccess(new Signer(TEST_KEY));
$page = ['id' => 5, 'password_hash' => 'hash'];

return [
    'a cookie opens its own page until it expires' => function () use ($access, $page): void {
        $cookie = $access->create($page, 1_000);
        assertTrue($access->isAllowed($page, $cookie, 1_000));
        assertTrue($access->isAllowed($page, $cookie, 999 + PageAccess::LIFETIME_SECONDS));
        assertSame(false, $access->isAllowed($page, $cookie, 1_000 + PageAccess::LIFETIME_SECONDS));
        assertSame(false, $access->isAllowed(['id' => 6] + $page, $cookie, 1_000), 'another page');
        assertSame(false, $access->isAllowed(['password_hash' => 'new'] + $page, $cookie, 1_000), 'a new password');
    },

    'made-up cookies are refused' => function () use ($access, $page): void {
        [, $signature] = explode('.', $access->create($page, 1_000));
        foreach ([null, '', [], '1', 'x.y', '99999999999.' . $signature, '99999999999.' . str_repeat('0', 64)] as $cookie) {
            assertSame(false, $access->isAllowed($page, $cookie, 1_000));
        }
        assertTrue($access->isAllowed(['id' => 5, 'password_hash' => null], null, 1_000), 'no password, no cookie');
    },

    'only forms of this website are accepted' => function (): void {
        $is = static fn (array $server): bool => PageAccess::isOwnForm($server + ['HTTP_HOST' => 'status.example:8080']);
        assertTrue($is(['HTTP_ORIGIN' => 'http://status.example:8080']));
        assertTrue($is(['HTTP_ORIGIN' => 'https://status.example:8080']), 'HTTPS ends at a proxy');
        assertTrue($is(['HTTP_SEC_FETCH_SITE' => 'same-origin', 'HTTP_ORIGIN' => 'https://public.example']), 'the proxy changes the host');
        foreach ([[], ['HTTP_ORIGIN' => 'null'], ['HTTP_ORIGIN' => 'http://status.example'], ['HTTP_ORIGIN' => 'http://evil.example'],
            ['HTTP_SEC_FETCH_SITE' => 'cross-site', 'HTTP_ORIGIN' => 'http://status.example:8080'], ['HTTP_SEC_FETCH_SITE' => 'same-site'], ['HTTP_SEC_FETCH_SITE' => 'none']] as $server) {
            assertSame(false, $is($server), json_encode($server));
        }
    },
];
