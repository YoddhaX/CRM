<?php

declare(strict_types=1);

use Tester\Assert;

require dirname(__DIR__, 2) . '/bootstrap.php';

$indexSource = (string) file_get_contents(APP_ROOT . '/index.php');

$capturePos = strpos($indexSource, 'TelemetryService::captureNotFound');
$authPos = strpos($indexSource, 'AuthenticationManager::ensureAuthentication');

Assert::true($capturePos !== false, 'index.php should call TelemetryService::captureNotFound');
Assert::true($authPos !== false, 'index.php should call AuthenticationManager::ensureAuthentication');
Assert::true($capturePos < $authPos, 'Signed-out page_not_found capture must run before ensureAuthentication() redirects');

// Verify the pre-auth guard checks $_idx_safeShortPath === null and skips js/css assets.
$preAuthSlice = substr($indexSource, 0, (int) $authPos);
Assert::contains('$_idx_safeShortPath === null', $preAuthSlice);
Assert::contains("['js', 'css']", $preAuthSlice);
Assert::contains('!$_idx_isWebRoot', $preAuthSlice);
