<?php
// saveMap.php - saves the map editor's drawing. Answers in JSON so a mistake doesn't lose the drawing.
// Every building is sent, but only the ones that changed bring their areas along.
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
$GroupID = (int) $_SESSION["GroupID"];
$sent = json_decode(is_string($_POST['map'] ?? null) ? $_POST['map'] : '', true);
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !is_array($sent) || !is_array($sent['buildings'] ?? null) || !in_array($sent['unit'] ?? '', ['ft', 'm'], true)) {
    answer('The map could not be read. Nothing was saved.');
}
$idList = fn($list) => array_values(array_filter(is_array($list) ? $list : [], 'is_int'));
$goneBuildings = $idList($sent['deletedBuildings'] ?? []);
$goneAreas     = $idList($sent['deletedAreas'] ?? []);

// Check the whole drawing before touching the database
const TOUCH = 2;   // feet don't fit in whole centimetres, so 2 cm of overlap is only rounding
function overlap($a, $b) {
    return $a['x'] + TOUCH < $b['x'] + $b['w'] && $b['x'] + TOUCH < $a['x'] + $a['w']
        && $a['y'] + TOUCH < $b['y'] + $b['d'] && $b['y'] + TOUCH < $a['y'] + $a['d'];
}
function readName($thing, $what) {
    $name = is_string($thing['name'] ?? null) ? trim($thing['name']) : '';
    if ($name === '' || mb_strlen($name) > 60) answer("Give every $what a name of up to 60 characters.");
    return $name;
}
function readCode($thing, $name) {
    $code = is_string($thing['code'] ?? null) ? strtoupper(trim($thing['code'])) : '';
    if (!preg_match('/^[A-Z0-9]{1,10}$/', $code)) answer("$name needs a short code of 1 to 10 letters or numbers.");
    return $code;
}
function readNumbers($thing, $name, array $keys) {
    $numbers = [];
    foreach ($keys as $key) {
        if (!is_int($thing[$key] ?? null)) answer("$name has a size that isn't a whole number.");
        $numbers[$key] = $thing[$key];
    }
    if ($numbers['x'] < 0 || $numbers['y'] < 0 || $numbers['x'] > MAX_LENGTH || $numbers['y'] > MAX_LENGTH) answer("$name is off the map.");
    if ($numbers['w'] < 10 || $numbers['d'] < 10 || $numbers['w'] > MAX_LENGTH || $numbers['d'] > MAX_LENGTH) answer("$name has a size that is too small or too big.");
    return $numbers;
}

$buildings = [];
$areaCount = 0;
$spotCount = 0;
if (count($sent['buildings']) > MAX_BUILDINGS) {
    answer('A site can have up to ' . MAX_BUILDINGS . ' buildings.');
}
foreach (array_values($sent['buildings']) as $thing) {
    if (!is_array($thing)) answer('The map could not be read. Nothing was saved.');
    $building = ['id' => is_int($thing['id'] ?? null) ? $thing['id'] : null, 'name' => readName($thing, 'building')];
    $building['code'] = readCode($thing, $building['name']);
    $building += readNumbers($thing, $building['name'], ['x', 'y', 'w', 'd']);
    foreach ($buildings as $other) {
        if ($other['code'] === $building['code']) answer("{$building['name']} and {$other['name']} both use the short code {$building['code']}.");
        if (overlap($building, $other)) answer("{$building['name']} and {$other['name']} overlap.");
    }
    $building['areas'] = null;
    if (is_array($thing['areas'] ?? null)) {
        $building['areas'] = [];
        $codes = [];
        $solid = [];
        $areaCount += count($thing['areas']);
        if ($areaCount > MAX_AREAS) answer('That is more than ' . number_format(MAX_AREAS) . ' racks and areas.');
        foreach ($thing['areas'] as $given) {
            if (!is_array($given)) answer('The map could not be read. Nothing was saved.');
            $area = ['id' => is_int($given['id'] ?? null) ? $given['id'] : null, 'name' => readName($given, 'rack and area'), 'kind' => $given['kind'] ?? ''];
            $name = $area['name'];
            if (!in_array($area['kind'], ['rack', 'open', 'zone'], true)) answer("Choose whether $name is a rack, an open area or a zone.");
            $area += readNumbers($given, $name, ['x', 'y', 'w', 'd', 'bays', 'shelves']);
            $area['facing'] = in_array($given['facing'] ?? '', ['N', 'E', 'S', 'W'], true) ? $given['facing'] : 'S';
            $area['shelfHeight'] = null;
            $area['code'] = null;
            if ($area['x'] + $area['w'] > $building['w'] + TOUCH || $area['y'] + $area['d'] > $building['d'] + TOUCH) {
                answer("$name is outside {$building['name']}.");
            }
            if ($area['kind'] === 'rack') {
                if ($area['bays'] < 1 || $area['bays'] > MAX_BAYS || $area['shelves'] < 1 || $area['shelves'] > MAX_SHELVES) {
                    answer("$name can have 1 to " . MAX_BAYS . ' bays and 1 to ' . MAX_SHELVES . ' shelves.');
                }
                $height = $given['shelfHeight'] ?? null;
                if ($height !== null && (!is_int($height) || $height < 10 || $height > 1000)) answer("$name has a shelf height that is too small or too big.");
                $area['shelfHeight'] = $height;
            } else {
                $area['bays'] = $area['shelves'] = $area['kind'] === 'open' ? 1 : 0;
            }
            if ($area['kind'] !== 'zone') {   // zones lie under the racks and have no spots
                $area['code'] = readCode($given, $name);
                if (isset($codes[$area['code']])) answer("$name and {$codes[$area['code']]} both use the short code {$area['code']}.");
                $codes[$area['code']] = $name;
                $solid[] = $area;
            }
            $spotCount += $area['bays'] * $area['shelves'];
            if ($spotCount > MAX_SPOTS) answer('That is more than ' . number_format(MAX_SPOTS) . ' spots. Use fewer bays or shelves.');
            $building['areas'][] = $area;
        }
        // Left to right, so each one is only compared with those it could reach
        usort($solid, fn($a, $b) => $a['x'] <=> $b['x']);
        foreach ($solid as $n => $area) {
            for ($m = $n + 1; $m < count($solid) && $solid[$m]['x'] < $area['x'] + $area['w']; $m++) {
                if (overlap($area, $solid[$m])) answer("{$area['name']} and {$solid[$m]['name']} overlap.");
            }
        }
    }
    $buildings[] = $building;
}

$run = function ($sql, $types, ...$params) use ($conn) {
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();
    $rows = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
    $stmt->close();
    return $rows;
};
$changed = new MapProblem('Someone else changed the map. Reload the page to see their version.');

// Removes the spots beyond these bays and shelves, unless something is in them
$prefixes = buildingPrefixes($conn, $GroupID);
$dropSpots = function ($areaID, $bays, $shelves) use ($run, $prefixes) {
    $run("SELECT SpotID FROM Spots WHERE AreaID = ? AND (Bay > ? OR Shelf > ?) FOR UPDATE", "iii", $areaID, $bays, $shelves);
    $full = $run("SELECT s.Code, s.BuildingID FROM Spots s INNER JOIN SpotStock ss ON ss.SpotID = s.SpotID WHERE s.AreaID = ? AND (s.Bay > ? OR s.Shelf > ?) ORDER BY s.Bay, s.Shelf LIMIT 1 FOR UPDATE", "iii", $areaID, $bays, $shelves);
    if ($full) {
        throw new MapProblem(($prefixes[$full[0]['BuildingID']] ?? '') . "{$full[0]['Code']} still has stock in it. Move that stock first, then change the map.");
    }
    $run("DELETE FROM Spots WHERE AreaID = ? AND (Bay > ? OR Shelf > ?)", "iii", $areaID, $bays, $shelves);
};

@set_time_limit(120);
try {
    // Without this, InnoDB also locks the gaps between rows, and two warehouses saving at once block each other
    $conn->query("SET TRANSACTION ISOLATION LEVEL READ COMMITTED");
    $conn->begin_transaction();
    $run("SELECT GroupID FROM WarehouseGroups WHERE GroupID = ? FOR UPDATE", "i", $GroupID);   // one save at a time here
    $hadBuildings = array_column($run("SELECT * FROM Buildings WHERE GroupID = ? FOR UPDATE", "i", $GroupID), null, 'BuildingID');
    $hadAreas     = array_column($run("SELECT * FROM Areas WHERE GroupID = ? FOR UPDATE", "i", $GroupID), null, 'AreaID');

    foreach ($goneAreas as $areaID) {
        if (!isset($hadAreas[$areaID])) continue;   // already gone
        $dropSpots($areaID, 0, 0);
        $run("DELETE FROM Areas WHERE AreaID = ?", "i", $areaID);
        unset($hadAreas[$areaID]);
    }
    foreach ($goneBuildings as $buildingID) {
        if (!isset($hadBuildings[$buildingID])) continue;
        foreach ($hadAreas as $areaID => $area) {
            if ((int) $area['BuildingID'] !== $buildingID) continue;
            $dropSpots($areaID, 0, 0);
            unset($hadAreas[$areaID]);
        }
        $run("DELETE FROM Areas WHERE BuildingID = ?", "i", $buildingID);
        $run("DELETE FROM Buildings WHERE BuildingID = ?", "i", $buildingID);
        unset($hadBuildings[$buildingID]);
    }

    // What was saved since this drawing was opened must not be written over
    $kept = array_filter(array_column($buildings, 'id'));
    if (count($kept) !== count($hadBuildings) || array_diff($kept, array_keys($hadBuildings))) throw $changed;
    foreach ($buildings as $building) {
        if ($building['areas'] === null) continue;
        $here = array_keys(array_filter($hadAreas, fn($area) => (int) $area['BuildingID'] === $building['id']));
        $kept = array_filter(array_column($building['areas'], 'id'));
        if (count($kept) !== count($here) || array_diff($kept, $here)) throw $changed;
    }

    // Free every name that is changing first, so two racks or buildings can swap codes.
    // Spot names someone chose are kept; the automatic ones follow the short code.
    foreach ($buildings as $building) {
        if ($building['id'] !== null && $hadBuildings[$building['id']]['ShortCode'] !== $building['code']) {
            $run("UPDATE Buildings SET ShortCode = ? WHERE BuildingID = ?", "si", '~' . $building['id'], $building['id']);
        }
        foreach ($building['areas'] ?? [] as $area) {
            if ($area['id'] === null) continue;
            $old = $hadAreas[$area['id']];
            if ($area['bays'] < $old['Bays'] || $area['shelves'] < $old['Shelves']) {
                $dropSpots($area['id'], $area['bays'], $area['shelves']);
            }
            if ($old['ShortCode'] === $area['code'] && $old['Kind'] === $area['kind']) continue;
            $run("UPDATE Areas SET ShortCode = NULL WHERE AreaID = ?", "i", $area['id']);
            $run("UPDATE Spots SET Code = CONCAT('~', SpotID) WHERE AreaID = ? AND Code = " . ($old['Kind'] === 'rack' ? "CONCAT(?, '-', Bay, '-', Shelf)" : '?'), "is", $area['id'], (string) $old['ShortCode']);
        }
    }

    foreach ($buildings as $building) {
        if ($building['id'] === null) {
            $building['id'] = addBuilding($conn, $GroupID, $building['name'], $building['code'], $building['w'], $building['d'], $building['x'], $building['y']);
        } else {
            $run("UPDATE Buildings SET Name = ?, ShortCode = ?, Width = ?, Depth = ?, SiteX = ?, SiteY = ? WHERE BuildingID = ?", "ssiiiii",
                $building['name'], $building['code'], $building['w'], $building['d'], $building['x'], $building['y'], $building['id']);
        }
        foreach ($building['areas'] ?? [] as $area) {
            if ($area['id'] === null) {
                addArea($conn, $GroupID, $building['id'], $area);
                continue;
            }
            $old = $hadAreas[$area['id']];
            $run("UPDATE Areas SET Name = ?, ShortCode = ?, Kind = ?, PosX = ?, PosY = ?, Width = ?, Depth = ?, Bays = ?, Shelves = ?, Facing = ?, ShelfHeight = ? WHERE AreaID = ?", "sssiiiiiisii",
                $area['name'], $area['code'], $area['kind'], $area['x'], $area['y'], $area['w'], $area['d'], $area['bays'], $area['shelves'], $area['facing'], $area['shelfHeight'], $area['id']);
            if ($old['ShortCode'] !== $area['code'] || $old['Kind'] !== $area['kind']) {
                $run("UPDATE Spots SET Code = " . ($area['kind'] === 'rack' ? "CONCAT(?, '-', Bay, '-', Shelf)" : '?') . " WHERE AreaID = ? AND Code = CONCAT('~', SpotID)", "si", (string) $area['code'], $area['id']);
            }
            addSpots($conn, $GroupID, $building['id'], $area['id'], $area, (int) $old['Bays'], (int) $old['Shelves']);
        }
    }

    $total = $run("SELECT COUNT(*) AS areas, COALESCE(SUM(Bays * Shelves), 0) AS spots FROM Areas WHERE GroupID = ?", "i", $GroupID)[0];
    if ($total['spots'] > MAX_SPOTS || $total['areas'] > MAX_AREAS) {
        throw new MapProblem('That is more than ' . number_format(MAX_SPOTS) . ' spots or ' . number_format(MAX_AREAS) . ' racks in all. Use fewer bays or shelves.');
    }
    $run("UPDATE WarehouseGroups SET MapUnit = ? WHERE GroupID = ?", "si", $sent['unit'], $GroupID);
    $conn->commit();
} catch (MapProblem $e) {
    $conn->rollback();
    answer($e->getMessage());
} catch (mysqli_sql_exception $e) {
    $conn->rollback();
    if ($e->getCode() === 1062) {
        answer('Two spots would end up with the same name. Change a short code, or rename the spot that clashes.');
    }
    if (in_array($e->getCode(), [1205, 1213], true)) {
        answer('Someone else was working in the warehouse at that moment. Nothing was saved yet, so press Save again.');
    }
    error_log("saveMap.php: " . $e->getMessage());
    answer('Something went wrong. Nothing was saved.');
}
answer();
