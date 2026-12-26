<?php
// Logging in, with or without a second step

// Fills the session for this person. The session gets a new ID, so one planted before the login is useless.
function signIn(array $person) {
    session_regenerate_id(true);
    unset($_SESSION['mark'], $_SESSION['isDemoAccount'], $_SESSION['halfway'], $_SESSION['undo']);
    $_SESSION['email']    = $person['email'];
    $_SESSION['userName'] = $person['userName'];
    $_SESSION['userID']   = $person['UserID'];
    $_SESSION['Role']     = $person['Role'];
    $_SESSION['GroupID']  = $person['GroupID'];
}

// The first page after signing in
function homePage() {
    return $_SESSION['Role'] === 'Floor' ? 'work.php' : 'activeHome.php';
}

const BASE32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

function newTotpSecret() {
    return implode('', array_map(fn() => BASE32[random_int(0, 31)], range(1, 32)));
}

// The six digits an authenticator app shows in a half minute (RFC 6238)
function totpCode($secret, $step) {
    $bits = '';
    foreach (str_split($secret) as $letter) {
        $bits .= str_pad(decbin(strpos(BASE32, $letter)), 5, '0', STR_PAD_LEFT);
    }
    $key  = implode('', array_map(fn($byte) => chr(bindec($byte)), str_split(substr($bits, 0, intdiv(strlen($bits), 8) * 8), 8)));
    $hash = hash_hmac('sha1', pack('J', $step), $key, true);
    $at   = ord($hash[19]) & 15;
    return str_pad((string) ((unpack('N', substr($hash, $at, 4))[1] & 0x7FFFFFFF) % 1000000), 6, '0', STR_PAD_LEFT);
}

// The half minute this code belongs to, or null. A phone's clock may be a little off, and a code works once.
function totpStep($secret, $code, $lastStep = 0) {
    $code = preg_replace('/\D/', '', $code);
    $now  = intdiv(time(), 30);
    foreach ([0, -1, 1] as $off) {
        if ($now + $off > $lastStep && hash_equals(totpCode($secret, $now + $off), $code)) {
            return $now + $off;
        }
    }
    return null;
}
