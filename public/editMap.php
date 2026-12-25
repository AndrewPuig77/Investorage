<?php
// editMap.php - admins draw the site: buildings, and the racks, open areas and zones in them, at their real size
require_once __DIR__ . '/includes/bootstrap.php';
include 'includes/connection.php';
include 'includes/indexElements.php';
include 'includes/spots.php';

if (!isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    header("Location: logIn.php");
    exit();
}
if (strtolower($_SESSION['Role'] ?? '') !== 'admin') {
    header("Location: warehouseMap.php?error=" . urlencode('Only admins can change the map.'));
    exit();
}
$fetch = function ($sql) use ($conn) {
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $_SESSION["GroupID"]);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
};
$buildings = $fetch("SELECT BuildingID AS id, Name AS name, ShortCode AS code, SiteX AS x, SiteY AS y, Width AS w, Depth AS d FROM Buildings WHERE GroupID = ? ORDER BY BuildingID");
$areas = [];
foreach ($fetch("SELECT AreaID AS id, BuildingID AS b, Name AS name, ShortCode AS code, Kind AS kind, PosX AS x, PosY AS y, Width AS w, Depth AS d, Bays AS bays, Shelves AS shelves, Facing AS facing, ShelfHeight AS shelfHeight FROM Areas WHERE GroupID = ? ORDER BY AreaID") as $area) {
    $in = $area['b'];
    unset($area['b']);
    $areas[$in][] = $area;
}
foreach ($buildings as $i => $building) {
    $buildings[$i]['areas'] = $areas[$building['id']] ?? [];
}
$start = [
    'unit' => $fetch("SELECT MapUnit FROM WarehouseGroups WHERE GroupID = ?")[0]['MapUnit'] ?? 'ft',
    'buildings' => $buildings, 'open' => (int) ($_GET['building'] ?? 0), 'token' => csrfToken(),
    'most' => ['bays' => MAX_BAYS, 'shelves' => MAX_SHELVES, 'buildings' => MAX_BUILDINGS, 'length' => MAX_LENGTH], 'shelf' => SHELF_HEIGHT,
];
$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php echo $head; ?>
    <title>Change the map | Investorage</title>
    <link rel="stylesheet" href="<?php echo asset('css/editmap.css'); ?>">
</head>
<body class="new">
    <?php echo $navActive; ?>
    <main class="draw">
        <header class="draw-top">
            <div><a class="back-link" href="warehouseMap.php">Warehouse map</a><h1>Draw your warehouse</h1></div>
            <label class="where">Showing <select class="form-select" id="where"></select></label>
            <button type="button" class="btn btn-secondary" id="undo" disabled>Undo</button>
            <button type="button" class="btn btn-primary" id="save">Save map</button>
        </header>
        <p class="alert alert-danger" id="error" role="alert" hidden></p>
        <div class="tools" id="tools" role="group" aria-label="Drawing tools">
            <button type="button" data-tool="pick" aria-pressed="true">Select and move</button>
            <button type="button" data-tool="rack" data-in>Add a rack</button>
            <button type="button" data-tool="open" data-in>Add an open area</button>
            <button type="button" data-tool="zone" data-in>Add a zone</button>
            <button type="button" data-tool="building" data-site>Add a building</button>
            <span class="gap"></span>
            <button type="button" data-zoom="1.4" aria-label="Zoom in">+</button>
            <button type="button" data-zoom="0.7" aria-label="Zoom out">&minus;</button>
            <button type="button" data-zoom="0">See it all</button>
            <button type="button" id="look" aria-pressed="false">See it in 3D</button>
        </div>
        <div class="draw-main">
            <div class="sheet-view" id="view"><div class="ground" id="ground"></div></div>
            <div class="seen" id="seen" hidden><canvas id="scene" aria-hidden="true"></canvas><canvas id="names" aria-hidden="true"></canvas></div>
            <aside class="draw-side" id="panel" aria-label="What is picked"></aside>
        </div>
        <p class="muted" id="tip"></p>
        <p class="visually-hidden" id="said" role="status"></p>
    </main>
    <script type="application/json" id="start"><?php echo json_encode($start, JSON_HEX_TAG | JSON_HEX_AMP); ?></script>
    <script src="<?php echo asset('js/three.min.js'); ?>"></script>
    <script src="<?php echo asset('js/sitemodel.js'); ?>"></script>
    <script src="<?php echo asset('js/editmap.js'); ?>"></script>
</body>
</html>
