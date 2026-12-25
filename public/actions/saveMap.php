<?php
// saveMap.php - saves the map editor's layout. Answers in JSON so a mistake doesn't lose the drawing.
require_once __DIR__ . '/../includes/bootstrap.php';
include '../includes/connection.php';
include '../includes/spots.php';

function answer($error = null) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($error === null ? ['ok' => true] : ['error' => $error]);
    exit();
}
class MapProblem extends Exception {}

if (!isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    answer('Your session ended. Log in again in another tab, then save.');
}
if (strtolower($_SESSION['Role'] ?? '') !== 'admin') {
    answer('Only admins can change the map.');
}
$GroupID = $_SESSION["GroupID"];
$areas   = json_decode(is_string($_POST['areas'] ?? null) ? $_POST['areas'] : '', true);
$deleted = json_decode(is_string($_POST['deleted'] ?? null) ? $_POST['deleted'] : '[]', true);
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !is_array($areas) || !is_array($deleted)) {
    answer('The map could not be read. Nothing was saved.');
}

// Check the whole drawing before touching the database
$clean = [];
$spotTotal = 0;
if (count($areas) > 100) {
    answer('A map can have up to 100 areas.');
}
foreach (array_values($areas) as $area) {
    if (!is_array($area)) answer('The map could not be read. Nothing was saved.');
    $name = is_string($area['name'] ?? null) ? trim($area['name']) : '';
    $code = is_string($area['code'] ?? null) ? strtoupper(trim($area['code'])) : '';
    $kind = $area['kind'] ?? '';
    if ($name === '' || mb_strlen($name) > 60) answer('Give every area a name of up to 60 characters.');
    if (!preg_match('/^[A-Z0-9]{1,10}$/', $code)) answer("$name needs a short code of 1 to 10 letters or numbers.");
    if (!in_array($kind, ['rack', 'open'], true)) answer("Choose whether $name is a rack or an open area.");
    $numbers = [];
    foreach (['x', 'y', 'w', 'h', 'bays', 'shelves'] as $key) {
        if (!is_int($area[$key] ?? null)) answer("$name has a size that isn't a whole number.");
        $numbers[$key] = $area[$key];
    }
    if ($kind === 'open') $numbers['bays'] = $numbers['shelves'] = 1;
    if ($numbers['x'] < 0 || $numbers['y'] < 0 || $numbers['w'] < 1 || $numbers['h'] < 1
        || $numbers['x'] + $numbers['w'] > MAP_COLUMNS || $numbers['y'] + $numbers['h'] > MAP_ROWS) {
        answer("$name is outside the map.");
    }
    if ($numbers['bays'] < 1 || $numbers['bays'] > MAX_BAYS || $numbers['shelves'] < 1 || $numbers['shelves'] > MAX_SHELVES) {
        answer("$name can have 1 to " . MAX_BAYS . ' bays and 1 to ' . MAX_SHELVES . ' shelves.');
    }
    foreach ($clean as $other) {
        if ($other['code'] === $code) answer("$name and {$other['name']} both use the short code $code.");
        if ($numbers['x'] < $other['x'] + $other['w'] && $other['x'] < $numbers['x'] + $numbers['w']
            && $numbers['y'] < $other['y'] + $other['h'] && $other['y'] < $numbers['y'] + $numbers['h']) {
            answer("$name and {$other['name']} overlap.");
        }
    }
    $spotTotal += $numbers['bays'] * $numbers['shelves'];
    $clean[] = ['id' => is_int($area['id'] ?? null) ? $area['id'] : null, 'name' => $name, 'code' => $code, 'kind' => $kind] + $numbers;
}
if ($spotTotal > 3000) {
    answer('That is more than 3,000 spots. Use fewer bays or shelves.');
}

try {
    $conn->begin_transaction();
    $read = $conn->prepare("SELECT * FROM Areas WHERE GroupID = ? FOR UPDATE");
    $read->bind_param("i", $GroupID);
    $read->execute();
    $current = array_column($read->get_result()->fetch_all(MYSQLI_ASSOC), null, 'AreaID');

    $read = $conn->prepare("SELECT * FROM Spots WHERE GroupID = ? FOR UPDATE");
    $read->bind_param("i", $GroupID);
    $read->execute();
    $spotsByArea = [];
    foreach ($read->get_result()->fetch_all(MYSQLI_ASSOC) as $spot) {
        $spotsByArea[$spot['AreaID']][] = $spot;
    }
    $read = $conn->prepare("SELECT ss.SpotID FROM SpotStock ss INNER JOIN Spots s ON ss.SpotID = s.SpotID WHERE s.GroupID = ? FOR UPDATE");
    $read->bind_param("i", $GroupID);
    $read->execute();
    $inUse = array_flip(array_column($read->get_result()->fetch_all(MYSQLI_ASSOC), 'SpotID'));

    $dropSpot = $conn->prepare("DELETE FROM Spots WHERE SpotID = ?");
    $remove = function (array $spot) use ($dropSpot, $inUse) {
        if (isset($inUse[$spot['SpotID']])) {
            throw new MapProblem("{$spot['Code']} still has stock in it. Move that stock first, then change the map.");
        }
        $dropSpot->bind_param("i", $spot['SpotID']);
        $dropSpot->execute();
    };

    $dropArea = $conn->prepare("DELETE FROM Areas WHERE AreaID = ?");
    foreach ($deleted as $areaID) {
        if (!is_int($areaID) || !isset($current[$areaID])) continue; // already gone
        foreach ($spotsByArea[$areaID] ?? [] as $spot) $remove($spot);
        $dropArea->bind_param("i", $areaID);
        $dropArea->execute();
        unset($current[$areaID]);
    }

    // Free every name that is changing first, so two areas can swap codes
    $setAreaCode = $conn->prepare("UPDATE Areas SET ShortCode = ? WHERE AreaID = ?");
    $setSpotCode = $conn->prepare("UPDATE Spots SET Code = ? WHERE SpotID = ?");
    $renames = [];
    foreach ($clean as $area) {
        if ($area['id'] === null) continue;
        if (!isset($current[$area['id']])) {
            throw new MapProblem('Someone else changed the map. Reload the page to see their version.');
        }
        $old = $current[$area['id']];
        if ($old['ShortCode'] !== $area['code']) {
            $holding = '~' . $area['id'];
            $setAreaCode->bind_param("si", $holding, $area['id']);
            $setAreaCode->execute();
        }
        foreach ($spotsByArea[$area['id']] ?? [] as $spot) {
            if ($spot['Bay'] > $area['bays'] || $spot['Shelf'] > $area['shelves']) {
                $remove($spot);
                continue;
            }
            // Names someone chose are kept; the automatic ones follow the short code
            $code = defaultSpotCode($area['code'], $area['kind'], $spot['Bay'], $spot['Shelf']);
            if ($spot['Code'] === defaultSpotCode($old['ShortCode'], $old['Kind'], $spot['Bay'], $spot['Shelf']) && $spot['Code'] !== $code) {
                $holding = '~' . $spot['SpotID'];
                $setSpotCode->bind_param("si", $holding, $spot['SpotID']);
                $setSpotCode->execute();
                $renames[$spot['SpotID']] = $code;
            }
        }
    }
    foreach ($renames as $spotID => $code) {
        $setSpotCode->bind_param("si", $code, $spotID);
        $setSpotCode->execute();
    }

    $update = $conn->prepare("UPDATE Areas SET Name = ?, ShortCode = ?, Kind = ?, GridX = ?, GridY = ?, GridW = ?, GridH = ?, Bays = ?, Shelves = ? WHERE AreaID = ?");
    foreach ($clean as $area) {
        if ($area['id'] === null) {
            addArea($conn, $GroupID, [$area['name'], $area['code'], $area['kind'], $area['x'], $area['y'], $area['w'], $area['h'], $area['bays'], $area['shelves']]);
            continue;
        }
        $update->bind_param("sssiiiiiii", $area['name'], $area['code'], $area['kind'], $area['x'], $area['y'], $area['w'], $area['h'], $area['bays'], $area['shelves'], $area['id']);
        $update->execute();
        $have = [];
        foreach ($spotsByArea[$area['id']] ?? [] as $spot) $have[$spot['Bay'] . '/' . $spot['Shelf']] = true;
        for ($bay = 1; $bay <= $area['bays']; $bay++) {
            for ($shelf = 1; $shelf <= $area['shelves']; $shelf++) {
                if (!isset($have["$bay/$shelf"])) {
                    addSpot($conn, $GroupID, $area['id'], defaultSpotCode($area['code'], $area['kind'], $bay, $shelf), $bay, $shelf);
                }
            }
        }
    }
    $conn->commit();
} catch (MapProblem $e) {
    $conn->rollback();
    answer($e->getMessage());
} catch (mysqli_sql_exception $e) {
    $conn->rollback();
    if ($e->getCode() === 1062) {
        answer('Two spots would end up with the same name. Change a short code, or rename the spot that clashes.');
    }
    error_log("saveMap.php: " . $e->getMessage());
    answer('Something went wrong. Nothing was saved.');
}
answer();
