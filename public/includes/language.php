<?php
// language.php - shows the pages in Spanish. The pages themselves are written in English; the finished page is
// translated on its way out with the list in assets/js/es.js, which the browser uses as well for texts that
// scripts put on the page. A text that isn't in the list stays in English. What people typed in, such as the
// name of an item, is printed with own() and stays as it is; scripts use translate="no" for that.
//
// In the list {n} stands for a number, {x} for something that stays as it is, and {t} for something that is
// translated itself, {d} for a date. {1} and {2} in the Spanish put the first and second of them in another order.

// What the person chose on their account page, or else on this device, or else what their browser asks for
function language() {
    $chosen = ($_SESSION['Language'] ?? '') ?: ($_COOKIE['lang'] ?? null);
    if (!in_array($chosen, ['en', 'es'], true)) {
        $chosen = str_starts_with(strtolower($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''), 'es') ? 'es' : 'en';
    }
    return $chosen;
}

// Around someone's own words while the page is being made. Taken out again before it is sent.
const OWN_START = "\u{E000}";
const OWN_END   = "\u{E001}";

function own($text) {
    $text = htmlspecialchars((string) $text);
    return language() === 'es' && $text !== '' ? OWN_START . $text . OWN_END : $text;
}

const GAPS = ['n' => '([\d.,]*\d)', 'x' => '(.+?)', 't' => '(.+?)', 'd' => '([A-Z][a-z]{2} \d{1,2}(?:, \d{4})?)'];
const SPANISH_MONTHS = ['Jan' => 'enero', 'Feb' => 'febrero', 'Mar' => 'marzo', 'Apr' => 'abril', 'May' => 'mayo', 'Jun' => 'junio', 'Jul' => 'julio',
    'Aug' => 'agosto', 'Sep' => 'septiembre', 'Oct' => 'octubre', 'Nov' => 'noviembre', 'Dec' => 'diciembre'];

// The list, with the texts that have a {place} sorted by their first word, the most exact ones first
function spanishList() {
    static $list = null;
    if ($list === null) {
        $file  = file_get_contents(__DIR__ . '/../assets/js/es.js');
        $start = strpos($file, '{"');
        $list  = ['exact' => json_decode(substr($file, $start, strpos($file, "\n}", $start) + 2 - $start), true) ?: [], 'like' => []];
        foreach ($list['exact'] as $english => $spanish) {
            if (preg_match('/\{[nxtd]\}/', $english)) {
                $word = preg_match('/^[^\s{]+(?=\s)/', $english, $m) ? $m[0] : '';
                $list['like'][$word][] = [strlen(preg_replace('/\{[nxtd]\}/', '', $english)), $english, $spanish];
                unset($list['exact'][$english]);
            }
        }
        foreach ($list['like'] as &$some) {
            usort($some, fn($a, $b) => $b[0] <=> $a[0] ?: strcmp($a[1], $b[1]));
        }
    }
    return $list;
}

const SENTENCE = '/[.?!] [\p{Lu}\d]/u';   // where a new one starts

// Tries the texts with {places}. What fills one normally stops at the end of a sentence, unless $long:
// then only texts that end in at least that many letters of their own count.
function likeInSpanish($text, $deep, $long = null) {
    $like = spanishList()['like'];
    $gaps = $long !== null ? GAPS : array_fill_keys(['x', 't'], '((?:(?![.?!] [\p{Lu}\d]|; ).)+?)') + GAPS;
    $word = strstr($text, ' ', true);
    foreach ($word ? [$word, ''] : [''] as $first) {
        foreach ($like[$first] ?? [] as [, $english, $spanish]) {
            // Most can be ruled out by the words after the last {place}, which is quicker than a pattern
            $end = substr($english, strrpos($english, '}') + 1);
            if (strlen($end) < $long || ($end !== '' && !str_ends_with($text, $end))) {
                continue;
            }
            $pattern = '';
            $kinds   = [];
            foreach (preg_split('/\{([nxtd])\}/', $english, -1, PREG_SPLIT_DELIM_CAPTURE) as $i => $part) {
                $pattern .= $i % 2 ? $gaps[$part] : preg_quote($part, '/');
                if ($i % 2) $kinds[] = $part;
            }
            if (!preg_match('/^' . $pattern . '$/us', $text, $m)) {
                continue;
            }
            $at = 0;
            return preg_replace_callback('/\{([nxtd]|\d)\}/', function ($p) use ($m, $kinds, &$at, $deep) {
                $which = ctype_digit($p[1]) ? (int) $p[1] : ++$at;
                return ($kinds[$which - 1] ?? '') === 't' ? inSpanish($m[$which], $deep + 1) ?? $m[$which] : $m[$which] ?? '';
            }, $spanish);
        }
    }
    return null;
}

// One text in Spanish, or null when the list has nothing for it
function inSpanish($text, $deep = 0) {
    static $known = [];
    if (!array_key_exists($text, $known)) {
        $known[$text] = findSpanish($text, $deep);
    }
    return $known[$text];
}

// A text that is in the list as a whole
function wholeInSpanish($text, $deep) {
    $exact = spanishList()['exact'];
    if (isset($exact[$text])) {
        return $exact[$text];
    }
    if (($spanish = likeInSpanish($text, $deep) ?? (preg_match(SENTENCE, $text) ? likeInSpanish($text, $deep, 12) : null)) !== null) {
        return $spanish;
    }
    // The same with a small or capital first letter
    $isSmall = lcfirst($text) === $text;
    $spanish = $exact[$isSmall ? ucfirst($text) : lcfirst($text)] ?? null;
    if ($spanish === null) {
        return null;
    }
    $letter = mb_substr($spanish, 0, 1);
    return ($isSmall ? mb_strtolower($letter) : mb_strtoupper($letter)) . mb_substr($spanish, 1);
}

// A few texts in one: as many parts as possible at a time, or null when the list has none of them
function partsInSpanish($parts, $between, $deep) {
    $count = count($parts);
    $found = false;
    $done  = [];
    for ($i = 0; $i < $count && $count > 1; $i = $end) {
        for ($end = $count > 8 ? $i + 1 : $count; $end > $i + 1; $end--) {
            if (($spanish = wholeInSpanish(implode($between, array_slice($parts, $i, $end - $i)), $deep)) !== null) {
                break;
            }
        }
        if ($end === $i + 1) {
            $spanish = inSpanish($parts[$i], $deep + 1);
        }
        $found  = $found || $spanish !== null;
        $done[] = $spanish ?? $parts[$i];
    }
    return $found ? implode($between, $done) : null;
}

function findSpanish($text, $deep) {
    if ($deep > 6 || strlen($text) > 2000 || !preg_match('/[A-Za-z]{2}/', $text)) {
        return null;
    }
    if (str_ends_with($text, ' | Investorage')) {   // the title of a page
        $page = inSpanish(substr($text, 0, -14), $deep + 1);
        return $page === null ? null : $page . ' | Investorage';
    }
    if (($spanish = wholeInSpanish($text, $deep)) !== null) {
        return $spanish;
    }
    if (preg_match('/^([.,:;] )(.+)$/us', $text, $m)) {
        return ($spanish = inSpanish($m[2], $deep + 1)) === null ? null : $m[1] . $spanish;
    }
    if (preg_match('/^([^.?!]+?: )(.+)$/us', $text, $m) && ($spanish = wholeInSpanish($m[2], $deep)) !== null) {
        return $m[1] . $spanish;
    }
    $sentences = preg_split('/(?<=[.?!]) /', $text);
    if (($spanish = partsInSpanish($sentences, ' ', $deep)) !== null) {
        return $spanish;
    }
    if (preg_match('/^(.*[^\s.:,…])([.:,…]+)$/us', $text, $m) && ($part = inSpanish($m[1], $deep + 1)) !== null) {
        return $part . $m[2];
    }
    foreach (['; ', ', ', ': '] as $between) {
        if (($spanish = partsInSpanish(explode($between, $text), $between, $deep)) !== null) {
            return $spanish;
        }
    }
    return count($sentences) > 1 ? likeInSpanish($text, $deep, 0) : null;   // "Let J. Smith in"
}

// "Dec 26, 2026" and "December 26" the Spanish way
function spanishDates($text) {
    return preg_replace_callback('/\b(Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)(uary|ruary|ch|il|e|y|ust|tember|ober|ember)? (\d{1,2})\b(?:, (\d{4})\b)?/', function ($m) {
        $month = SPANISH_MONTHS[$m[1]];
        return ($m[2] ?? '') !== '' ? "$m[3] de $month" . (isset($m[4]) ? " de $m[4]" : '') : "$m[3] " . mb_substr($month, 0, 3) . (isset($m[4]) ? " $m[4]" : '');
    }, $text);
}

// A text from the page, with the spaces around it kept
function spanishText($text) {
    if (!preg_match('/[A-Za-z]{2}/', preg_replace('/' . OWN_START . '.*?' . OWN_END . '/su', '', $text))) {
        return $text;   // nothing to read, or only someone's own words
    }
    $plain = trim(preg_replace('/\s+/', ' ', html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    $new   = spanishDates(inSpanish($plain) ?? $plain);
    if ($new === $plain) {
        return $text;
    }
    preg_match('/^\s*/', $text, $before);
    preg_match('/\s*$/', $text, $after);
    return $before[0] . htmlspecialchars($new, ENT_QUOTES) . $after[0];
}

// Runs $change over every text on a page that a person can read. An element it is done with gets
// data-done, so language.js leaves it alone.
function eachText($html, $change) {
    $attribute = '/(\s(?:placeholder|aria-label|title|alt|data-confirm|label|data-scan|data-label)=")([^"]+)(")/';
    preg_match_all('~<!--.*?-->|<(script|style|svg|textarea)\b.*?</\1>|<(\w+)\b[^>]*\stranslate="no"[^>]*>.*?</\2>|<(/?)([a-zA-Z!][\w-]*)(?:"[^"]*"|\'[^\']*\'|[^>"\'])*+>|[^<]+~s', $html, $found, PREG_SET_ORDER);
    $parts = [];
    $open  = [];   // where the tags around this place are in $parts
    $isDone = false;
    foreach ($found as $m) {
        $part = $m[0];
        $at   = count($parts);
        if ($part[0] !== '<') {
            $new = $change($part);
            $tag = $open ? end($open)[1] : null;
            if ($tag !== null && ($new !== $part || str_contains($part, OWN_START))) {
                $parts[$tag] = markDone($parts[$tag]);
            }
            // An <option> without a value sends its text, so it gets one before the text changes
            if ($new !== $part && $tag !== null && $tag === $at - 1 && end($open)[0] === 'option' && !str_contains($parts[$tag], 'value=')) {
                $parts[$tag] = substr($parts[$tag], 0, -1) . ' value="' . trim($part) . '">';
            }
            $parts[] = $new;
            continue;
        }
        if (($m[1] ?? '') === 'script' || ($m[1] ?? '') === 'style' || str_starts_with($part, '<!')) {
            $parts[] = $part;
            continue;
        }
        $end = ($m[1] ?? '') !== '' || ($m[2] ?? '') !== '' ? strpos($part, '>') : strlen($part);   // only the tag, not what is inside
        $tag = preg_replace_callback($attribute, function ($a) use ($change, &$isDone) {
            $new    = $change($a[2]);
            $isDone = $isDone || $new !== $a[2] || str_contains($a[2], OWN_START);
            return $a[1] . $new . $a[3];
        }, substr($part, 0, $end));
        $parts[] = ($isDone ? markDone($tag) : $tag) . substr($part, $end);
        $isDone   = false;
        $name    = strtolower($m[4] ?? '');
        if ($name === '') {
            continue;
        }
        if ($m[3] === '') {
            if (!in_array($name, ['input', 'br', 'img', 'meta', 'link', 'hr', 'col', 'source', 'wbr'], true)) {
                $open[] = [$name, $at];
            }
        } elseif (in_array($name, array_column($open, 0), true)) {
            while (array_pop($open)[0] !== $name);
        }
    }
    return implode('', $parts);
}

function markDone($tag) {
    return str_contains($tag, ' data-done') ? $tag : preg_replace('/^<[\w-]+/', '$0 data-done', $tag);
}

function spanishPage($html) {
    if (str_contains(substr($html, 0, 3000), '<html')) {   // not a file
        $html = preg_replace('/<html\b[^>]*>/', '<html lang="es">', eachText($html, 'spanishText'), 1);
    }
    return str_replace([OWN_START, OWN_END], '', $html);
}
