<?php
// indexElements.php - the parts every page shares: $head, $nav (signed out), $navActive (signed in) and $footer

require_once __DIR__ . '/language.php';
if (language() === 'es') {
    ob_start('spanishPage');
}

$license =
'<!DOCTYPE html>
<!--The MIT License (MIT)-->';

// A file from assets/, with its change time so browsers fetch it again after an update
function asset($path) {
    return 'assets/' . $path . '?v=' . @filemtime(__DIR__ . '/../assets/' . $path);
}

// The same for the libraries in lib/
function lib($path) {
    return 'lib/' . $path . '?v=' . @filemtime(__DIR__ . '/../lib/' . $path);
}

// Each page adds its own <title>
$head = '
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link rel="icon" href="' . asset('images/logo.svg') . '" type="image/svg+xml">
  <link rel="stylesheet" href="' . lib('bootstrap/bootstrap.min.css') . '">
  <script src="' . lib('bootstrap/bootstrap.bundle.min.js') . '"></script>
  <link rel="stylesheet" href="' . lib('fonts.css') . '">
  <link rel="stylesheet" href="' . asset('css/app.css') . '">
  ' . (language() === 'es' ? '<script src="' . asset('js/es.js') . '" defer></script><script src="' . asset('js/language.js') . '" defer></script>' : '') . '
  <script src="' . asset('js/forms.js') . '" defer></script>
  <script src="' . asset('js/scan.js') . '" defer></script>';
// Leaves out what this person's role can't do: <button data-needs="items">. access.php refuses it as well.
if (isset($_SESSION['userID']) && function_exists('can')) {
    $cannot = array_filter(array_keys(ABILITIES), fn($what) => !can($what));
    if ($cannot) {
        $head .= '<style>' . implode(', ', array_map(fn($what) => "[data-needs=$what]", $cannot)) . ' { display: none !important; }</style>';
    }
}

// The small 3D objects (canvas.detail). Pages that show one print this at the end of the body.
$scripts3d = '
  <script src="' . asset('js/three.min.js') . '"></script>
  <script src="' . asset('js/detail.js') . '"></script>';

$logo = '<svg viewBox="0 0 32 32" aria-hidden="true"><path fill="currentColor" d="M4.5 16 15.4 21.7V31.5L4.5 25.7zM27.5 16 16.6 21.7V31.5L27.5 25.7z"/><path fill="currentColor" opacity=".55" d="M12.5 11 5.2 14.9 16 20.5 26.8 14.9 19.5 11V16.5H12.5z"/><path fill="#FF7A2F" d="M16 .5 23 7.8H18.7V15H13.3V7.8H9z"/></svg>';
$brand = fn($href) => '<a class="brand" href="' . $href . '">' . $logo . '<span>Investorage</span></a>';

// Switches the language on this device, and for the account when signed in
$otherLanguage = '<form class="language" action="actions/setLanguage.php" method="post">' . csrfField()
    . '<input type="hidden" name="to" value="' . htmlspecialchars(basename($_SERVER['PHP_SELF']) . (($_SERVER['QUERY_STRING'] ?? '') !== '' ? '?' . $_SERVER['QUERY_STRING'] : '')) . '">'
    . (language() === 'es' ? '<button name="language" value="en" lang="en" translate="no">English</button>' : '<button name="language" value="es" lang="es" translate="no">Español</button>') . '</form>';

$nav = '
<header class="site-top">
  ' . $brand('index.php') . '
  <div>' . $otherLanguage . '<a href="logIn.php">Log in</a><a class="btn btn-secondary btn-sm" href="logInSignUp.php">Create an account</a></div>
</header>';

// Signed in: the main menu. Each entry stays lit on the pages listed with it.
$currentPage = basename($_SERVER['PHP_SELF']);
$menu = [
    ['activeHome.php', 'Dashboard', 'M3 11l9-7 9 7v9H3zM9 20v-6h6v6', []],
    ['searchInventory.php', 'Inventory', 'M3 8l9-4 9 4v9l-9 4-9-4zM3 8l9 4 9-4M12 12v9', ['item.php', 'stockImport.php', 'labels.php', 'stockCounts.php', 'stockCount.php', 'batches.php']],
    ['warehouseMap.php', 'Map', 'M4 3v18M20 3v18M4 9h16M4 16h16M8 9V5h4v4M12 16v-4h4v4', ['editMap.php']],
    ['orderManagement.php', 'Orders', 'M2 6h12v11H2zM14 10h4l4 4v3h-8M7 20a2 2 0 100-4 2 2 0 000 4M18 20a2 2 0 100-4 2 2 0 000 4',
        ['newOrder.php', 'editOrder.php', 'receiveOrder.php', 'exportOrder.php', 'exportWarehouseView.php', 'exportWarehouseManagement.php', 'warehouseExport.php', 'connections.php', 'pickList.php', 'pack.php', 'returns.php', 'takeBack.php', 'regular.php', 'contacts.php', 'contact.php']],
    ['inventoryReport.php', 'Reports', 'M4 20V10M10 20V4M16 20v-7M21 20H3', ['week.php']],
];
if (function_exists('can') && ($_SESSION['Role'] ?? '') === 'Floor') {   // starts with the jobs, not the figures
    $menu[0] = ['work.php', 'Jobs', 'M9 4h6v3H9zM9 5H5v16h14V5h-4M8 13l2 2 4-4M8 18h7', ['putAway.php', 'pack.php', 'activeHome.php']];
} else {
    $menu[0][3] = ['work.php', 'putAway.php'];
}
if (function_exists('can') && !can('reports')) {
    array_pop($menu);
}
$menuLinks = '';
foreach ($menu as [$href, $label, $icon, $also]) {
    $isCurrent = $currentPage === $href || in_array($currentPage, $also, true);
    $menuLinks .= '<a href="' . $href . '"' . ($isCurrent ? ' aria-current="page"' : '') . '><svg viewBox="0 0 24 24" aria-hidden="true"><path d="' . $icon . '"/></svg>'
        . ($label === 'Dashboard' ? '<span class="long">Dashboard</span><span class="short">Home</span>' : $label) . '</a>';
}
$navUserName = htmlspecialchars($_SESSION['userName'] ?? 'User');
$navUserRole = !empty($_SESSION['isDemoAccount']) ? 'Demo account' : htmlspecialchars($_SESSION['Role'] ?? '');

$navActive = '
<a class="skip" href="#content">Skip to the page</a>
<header class="app-side">
  ' . $brand($menu[0][0]) . '
  <a class="find-any" href="find.php"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M10.5 17a6.5 6.5 0 100-13 6.5 6.5 0 000 13M15.5 15.5 21 21"/></svg><span>Search</span><kbd aria-hidden="true">/</kbd></a>
  <nav aria-label="Main menu">' . $menuLinks . '</nav>
  <div class="app-who"><span>' . $navUserName . '<small>' . $navUserRole . '</small></span><a href="account.php">Account</a><a href="help.php">Help</a><a class="out" href="logOut.php">Sign out</a></div>
</header>
<div id="content" tabindex="-1"></div>
<script src="' . asset('js/finder.js') . '" defer></script>';

$footer = '
<footer class="site-footer"><div>
  ' . $brand('index.php') . '
  <a href="index.php#map">Map</a><a href="help.php">Help</a><a href="logIn.php">Log in</a><a href="logInSignUp.php">Create an account</a><a href="https://github.com/AndrewPuig77/Investorage">Source on GitHub</a>
  <p>&copy; ' . date('Y') . ' Investorage. A personal portfolio project. Free to use, no subscriptions.</p>
</div></footer>';
