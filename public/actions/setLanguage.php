<?php
// setLanguage.php - English or Spanish, on this device and for the account when signed in
require_once __DIR__ . '/../includes/bootstrap.php';
include '../includes/connection.php';

$language = $_POST['language'] ?? '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($language, ['en', 'es'], true)) {
    setcookie('lang', $language, ['expires' => time() + 31536000, 'path' => '/', 'samesite' => 'Lax', 'httponly' => true]);
    if (isset($_SESSION['userID'])) {
        $stmt = $conn->prepare("UPDATE RoleAccess SET Language = ? WHERE UserID = ?");
        $stmt->bind_param("si", $language, $_SESSION['userID']);
        $stmt->execute();
        $_SESSION['Language'] = $language;
    }
}
// Back to the page it was chosen on, without a message that was already read
$to = is_string($_POST['to'] ?? null) && preg_match('/^[A-Za-z]+\.php(\?[\w=&%.+~-]*)?$/D', $_POST['to']) ? $_POST['to'] : 'index.php';
$to = rtrim(preg_replace('/(?<=[?&])(message|error)=[^&]*&?/', '', $to), '?&');
header("Location: ../$to");
