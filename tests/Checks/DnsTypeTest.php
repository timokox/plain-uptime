<?php

declare(strict_types=1);

use App\Checks\CheckResult;
use App\Checks\Credentials;
use App\Checks\DnsType;
use App\Checks\MonitorForm;

/** Checks against records as dns_get_record() returns them, null for a name server that fails. */
$check = static fn (?array $records, string $type, array $expected = []): CheckResult => (new DnsType(static fn (): ?array => $records))->create(
    ['target' => 'example.org', 'settings' => ['record_type' => $type, 'expected' => $expected]],
    static fn (): array => throw new LogicException('DNS must not ask for addresses to connect to.'),
    5,
)->run();
$a = static fn (string $ip): array => ['type' => 'A', 'ip' => $ip];
$post = ['domain' => 'Example.org.', 'record_type' => 'MX', 'expected' => " 10 Mail.Example.org. \r\n\r\nmail2.example.org", 'interval' => '300', 'confirm_failures' => '2', 'reminder' => '0'];

return [
    'all expected records have to exist, in any order and next to others' => function () use ($check, $a): void {
        $records = [$a('192.0.2.2'), $a('192.0.2.1'), $a('10.0.0.1')];
        assertSame([true, null], [$check($records, 'A', ['192.0.2.1', '192.0.2.2'])->isOk, $check($records, 'A')->error]);
        $result = $check($records, 'A', ['192.0.2.1', '192.0.2.3']);
        assertSame([false, 'dns_different', '10.0.0.1, 192.0.2.1, 192.0.2.2'], [$result->isOk, $result->error, $result->detail]);
    },

    'no record and no answer are different errors' => function () use ($check): void {
        assertSame('dns_missing', $check([], 'A')->error);
        assertSame('dns_missing', $check([['type' => 'CNAME', 'target' => 'x.example.org']], 'A')->error);
        assertSame('dns_failed', $check(null, 'A')->error);
    },

    'every type is compared in its usual form' => function () use ($check): void {
        assertSame(true, $check([['type' => 'AAAA', 'ipv6' => '2001:DB8:0:0::1']], 'AAAA', ['2001:db8::1'])->isOk);
        assertSame(true, $check([['type' => 'CNAME', 'target' => 'WWW.example.org.']], 'CNAME', ['www.example.org'])->isOk);
        assertSame(true, $check([['type' => 'NS', 'target' => 'ns1.example.org']], 'NS', ['ns1.example.org'])->isOk);
        assertSame(true, $check([['type' => 'TXT', 'txt' => 'v=spf1 -all']], 'TXT', ['v=spf1 -all'])->isOk);
        assertSame('dns_different', $check([['type' => 'TXT', 'txt' => 'V=spf1 -all']], 'TXT', ['v=spf1 -all'])->error);
        $mail = [['type' => 'MX', 'pri' => 10, 'target' => 'mail.example.org']];
        assertSame([true, true], [$check($mail, 'MX', ['10 mail.example.org'])->isOk, $check($mail, 'MX', ['mail.example.org'])->isOk]);
        assertSame('dns_different', $check($mail, 'MX', ['20 mail.example.org'])->error);
        assertSame('0 .', $check([['type' => 'MX', 'pri' => 0, 'target' => '']], 'MX', ['mail.example.org'])->detail);
    },

    'a very long or damaged answer is shortened' => function () use ($check): void {
        $detail = $check([['type' => 'TXT', 'txt' => "\xff" . str_repeat('ü', 5000)]], 'TXT', ['a'])->detail;
        assertTrue(mb_check_encoding($detail, 'UTF-8') && mb_strlen($detail) <= 500);
    },

    'the form cleans up domain and records' => function () use ($post): void {
        $form = new MonitorForm(new DnsType());
        $result = $form->validate($post);
        assertSame([], $result['errors']);
        assertSame(['example.org', 'example.org', 5], [$result['values']['target'], $result['values']['name'], $result['values']['timeout_seconds']]);
        assertSame(['record_type' => 'MX', 'expected' => ['10 mail.example.org', 'mail2.example.org']], $result['values']['settings']);
        assertSame("10 mail.example.org\nmail2.example.org", $form->fromMonitor($result['values'], new Credentials())['expected']);
        assertSame([], $form->validate([...$post, 'expected' => ''])['values']['settings']['expected']);
    },

    'records that do not fit the type are refused' => function () use ($post): void {
        $form = new MonitorForm(new DnsType());
        foreach ([
            ['A', '2001:db8::1'], ['A', 'example.org'], ['AAAA', '192.0.2.1'], ['CNAME', '192.0.2.1'], ['NS', 'a b'],
            ['MX', 'ten mail.example.org'], ['MX', '10'], ['TXT', "a\tb\x01"], ['TXT', implode("\n", range(1, 21))],
        ] as [$type, $expected]) {
            assertSame(['expected'], array_keys($form->validate([...$post, 'record_type' => $type, 'expected' => $expected])['errors']), "{$type} {$expected}");
        }
        foreach (['', '192.0.2.1', 'https://example.org', 'a b'] as $domain) {
            assertSame(['domain'], array_keys($form->validate([...$post, 'domain' => $domain])['errors']), $domain);
        }
        assertSame(['record_type'], array_keys($form->validate([...$post, 'record_type' => 'ANY'])['errors']));
    },
];
