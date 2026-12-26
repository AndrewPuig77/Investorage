<?php
// Small photos: of an item, a delivery that arrived, or something a customer sent back. The browser makes them
// small first (assets/js/photos.js). They are kept in the database, so a backup of it has them.

const PHOTO_BYTES = 700000;      // far more than the browser sends
const PHOTOS_EACH = 6;           // of one thing
const PHOTOS_ALL  = 5000;        // of one warehouse
const PHOTO_MARKS = 1280;        // how many numbers say what a photo looks like, one byte each (assets/js/vision.js)
const PHOTO_LIKE  = 0.7;         // how alike two photos are at least to be shown,
const PHOTO_SAME  = 0.85;        // and to be almost sure

// The picture without what cameras add, such as where it was taken; null when it isn't a proper JPEG
function cleanJpeg($bytes) {
    $size = strlen($bytes) > 100 && strlen($bytes) <= PHOTO_BYTES && str_starts_with($bytes, "\xFF\xD8") ? @getimagesizefromstring($bytes) : false;
    if (!$size || $size[2] !== IMAGETYPE_JPEG || $size[0] < 20 || $size[1] < 20 || $size[0] > 3000 || $size[1] > 3000) {
        return null;
    }
    $clean = "\xFF\xD8";
    for ($at = 2, $end = strlen($bytes); $at + 4 <= $end;) {
        if ($bytes[$at] !== "\xFF") return null;
        $kind = ord($bytes[$at + 1]);
        if ($kind === 0xFF) { $at++; continue; }
        if ($kind === 0xDA) {   // the picture itself, up to its end
            $last = strrpos($bytes, "\xFF\xD9");
            return $last === false || $last < $at ? null : $clean . substr($bytes, $at, $last + 2 - $at);
        }
        $length = unpack('n', substr($bytes, $at + 2, 2))[1];
        if ($length < 2) return null;
        if (!($kind >= 0xE1 && $kind <= 0xEF) && $kind !== 0xFE) $clean .= substr($bytes, $at, $length + 2);
        $at += $length + 2;
    }
    return null;
}

// Does the thing a photo is of belong to this warehouse?
function photoBelongs($conn, $GroupID, $kind, $ref) {
    $sql = ['item' => "SELECT 1 FROM Inventory WHERE SKU = ? AND GroupID = ?", 'delivery' => "SELECT 1 FROM Orders o INNER JOIN RoleAccess r ON r.UserID = o.UserID WHERE o.OrderID = ? AND r.GroupID = ?"][$kind] ?? null;
    if (!$sql) {
        return $kind === 'return' && (bool) preg_match('/^[a-f0-9]{16,64}$/', $ref);   // made up by takeBack.php; the return comes after
    }
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("si", $ref, $GroupID);
    $stmt->execute();
    return $stmt->get_result()->num_rows > 0;
}

// [Ref => [PhotoID, ...]], the oldest first
function photosOf($conn, $GroupID, $kind, array $refs) {
    $refs = array_values(array_unique(array_map('strval', array_filter($refs, fn($ref) => (string) $ref !== ''))));
    if (!$refs) {
        return [];
    }
    $stmt = $conn->prepare("SELECT PhotoID, Ref FROM Photos WHERE GroupID = ? AND Kind = ? AND Ref IN (" . implode(',', array_fill(0, count($refs), '?')) . ") ORDER BY PhotoID");
    $stmt->bind_param('is' . str_repeat('s', count($refs)), $GroupID, $kind, ...$refs);
    $stmt->execute();
    $photos = [];
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) $photos[$row['Ref']][] = (int) $row['PhotoID'];
    $stmt->close();
    return $photos;
}

// The photos of one thing with a button to add one. $of says what they are of, for people who can't see them.
function photoStrip($kind, $ref, array $photos, $of, $canChange = true) {
    $h = fn($text) => htmlspecialchars((string) $text);
    $html = '<div class="photos" data-kind="' . $kind . '" data-ref="' . $h($ref) . '" data-of="' . $h($of) . '" data-most="' . PHOTOS_EACH . '">';
    foreach ($photos as $n => $id) {
        $html .= '<span class="photo"><a href="photo.php?id=' . $id . '" target="_blank"><img src="photo.php?id=' . $id . '" alt="Photo ' . ($n + 1) . ' of ' . $h($of) . '" width="96" height="96" loading="lazy"></a>'
            . ($canChange ? '<form action="actions/savePhoto.php" method="post">' . csrfField() . '<input type="hidden" name="photo" value="' . $id . '"><button aria-label="Remove photo ' . ($n + 1) . ' of ' . $h($of) . '">&times;</button></form>' : '') . '</span>';
    }
    if ($canChange) {
        $html .= '<label class="add-photo"' . (count($photos) >= PHOTOS_EACH ? ' hidden' : '') . '><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 8h3l2-3h6l2 3h3v11H4zM12 16.5a3.5 3.5 0 100-7 3.5 3.5 0 000 7"/></svg><span>Add a photo</span><input type="file" accept="image/*" class="visually-hidden"></label><p class="photo-said" role="status"></p>';
    }
    return $html . '</div>';
}
