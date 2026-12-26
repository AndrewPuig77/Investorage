<?php
// bootstrap.php - loaded first by every page and action:
// error handling, the session cookie, security headers and CSRF protection.

// Errors go to the server log, never to the visitor
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

// Links in the plain error pages below, from pages or from actions/
$appRoot = basename(dirname($_SERVER['SCRIPT_NAME'] ?? '')) === 'actions' ? '../' : '';

function plainPage($status, $title, $text) {
    global $appRoot;
    if (!headers_sent()) {
        http_response_code($status);
        header('Content-Type: text/html; charset=utf-8');
    }
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>' . htmlspecialchars($title) . ' | Investorage</title></head>'
        . '<body style="margin:0;padding:48px 24px;background:#fff;color:#17191C;font-family:system-ui,sans-serif">'
        . '<main style="max-width:520px"><h1 style="font-size:1.5rem;margin:0 0 12px">' . htmlspecialchars($title) . '</h1>'
        . '<p style="color:#5A6169;line-height:1.6">' . htmlspecialchars($text) . '</p>'
        . '<p><a style="color:#17191C" href="javascript:history.back()">Go back</a> &middot; '
        . '<a style="color:#17191C" href="' . $appRoot . 'activeHome.php">Dashboard</a></p></main></body></html>';
    exit();
}

// Anything unexpected, including database errors, is logged and shown as a plain message
set_exception_handler(function (Throwable $e) {
    error_log('Uncaught ' . get_class($e) . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    plainPage(500, 'Something went wrong', 'That didn\'t work. Please go back and try again. If it keeps happening, sign out and back in.');
});

$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https' || ($_SERVER['SERVER_PORT'] ?? '') === '443';
// On a real address, always the secure one. The cookie is there for a server that doesn't say it is on
// HTTPS: that is tried once, instead of going round forever.
if ($isHttps) {
    header('Strict-Transport-Security: max-age=86400');
    if (isset($_COOKIE['httpsTried'])) {
        setcookie('httpsTried', '', ['expires' => 1, 'path' => '/']);
    }
} elseif (in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET', 'HEAD'], true) && !isset($_COOKIE['httpsTried'])
    && preg_match('/^([a-z0-9-]+\.)+[a-z]{2,}(?=:80$|$)/iD', $_SERVER['HTTP_HOST'] ?? '', $host) && !preg_match('/\.(local|localhost|test|lan|home|internal)$/i', $host[0])) {
    setcookie('httpsTried', '1', ['expires' => time() + 3600, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
    header('Location: https://' . $host[0] . ($_SERVER['REQUEST_URI'] ?? '/'), true, 302);
    exit();
}

// Session cookie: not readable by scripts, not sent on cross-site requests, HTTPS-only when the site is on HTTPS
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.gc_maxlifetime', '3600');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// Security headers: nothing loaded from or sent to other sites, no framing (clickjacking), no MIME sniffing,
// no full URLs leaked. The barcode reader is WebAssembly.
if (!headers_sent()) {
    header('X-Frame-Options: DENY');
    header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline' 'wasm-unsafe-eval'; style-src 'self' 'unsafe-inline'; "
        . "img-src 'self' data: blob:; media-src 'self' blob:; connect-src 'self' data: blob:; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'");
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
}

// CSRF: every form post must carry this session's token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// For order numbers and the like. uniqid() is only the time, so two people could get the same one.
function randomCode($bytes = 6) {
    return bin2hex(random_bytes($bytes));
}

function csrfField() {
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars($_SESSION['csrf_token']) . '">';
}

function csrfToken() {
    return $_SESSION['csrf_token'];
}

// PHP keeps only the first max_input_vars fields of a form and drops the rest without a word.
// forms.js sends a long form as one JSON field; put it back into $_POST the way PHP would have.
if (is_string($_POST['packed'] ?? null)) {
    $packed = json_decode($_POST['packed'], true);
    $_POST = [];
    foreach (is_array($packed) ? $packed : [] as $field) {
        if (!is_string($field[0] ?? null) || !is_string($field[1] ?? null) || !preg_match('/^([^\[\]]+)((?:\[[^\[\]]*\])*)$/', $field[0], $name)) {
            continue;
        }
        preg_match_all('/\[([^\]]*)\]/', $name[2], $keys);
        $place = &$_POST[$name[1]];
        foreach ($keys[1] as $key) {
            if (!is_array($place)) {
                $place = [];
            }
            if ($key === '') {
                $place[] = null;
                $key = array_key_last($place);
            }
            $place = &$place[$key];
        }
        $place = $field[1];
        unset($place);
    }
} elseif ($_POST) {
    // Without scripts a long form arrives cut off. Saving part of it would be worse than not saving.
    $fieldCount = 0;
    array_walk_recursive($_POST, function () use (&$fieldCount) { $fieldCount++; });
    if ($fieldCount >= (int) ini_get('max_input_vars') - 20) {   // a field sent twice is counted once
        plainPage(413, 'That form was too long', 'Nothing was saved, because part of it would have been lost. Turn on JavaScript, or do it in smaller parts.');
    }
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $sentToken = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!is_string($sentToken) || !hash_equals($_SESSION['csrf_token'], $sentToken)) {
        error_log('CSRF token missing or wrong on ' . ($_SERVER['SCRIPT_NAME'] ?? 'unknown script'));
        plainPage(403, 'This form expired', 'For your security the form could not be sent. Go back, refresh the page, and try again.');
    }
}

// The day it is where the user is, as Y-m-d. The server's own clock can already be on tomorrow.
// assets/js/forms.js sends the browser's time zone; without it, the server's day has to do.
function localToday() {
    return (new DateTime('now', new DateTimeZone(userZone())))->format('Y-m-d');
}

// The database keeps every time in UTC (includes/connection.php). These show one where the user is.
function timeHere($stored, $format = 'M j, Y') {
    return (new DateTime($stored, new DateTimeZone('UTC')))->setTimezone(new DateTimeZone(userZone()))->format($format);
}

// Short: the year only when it isn't this one
function dayHere($stored) {
    return timeHere($stored, timeHere($stored, 'Y') === substr(localToday(), 0, 4) ? 'M j' : 'M j, Y');
}

// When a day starts where the user is, as the database keeps it. $plus 1 is the start of the day after.
function dayStart($day, $plus = 0) {
    return (new DateTime($day, new DateTimeZone(userZone())))->modify("+$plus days")->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
}

// How far the user's clock is from UTC, in seconds
function zoneOffset() {
    return (new DateTime('now', new DateTimeZone(userZone())))->getOffset();
}

function userZone() {
    static $zone = null;
    if ($zone === null) {
        $zone = $_COOKIE['timeZone'] ?? '';
        if (!is_string($zone) || !in_array($zone, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)) {
            $zone = date_default_timezone_get();
        }
    }
    return $zone;
}
