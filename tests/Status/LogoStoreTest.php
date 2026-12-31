<?php

declare(strict_types=1);

use App\Status\LogoStore;

/** One pixel. */
const TEST_PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

/** Calls $test with a store and a function that turns content into an entry of $_FILES. */
$with = static fn (callable $test) => withTempDir(static function (string $directory) use ($test): void {
    $upload = static function (string $content, int $error = UPLOAD_ERR_OK) use ($directory): array {
        $file = $directory . '/' . bin2hex(random_bytes(4));
        file_put_contents($file, $content);

        return ['name' => 'logo.png', 'type' => 'image/png', 'tmp_name' => $file, 'error' => $error, 'size' => strlen($content)];
    };
    $test(new LogoStore("{$directory}/logos"), $upload, $directory);
});

return [
    'a picture is stored under a random name and deleted again' => fn () => $with(function (LogoStore $store, Closure $upload, string $directory): void {
        $entry = $upload(base64_decode(TEST_PNG));
        assertSame(null, LogoStore::error($entry));
        $name = $store->add($entry['tmp_name']);
        assertSame(['image/png', 1, 1], array_slice(array_values($store->find($name)), 1));
        assertTrue($name !== $store->add($entry['tmp_name']));
        $store->delete($name);
        assertSame(null, $store->find($name));
        assertSame(1, count(glob("{$directory}/logos/*")));
    }),

    'the content decides, not the name' => fn () => $with(function (LogoStore $store, Closure $upload): void {
        $png = base64_decode(TEST_PNG);
        $large = substr_replace($png, pack('N', 2_001), 16, 4);
        foreach ([
            'logo_type' => ['', '<?php echo 1;', '<svg xmlns="http://www.w3.org/2000/svg"><script>1</script></svg>', base64_decode('R0lGODlhAQABAAAAACw=')],
            'logo_pixels' => [$large],
            'logo_size' => [$png . str_repeat('x', 512 * 1024)],
        ] as $error => $contents) {
            foreach ($contents as $content) {
                assertSame("status_pages.error.{$error}", LogoStore::error($upload($content)));
            }
        }
        if (function_exists('imagecreatefromstring')) {
            assertSame('status_pages.error.logo_type', LogoStore::error($upload(substr($png, 0, 40))));
        }
    }),

    'failed uploads are reported' => fn () => $with(function (LogoStore $store, Closure $upload): void {
        assertSame([false, false, true], [LogoStore::isSent(null), LogoStore::isSent($upload('', UPLOAD_ERR_NO_FILE)), LogoStore::isSent($upload('', UPLOAD_ERR_PARTIAL))]);
        assertSame('status_pages.error.logo_size', LogoStore::error($upload('', UPLOAD_ERR_INI_SIZE)));
        assertSame('status_pages.error.logo_upload', LogoStore::error($upload('', UPLOAD_ERR_PARTIAL)));
        assertSame('status_pages.error.logo_upload', LogoStore::error(['tmp_name' => ['a'], 'error' => [0]]));
    }),

    'names cannot leave the directory' => fn () => $with(function (LogoStore $store): void {
        foreach ([null, '', '../config/config.php', str_repeat('a', 32) . '.php', str_repeat('a', 32) . ".png\n"] as $name) {
            assertSame(null, $store->find($name));
        }
    }),
];
