<?php
// Require this FIRST in any JSON endpoint (before config.php).
// Guarantees the response is always valid JSON, even when PHP raises a warning/fatal error.
ini_set('display_errors', '0');
ob_start();

function jsonOut(array $data, int $code = 200): void {
    while (ob_get_level()) ob_end_clean();
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}
function jsonFail(string $m, int $c = 400): void { jsonOut(['error' => $m], $c); }

function jsonDebugOn(): bool {
    return (defined('DONATION_DEBUG') && DONATION_DEBUG)
        || in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
}

set_error_handler(function ($no, $str, $file, $line) {
    if (!(error_reporting() & $no)) return false;
    if (in_array($no, [E_NOTICE, E_USER_NOTICE, E_DEPRECATED, E_USER_DEPRECATED], true)) return true;
    throw new ErrorException($str, 0, $no, $file, $line);
});

set_exception_handler(function ($e) {
    error_log('[donation] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    jsonOut(['error' => jsonDebugOn()
        ? $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')'
        : 'Server error, please try again'], 500);
});

register_shutdown_function(function () {
    $e = error_get_last();
    if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        error_log('[donation fatal] ' . $e['message'] . ' @ ' . $e['file'] . ':' . $e['line']);
        jsonOut(['error' => jsonDebugOn() ? $e['message'] : 'Server error, please try again'], 500);
    }
});
