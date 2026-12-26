<?php
// saveBackup.php - sends a backup of the warehouse to the browser, or puts one back
require_once __DIR__ . '/../includes/bootstrap.php';
include '../includes/connection.php';
include '../includes/backup.php';

if (!isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    header("Location: ../logIn.php");
    exit();
}
$GroupID = (int) $_SESSION["GroupID"];
$userID  = (int) $_SESSION["userID"];
function back($key, $text) {
    header("Location: ../backup.php?" . http_build_query([$key => $text]));
    exit();
}
$do = $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST['do'] ?? '' : '';
@set_time_limit(300);

if ($do === 'download') {
    session_write_close();   // other pages keep working meanwhile
    while (ob_get_level()) ob_end_clean();
    ini_set('zlib.output_compression', '0');
    header('Content-Type: application/gzip');
    header('Content-Disposition: attachment; filename="investorage-backup-' . localToday() . '.gz"');
    header('Cache-Control: no-store');
    writeBackup($conn, $GroupID, function ($piece) { echo $piece; });
    $stmt = $conn->prepare("UPDATE WarehouseGroups SET BackupAt = NOW() WHERE GroupID = ?");
    $stmt->bind_param("i", $GroupID);
    $stmt->execute();
    note($conn, 'data', 'Downloaded a backup');
    exit();
}
if ($do !== 'restore') {
    back('error', 'Choose what to do.');
}

$file = $_FILES['file'] ?? null;
if (in_array($file['error'] ?? null, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
    back('error', 'That file is bigger than the website accepts. Nothing was changed.');
}
if (!is_array($file) || !is_string($file['tmp_name']) || $file['error'] !== UPLOAD_ERR_OK) {
    back('error', 'Choose a backup file. Nothing was changed.');
}
if (($_POST['agree'] ?? '') !== '1') {
    back('error', 'Tick the box to say everything may be replaced. Nothing was changed.');
}
if (empty($_SESSION['isDemoAccount'])) {
    include '../includes/tries.php';
    if ($wait = waitForPassword($conn, 'mine', $userID)) {
        back('error', waitText($wait));
    }
    $stmt = $conn->prepare("SELECT password FROM RoleAccess WHERE UserID = ?");
    $stmt->bind_param("i", $userID);
    $stmt->execute();
    if (!is_string($_POST['current'] ?? null) || !password_verify($_POST['current'], $stmt->get_result()->fetch_assoc()['password'])) {
        back('error', 'That is not your password. Nothing was changed.');
    }
    $stmt->close();
    forgetTry($conn);
}

// Another warehouse doing the same at this moment can get in the way: have another go
for ($try = 1; ; $try++) {
    try {
        $conn->query("SET TRANSACTION ISOLATION LEVEL READ COMMITTED");   // locks only its own rows
        $conn->begin_transaction();
        [$made, $items, $skipped] = restoreBackup($conn, $GroupID, $userID, $file['tmp_name']);
        $day = date('M j, Y', strtotime($made));
        $log = $conn->prepare("INSERT INTO inventory_log (SKU, ChangeType, OldValue, NewValue, CreatedAt, User_Id) VALUES (NULL, 'restore', '', ?, NOW(), ?)");
        $text = "Put back the backup of $day, with $items items";
        $log->bind_param("si", $text, $userID);
        $log->execute();
        note($conn, 'data', $text);
        $conn->commit();
        break;
    } catch (BackupProblem $e) {
        $conn->rollback();
        back('error', $e->getMessage() . ' Nothing was changed.');
    } catch (Throwable $e) {
        $conn->rollback();
        if ($e instanceof mysqli_sql_exception && in_array($e->getCode(), [1213, 1205], true) && $try < 5) {
            usleep(random_int(50, 400) * 1000);
            continue;
        }
        error_log("saveBackup.php: " . $e->getMessage());
        back('error', 'Something went wrong. Nothing was changed.');
    }
}
unset($_SESSION['undo']);   // about items that have a new number now
back('message', "Your warehouse is back to how it was on $day, with " . number_format($items) . ($items === 1 ? ' item.' : ' items.'));
