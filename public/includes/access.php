<?php
// Who may do what. Loaded by connection.php on every page and action: it looks up the person's role as it is
// now, so a change by an admin counts straight away, and stops them where their role doesn't reach.

const ROLES = [
    'Admin'   => 'Everything, including who is on the team.',
    'Manager' => 'Everything except the team: sends stock, draws the map, finishes counts and sees reports.',
    'Staff'   => 'Adds and changes items, places orders, and does everything the floor team does. Opens only their own orders.',
    'Floor'   => 'Works on the floor: takes deliveries in, puts stock away, collects orders and counts.',
    'Viewer'  => 'Looks at stock, orders and reports, but changes nothing.',
];
const ABILITIES = [
    'team'      => ['Admin'],
    'map'       => ['Admin', 'Manager'],
    'send'      => ['Admin', 'Manager'],                       // send stock, cancel pick lists, delete what was sent
    'approve'   => ['Admin', 'Manager'],                       // finish counts, remove or join suppliers and customers
    'reports'   => ['Admin', 'Manager', 'Viewer'],
    'anyOrder'  => ['Admin', 'Manager', 'Viewer'],             // open orders someone else placed
    'orders'    => ['Admin', 'Manager', 'Staff'],              // place, change and delete orders
    'items'     => ['Admin', 'Manager', 'Staff'],
    'contacts'  => ['Admin', 'Manager', 'Staff'],
    'stock'     => ['Admin', 'Manager', 'Staff', 'Floor'],     // receive, adjust, move, collect and count
];
// What a page or action needs, and where to send someone who may not. An empty page means it answers in JSON.
const NEEDS = [
    'saveSearch.php' => [null, 'searchInventory.php'], 'find.php' => [null, 'activeHome.php'],
    'saveRegular.php' => [null, 'regular.php'], 'sameOrder.php' => ['send', ''], 'week.php' => ['reports', 'activeHome.php'],
    'photo.php' => [null, ''], 'setLanguage.php' => [null, 'account.php'], 'savePhoto.php' => ['stock', ''], 'findByPhoto.php' => [null, ''], 'takeBack.php' => ['stock', 'returns.php'], 'saveReturn.php' => ['stock', 'returns.php'], 'changeItems.php' => ['items', 'searchInventory.php'],
    'work.php' => ['stock', 'activeHome.php'], 'putAway.php' => ['stock', 'activeHome.php'], 'assignJob.php' => ['stock', 'activeHome.php'], 'saveCounts.php' => ['team', 'stockCounts.php'],
    'activity.php' => ['team', 'account.php'],
    'backup.php' => ['team', 'account.php'], 'saveBackup.php' => ['team', 'account.php'],
    'team.php' => ['team', 'account.php'], 'saveTeam.php' => ['team', 'account.php'],
    'connections.php' => ['send', 'exportWarehouseView.php'], 'shopify.php' => ['send', 'exportWarehouseView.php'],
    'editMap.php' => ['map', 'warehouseMap.php'], 'saveMap.php' => ['map', ''], 'renameSpot.php' => ['map', 'warehouseMap.php'],
    'warehouseExport.php' => ['send', 'exportWarehouseView.php'], 'processExportOrder.php' => ['send', 'exportWarehouseView.php'], 'deleteExportOrder.php' => ['send', 'exportWarehouseView.php'],
    'inventoryReport.php' => ['reports', 'activeHome.php'], 'generateInventoryReportPDF.php' => ['reports', 'activeHome.php'],
    'newOrder.php' => ['orders', 'orderManagement.php'], 'editOrder.php' => ['orders', 'orderManagement.php'],
    'createOrder.php' => ['orders', ''], 'readOrderFile.php' => ['orders', ''], 'createRestockOrder.php' => ['orders', 'searchInventory.php'],
    'updateOrder.php' => ['orders', 'orderManagement.php'], 'removeOrder.php' => ['orders', 'orderManagement.php'], 'removeOrderItem.php' => ['orders', 'orderManagement.php'],
    'addItem.php' => ['items', 'searchInventory.php'], 'updateItem.php' => ['items', 'searchInventory.php'], 'removeItems.php' => ['items', 'searchInventory.php'],
    'importStock.php' => ['items', 'searchInventory.php'], 'stockImport.php' => ['items', 'searchInventory.php'],
    'saveContact.php' => ['contacts', 'contacts.php'],
    'receiveOrder.php' => ['stock', 'orderManagement.php'], 'confirmOrder.php' => ['stock', 'orderManagement.php'],
    'adjustStock.php' => ['stock', 'searchInventory.php'], 'undoChange.php' => ['stock', 'searchInventory.php'], 'moveStock.php' => ['stock', 'warehouseMap.php'],
    'pack.php' => ['stock', 'exportWarehouseView.php'], 'packItem.php' => ['stock', 'exportWarehouseView.php'],
    'pickList.php' => ['stock', 'exportWarehouseView.php'], 'pickItem.php' => ['stock', 'exportWarehouseView.php'], 'finishPick.php' => ['stock', 'exportWarehouseView.php'],
    'stockCounts.php' => ['stock', 'searchInventory.php'], 'stockCount.php' => ['stock', 'searchInventory.php'], 'startCount.php' => ['stock', 'searchInventory.php'],
    'saveBatches.php' => ['stock', 'batches.php'],
    'countLine.php' => ['stock', ''], 'finishCount.php' => ['stock', 'searchInventory.php'],
];

// Someone who joined and hasn't been let in by an admin yet opens only these
const WHILE_WAITING = ['waiting.php', 'setLanguage.php', 'logOut.php', 'index.php', 'help.php', 'forgot.php'];

function can($what) {
    return in_array(ucfirst(strtolower($_SESSION['Role'] ?? '')), ABILITIES[$what], true);
}

// Changes when the password does, so other browsers are signed out
function passwordMark($hash) {
    return substr(hash('sha256', $hash), 0, 16);
}

// How a recovery code is kept. The code is random and long, so a quick hash is enough. Forgives
// spaces, dashes, small letters, and 0, 1 for O, I. Empty when it can't be one.
function recoveryHash($code) {
    $code = strtr(preg_replace('/[^A-Z0-9]/', '', strtoupper($code)), '01', 'OI');
    return strlen($code) === 20 ? hash('sha256', $code) : '';
}

function checkAccess($conn) {
    global $appRoot;
    if (!isset($_SESSION['userID'])) {
        return;
    }
    $file = basename($_SERVER['SCRIPT_NAME'] ?? '');
    [$needs, $page] = NEEDS[$file] ?? [null, 'activeHome.php'];
    $stmt = $conn->prepare("SELECT r.Role, r.userName, r.GroupID, r.password, r.Language, g.DemoSeenAt < NOW() - INTERVAL 10 MINUTE AS away FROM RoleAccess r INNER JOIN WarehouseGroups g ON g.GroupID = r.GroupID WHERE r.UserID = ?");
    $stmt->bind_param("i", $_SESSION['userID']);
    $stmt->execute();
    $person = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $mark = $person ? passwordMark($person['password']) : '';
    $why  = match (true) {
        !$person && !empty($_SESSION['isDemoAccount']) => 'That demo was deleted, because nobody used it for a day. Start a fresh one any time.',
        !$person                                      => 'That account no longer exists.',
        $person['Role'] === 'Removed'                 => 'You are no longer on this team. Ask an admin if that is a mistake.',
        ($_SESSION['mark'] ?? $mark) !== $mark        => 'Your password was changed. Log in with the new one.',
        default                                       => '',
    };
    if ($why !== '') {
        $_SESSION = ['csrf_token' => $_SESSION['csrf_token'], 'signedOut' => $why];
        // The ones that answer in JSON say so themselves
        if ($page !== '' && !in_array($file, ['index.php', 'logIn.php', 'logInSignUp.php', 'forgot.php', 'logOut.php', 'createDemoAccount.php', 'findItems.php', 'findSpot.php'], true)) {
            header("Location: {$appRoot}logIn.php");
            exit();
        }
        return;
    }
    if ($person['away']) {   // a demo that is still being used is not thrown away
        $stmt = $conn->prepare("UPDATE WarehouseGroups SET DemoSeenAt = NOW() WHERE GroupID = ?");
        $stmt->bind_param("i", $person['GroupID']);
        $stmt->execute();
        $stmt->close();
    }
    $_SESSION['mark']     = $mark;
    $_SESSION['Role']     = $person['Role'];
    $_SESSION['userName'] = $person['userName'];
    $_SESSION['Language'] = $person['Language'];

    if ($person['Role'] === 'Waiting' && !in_array($file, WHILE_WAITING, true)) {
        if ($page === '' || in_array($file, ['findItems.php', 'findSpot.php'], true)) {
            header('Content-Type: application/json; charset=utf-8');
            exit(json_encode(['success' => false, 'error' => 'An admin has to let you in first.']));
        }
        header("Location: {$appRoot}waiting.php");
        exit();
    }
    if ($needs !== null && !can($needs)) {
        $who  = ABILITIES[$needs];
        $text = 'Only ' . (count($who) === 1 ? 'admins' : 'admins and ' . strtolower($who[1]) . 's') . ' can do that. Your role is ' . $person['Role'] . ', and an admin can change it.';
        if (count($who) > 2) {
            $text = 'Your role, ' . $person['Role'] . ', doesn\'t include that. An admin can change it.';
        }
        if ($page === '') {
            http_response_code(200);
            header('Content-Type: application/json; charset=utf-8');
            exit(json_encode(['success' => false, 'error' => $text]));
        }
        header("Location: $appRoot$page?error=" . urlencode($text));
        exit();
    }
}
