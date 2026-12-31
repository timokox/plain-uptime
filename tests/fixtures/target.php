<?php

declare(strict_types=1);

// Target for the network tests, started by hand as tests/run.php explains. Answers as the address asks:
//   /status/404        this status
//   /slow/1500         200 after so many milliseconds
//   /redirect/302?to=  redirect to this address
//   /method/HEAD       200 for this method, otherwise 405
//   /with-secrets      200 when the test credentials arrive, otherwise 401
//   /without-secrets   200 when no credentials arrive, otherwise 400
//   /flaky/name        500 for the first request with this name, then 200
//   /text/gzip?body=   this body, compressed if asked for in the address, after ?before= other bytes
//   /cut               200 with a body that ends too early
//   /endless           200 with a body that does not end

if (PHP_SAPI !== 'cli-server') {
    exit;
}

[, $action, $value] = [...explode('/', (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH)), '', ''];
$user = $_SERVER['PHP_AUTH_USER'] ?? null;
$header = $_SERVER['HTTP_X_TEST'] ?? null;

switch ($action) {
    case 'status':
        http_response_code((int) $value);
        break;
    case 'slow':
        usleep((int) $value * 1000);
        break;
    case 'redirect':
        header('Location: ' . $_GET['to'], true, (int) $value);
        break;
    case 'method':
        http_response_code($_SERVER['REQUEST_METHOD'] === $value ? 200 : 405);
        break;
    case 'with-secrets':
        $isComplete = $user === 'user' && ($_SERVER['PHP_AUTH_PW'] ?? null) === 'pa:ss' && $header === 'secret';
        http_response_code($isComplete ? 200 : 401);
        break;
    case 'without-secrets':
        http_response_code($user === null && $header === null ? 200 : 400);
        break;
    case 'flaky':
        // mkdir() succeeds only once.
        http_response_code(@mkdir(sys_get_temp_dir() . '/flaky-' . basename($value)) ? 500 : 200);
        break;
    case 'text':
        header('Content-Type: ' . ($_GET['type'] ?? 'text/html'));
        $body = str_repeat('-', (int) ($_GET['before'] ?? 0)) . $_GET['body'];
        if ($value === 'gzip') {
            header('Content-Encoding: gzip');
            $body = gzencode($body);
        }
        echo $body;
        exit;
    case 'cut':
        header('Content-Length: 100');
        break;
    case 'endless':
        while (!connection_aborted()) {
            echo str_repeat('x', 8192);
            flush();
            usleep(10_000);
        }
        break;
}
echo 'ok';
