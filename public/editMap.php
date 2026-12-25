<?php
// editMap.php - admins draw the warehouse: racks and open areas on a grid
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
$stmt = $conn->prepare("SELECT AreaID AS id, Name AS name, ShortCode AS code, Kind AS kind, GridX AS x, GridY AS y, GridW AS w, GridH AS h, Bays AS bays, Shelves AS shelves FROM Areas WHERE GroupID = ? ORDER BY GridY, GridX");
$stmt->bind_param("i", $_SESSION["GroupID"]);
$stmt->execute();
$areas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php echo $head; ?>
    <title>Change the map | Investorage</title>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Barlow:wght@400;600&family=Barlow+Condensed:wght@600;700&display=swap">
    <link rel="stylesheet" href="assets/css/redesign.css">
</head>
<body class="rd">
    <?php echo $navActive; ?>

    <main class="rd-page">
        <a class="rd-back" href="warehouseMap.php"><i class="fas fa-arrow-left" aria-hidden="true"></i> Warehouse map</a>
        <header class="map-head">
            <h1>Draw your warehouse</h1>
            <button type="button" class="rd-btn solid" id="save">Save map</button>
        </header>
        <p class="edit-help">Drag on an empty part of the floor to draw a rack or an area. Drag a box to move it, or its corner to resize it. You can also use Add and the arrow keys.</p>
        <p class="map-error" id="error" role="alert" hidden></p>

        <div class="edit-layout">
            <div class="grid-floor" id="floor" style="--cols: <?php echo MAP_COLUMNS; ?>; --rows: <?php echo MAP_ROWS; ?>"></div>

            <aside class="docket" aria-label="Selected area">
                <div class="add-row">
                    <button type="button" class="rd-btn" data-add="rack">Add a rack</button>
                    <button type="button" class="rd-btn" data-add="open">Add an open area</button>
                </div>
                <p id="noneSelected">Choose a box on the floor to name it and set its shelves.</p>
                <div id="panel" hidden>
                    <label>Name <input type="text" id="fName" maxlength="60"></label>
                    <label>Short code <input type="text" id="fCode" maxlength="10" aria-describedby="codeHint" autocapitalize="characters"></label>
                    <p class="hint" id="codeHint"></p>
                    <fieldset>
                        <legend>What is it?</legend>
                        <label class="pick"><input type="radio" name="kind" value="rack"> Rack with shelves</label>
                        <label class="pick"><input type="radio" name="kind" value="open"> Open area</label>
                    </fieldset>
                    <div class="pair" id="rackSize">
                        <label>Bays wide <input type="number" id="fBays" min="1" max="<?php echo MAX_BAYS; ?>"></label>
                        <label>Shelves high <input type="number" id="fShelves" min="1" max="<?php echo MAX_SHELVES; ?>"></label>
                    </div>
                    <button type="button" class="rd-link danger" id="remove">Remove this area</button>
                </div>
            </aside>
        </div>
    </main>

    <script>
    document.addEventListener('DOMContentLoaded', function () {
        const COLS = <?php echo MAP_COLUMNS; ?>, ROWS = <?php echo MAP_ROWS; ?>;
        const areas = <?php echo json_encode($areas, JSON_HEX_TAG | JSON_HEX_AMP); ?>;
        const deleted = [];
        const token = <?php echo json_encode(csrfToken()); ?>;
        const $ = function (id) { return document.getElementById(id); };
        const floor = $('floor');
        let selected = null, dirty = false;

        const clamp = function (n, low, high) { return Math.min(high, Math.max(low, n)); };
        const overlaps = function (a, skip) {
            return areas.some(function (b) {
                return b !== skip && a.x < b.x + b.w && b.x < a.x + a.w && a.y < b.y + b.h && b.y < a.y + a.h;
            });
        };
        const showError = function (text) { $('error').textContent = text; $('error').hidden = !text; };
        const changed = function () { dirty = true; showError(''); };

        function place(box, a) {
            box.style.left = a.x / COLS * 100 + '%';
            box.style.top = a.y / ROWS * 100 + '%';
            box.style.width = a.w / COLS * 100 + '%';
            box.style.height = a.h / ROWS * 100 + '%';
        }

        function draw() {
            floor.replaceChildren();
            areas.forEach(function (a) {
                const box = document.createElement('button');
                box.type = 'button';
                box.className = 'area ' + a.kind + (a.h > a.w * 1.5 ? ' tall' : '');
                box.setAttribute('aria-pressed', a === selected);
                box.setAttribute('aria-label', a.name + (a.kind === 'rack' ? ', rack, ' + a.bays + ' bays, ' + a.shelves + ' shelves' : ', open area') + '. Arrow keys move it, Shift and arrow keys resize it.');
                const label = document.createElement('b');
                label.textContent = a.kind === 'rack' ? a.code : a.name;
                const corner = document.createElement('i');
                corner.className = 'corner';
                box.append(label, corner);
                place(box, a);
                a.box = box;
                box.addEventListener('focus', function () { if (selected !== a) select(a, true); });
                box.addEventListener('keydown', function (e) {
                    const step = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1] }[e.key];
                    if (e.key === 'Delete') { remove(); return; }
                    if (!step) return;
                    e.preventDefault();
                    change(a, e.shiftKey ? { w: a.w + step[0], h: a.h + step[1] } : { x: a.x + step[0], y: a.y + step[1] });
                });
                floor.append(box);
            });
        }

        // Moves or resizes if there is room
        function change(a, to) {
            const next = Object.assign({ x: a.x, y: a.y, w: a.w, h: a.h }, to);
            next.w = clamp(next.w, 1, COLS - next.x);
            next.h = clamp(next.h, 1, ROWS - next.y);
            next.x = clamp(next.x, 0, COLS - next.w);
            next.y = clamp(next.y, 0, ROWS - next.h);
            if (overlaps(next, a)) return;
            if (next.x === a.x && next.y === a.y && next.w === a.w && next.h === a.h) return;
            Object.assign(a, next);
            place(a.box, a);
            changed();
        }

        function select(a, keepFocus) {
            selected = a;
            areas.forEach(function (b) { b.box.setAttribute('aria-pressed', b === a); });
            $('panel').hidden = !a;
            $('noneSelected').hidden = !!a;
            if (!a) return;
            $('fName').value = a.name;
            $('fCode').value = a.code;
            $('fBays').value = a.bays;
            $('fShelves').value = a.shelves;
            document.querySelector('input[name="kind"][value="' + a.kind + '"]').checked = true;
            describe();
            if (!keepFocus) a.box.focus();
        }

        function describe() {
            const a = selected;
            $('rackSize').hidden = a.kind !== 'rack';
            const count = a.bays * a.shelves;
            $('codeHint').textContent = a.kind === 'rack'
                ? 'Names its spots: ' + a.code + '-1-1' + (count > 1 ? ' to ' + a.code + '-' + a.bays + '-' + a.shelves + ' (' + count + ' spots). First the bay, then the shelf, counted from the floor.' : '.')
                : 'Names the spot: ' + a.code + '.';
        }

        function freeCode(kind) {
            const used = areas.map(function (a) { return a.code; });
            if (kind === 'open') {
                for (let n = 1; ; n++) if (!used.includes('AREA' + n)) return 'AREA' + n;
            }
            for (let n = 0; n < 26; n++) {
                const letter = String.fromCharCode(65 + n);
                if (!used.includes(letter)) return letter;
            }
            for (let n = 1; ; n++) if (!used.includes('R' + n)) return 'R' + n;
        }

        function add(kind, rect) {
            const code = freeCode(kind);
            const a = Object.assign({ id: null, name: kind === 'rack' ? 'Rack ' + code : 'Open area ' + code.slice(4), code: code, kind: kind, bays: 3, shelves: 3 }, rect);
            areas.push(a);
            changed();
            draw();
            select(a);
            return a;
        }

        document.querySelectorAll('[data-add]').forEach(function (button) {
            button.addEventListener('click', function () {
                const size = button.dataset.add === 'rack' ? { w: 12, h: 2 } : { w: 8, h: 4 };
                for (let y = 1; y + size.h < ROWS; y++) {
                    for (let x = 1; x + size.w < COLS; x++) {
                        const rect = { x: x, y: y, w: size.w, h: size.h };
                        // One square of walking space around it
                        if (!overlaps({ x: x - 1, y: y - 1, w: size.w + 2, h: size.h + 2 })) { add(button.dataset.add, rect); return; }
                    }
                }
                showError('There is no room left for another one. Make something smaller first.');
            });
        });

        function remove() {
            if (!selected) return;
            if (selected.id !== null) deleted.push(selected.id);
            areas.splice(areas.indexOf(selected), 1);
            changed();
            draw();
            select(null);
        }
        $('remove').addEventListener('click', remove);

        // Drawing, moving and resizing with a mouse, pen or finger
        const cellAt = function (e) {
            const r = floor.getBoundingClientRect();
            return { x: clamp(Math.floor((e.clientX - r.left) / r.width * COLS), 0, COLS - 1), y: clamp(Math.floor((e.clientY - r.top) / r.height * ROWS), 0, ROWS - 1) };
        };
        floor.addEventListener('pointerdown', function (e) {
            if (e.button !== 0) return;
            const start = cellAt(e);
            const box = e.target.closest('.area');
            const a = box ? areas.find(function (b) { return b.box === box; }) : null;
            const resizing = e.target.classList.contains('corner');
            const from = a ? { x: a.x, y: a.y, w: a.w, h: a.h } : null;
            let ghost = null, rect = null;
            if (!a) {
                e.preventDefault();
                ghost = document.createElement('div');
                ghost.className = 'ghost';
                floor.append(ghost);
            }
            floor.setPointerCapture(e.pointerId);
            const move = function (ev) {
                const now = cellAt(ev);
                if (a && resizing) { change(a, { w: from.w + now.x - start.x, h: from.h + now.y - start.y }); return; }
                if (a) { change(a, { x: from.x + now.x - start.x, y: from.y + now.y - start.y }); return; }
                rect = { x: Math.min(start.x, now.x), y: Math.min(start.y, now.y), w: Math.abs(now.x - start.x) + 1, h: Math.abs(now.y - start.y) + 1 };
                place(ghost, rect);
                ghost.classList.toggle('blocked', overlaps(rect));
            };
            const stop = function (ev) {
                floor.removeEventListener('pointermove', move);
                floor.removeEventListener('pointerup', stop);
                floor.removeEventListener('pointercancel', stop);
                if (a) { select(a); return; }
                ghost.remove();
                if (ev.type === 'pointerup' && rect && rect.w * rect.h > 1 && !overlaps(rect)) add('rack', rect);
                else select(null);
            };
            floor.addEventListener('pointermove', move);
            floor.addEventListener('pointerup', stop);
            floor.addEventListener('pointercancel', stop);
        });

        const field = function (id, apply) {
            $(id).addEventListener('input', function () {
                if (!selected) return;
                apply(selected, $(id).value);
                changed();
                const label = selected.box.querySelector('b');
                label.textContent = selected.kind === 'rack' ? selected.code : selected.name;
                describe();
            });
        };
        field('fName', function (a, v) { a.name = v; });
        field('fCode', function (a, v) { a.code = v.trim().toUpperCase(); });
        field('fBays', function (a, v) { a.bays = parseInt(v, 10) || 0; });
        field('fShelves', function (a, v) { a.shelves = parseInt(v, 10) || 0; });
        document.querySelectorAll('input[name="kind"]').forEach(function (radio) {
            radio.addEventListener('change', function () {
                selected.kind = radio.value;
                changed();
                const a = selected;
                draw();
                select(a, true);
            });
        });

        $('save').addEventListener('click', function () {
            const button = $('save');
            button.disabled = true;
            showError('');
            const data = new FormData();
            data.append('csrf_token', token);
            data.append('areas', JSON.stringify(areas.map(function (a) {
                return { id: a.id, name: a.name, code: a.code, kind: a.kind, x: a.x, y: a.y, w: a.w, h: a.h, bays: a.bays, shelves: a.shelves };
            })));
            data.append('deleted', JSON.stringify(deleted));
            fetch('actions/saveMap.php', { method: 'POST', body: data })
                .then(function (r) { return r.json(); })
                .then(function (answer) {
                    if (answer.error) throw new Error(answer.error);
                    dirty = false;
                    window.location.href = 'warehouseMap.php?message=' + encodeURIComponent('Map saved.');
                })
                .catch(function (err) {
                    button.disabled = false;
                    showError(err instanceof SyntaxError || err instanceof TypeError ? 'The map could not be saved. Check your connection and try again.' : err.message);
                });
        });
        window.addEventListener('beforeunload', function (e) { if (dirty) e.preventDefault(); });

        draw();
    });
    </script>
    <?php echo $footer; ?>
</body>
</html>
