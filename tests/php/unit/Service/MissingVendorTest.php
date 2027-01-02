<?php

declare(strict_types=1);

use Tester\Assert;

require dirname(__DIR__, 2) . '/bootstrap.php';

$root = sys_get_temp_dir() . '/crm-missing-vendor-' . bin2hex(random_bytes(6));
mkdir($root . '/src/errors', 0700, true);
mkdir($root . '/src/Include');
mkdir($root . '/tmp');

$listener = stream_socket_server('tcp://127.0.0.1:0');
$address = stream_socket_get_name($listener, false);
fclose($listener);

copy(APP_ROOT . '/errors/missing-vendor.php', $root . '/src/errors/missing-vendor.php');
copy(APP_ROOT . '/errors/template.php', $root . '/src/errors/template.php');
copy(APP_ROOT . '/composer.json', $root . '/src/composer.json');
file_put_contents($root . '/src/Include/PostHogProject.php', "<?php\nconst POSTHOG_PROJECT_KEY = 'test';\nconst POSTHOG_PROJECT_HOST = 'http://$address';\n");
file_put_contents($root . '/src/Include/SystemID.php', "<?php\n\nreturn 'install-mv';\n");
file_put_contents($root . '/collector.php', '<?php file_put_contents(__DIR__ . "/payloads.log", file_get_contents("php://input") . "\n", FILE_APPEND); http_response_code(200);');
file_put_contents(
    $root . '/run-api.php',
    '<?php $_SERVER["REQUEST_URI"] = "/api/persons"; require __DIR__ . "/src/errors/missing-vendor.php";'
);

$environment = array_diff_key(getenv(), array_flip(['CI', 'CONTINUOUS_INTEGRATION', 'PHP_TEST_DISPOSABLE_DB', 'CHURCHCRM_DISABLE_POSTHOG_TELEMETRY']));

$server = proc_open([PHP_BINARY, '-S', $address, $root . '/collector.php'], [1 => ['file', $root . '/server.log', 'a'], 2 => ['file', $root . '/server.log', 'a']], $pipes);
try {
    for ($attempt = 0; $attempt < 100 && !($socket = @stream_socket_client('tcp://' . $address)); $attempt++) {
        usleep(20000);
    }
    fclose($socket);

    $process = proc_open([PHP_BINARY, '-d', 'sys_temp_dir=' . $root . '/tmp', $root . '/run-api.php'], [1 => ['pipe', 'w']], $runPipes, null, $environment);
    $stdout = (string) stream_get_contents($runPipes[1]);
    proc_close($process);

    $body = json_decode($stdout, true);
    Assert::type('array', $body);
    Assert::same(503, $body['code'] ?? null);
    Assert::true(isset($body['error']) && isset($body['hint']));

    $payloads = (string) @file_get_contents($root . '/payloads.log');
    Assert::contains('install_failed', $payloads);
    Assert::contains('missing_vendor', $payloads);
} finally {
    proc_terminate($server);
    proc_close($server);
}
