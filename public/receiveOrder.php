<?php
// receiveOrder.php - check a delivery against the order before adding it to inventory
require_once __DIR__ . '/includes/bootstrap.php';
include 'includes/connection.php';
include 'includes/orderSave.php';
include 'includes/codes.php';
include 'includes/photos.php';
include 'includes/indexElements.php';

if (!isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    header("Location: logIn.php");
    exit();
}
$GroupID = $_SESSION["GroupID"];
$orderID = $_GET['orderID'] ?? '';

function backToOrders($text) {
    header("Location: orderManagement.php?error=" . urlencode($text));
    exit();
}

if (!is_string($orderID) || $orderID === '') {
    backToOrders("Choose an order to receive.");
}

// The order, if it was placed by someone in this warehouse
$stmt = $conn->prepare("
    SELECT o.*, c.Name AS Supplier FROM Orders o
    LEFT JOIN Contacts c ON c.ContactID = o.ContactID
    INNER JOIN RoleAccess r ON o.UserID = r.UserID
    WHERE o.OrderID = ? AND r.GroupID = ?
");
$stmt->bind_param("si", $orderID, $GroupID);
$stmt->execute();
$order = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$order) {
    backToOrders("That order isn't in your warehouse.");
}
if ($order['OrderStatus'] !== 'pending') {
    header("Location: exportOrder.php?" . http_build_query(['orderID' => $orderID, 'type' => 'web']));
    exit();
}

$stmt = $conn->prepare("SELECT oi.*, i.Barcode, (SELECT 1 FROM Batches b WHERE b.InventoryID = i.InventoryID LIMIT 1) AS HasBatches FROM OrderItems oi LEFT JOIN Inventory i ON i.SKU = oi.SKU AND i.GroupID = ? WHERE oi.OrderID = ? ORDER BY oi.id");
$stmt->bind_param("is", $GroupID, $orderID);
$stmt->execute();
$items = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();
$photos = photosOf($conn, (int) $GroupID, 'delivery', [$orderID])[$orderID] ?? [];
$conn->close();

$orderedTotal = 0.0;
foreach ($items as $item) {
    $orderedTotal += (float) $item['SalesPrice'] * (int) ($item['Quantity'] ?? $item['Stock']);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php echo $head; ?>
    <title>Check delivery <?php echo htmlspecialchars($orderID); ?> | Investorage</title>
    <link rel="stylesheet" href="<?php echo asset('css/redesign.css'); ?>">
</head>
<body class="new rd">
    <?php echo $navActive; ?>

    <main class="rd-page">
        <a class="rd-back" href="orderManagement.php"><i class="fas fa-arrow-left" aria-hidden="true"></i> Orders</a>
        <h1>Check the delivery</h1>
        <p class="rd-facts">
            <?php if ($order['Supplier'] !== null): ?><span>From <b><?php echo own($order['Supplier']); ?></b></span><?php endif; ?>
            <span>Order <b><?php echo htmlspecialchars($orderID); ?></b></span>
            <span>Placed <b><?php echo timeHere($order['OrderDate'], 'M j'); ?></b></span>
            <?php if ($order['ExpectedDeliveryDate']): ?><span>Expected <b><?php echo date('M j', strtotime($order['ExpectedDeliveryDate'])); ?></b></span><?php endif; ?>
        </p>

        <?php if (empty($items)): ?>
            <p>This order has no items, so there is nothing to check in. You can delete it from the orders list.</p>
            <a href="orderManagement.php" class="rd-btn">Back to orders</a>
        <?php else: ?>
        <form action="actions/confirmOrder.php" method="post" id="receiveForm" class="check-layout" novalidate>
            <?php echo csrfField(); ?>
            <input type="hidden" name="orderID" value="<?php echo htmlspecialchars($orderID); ?>">

            <input type="hidden" name="seen" value="<?php echo orderMark($items); ?>">

            <div class="scan-in">
                <label for="scanIn">Scan what arrived, or type a SKU</label>
                <input type="search" id="scanIn" autocomplete="off" autocapitalize="off" spellcheck="false" data-scan="an item that arrived" data-scan-many>
                <p id="scanSaid" role="status"></p>
            </div>
            <ul class="lines">
            <?php foreach ($items as $item):
                $id      = (int) $item['id'];
                $ordered = (int) ($item['Quantity'] ?? $item['Stock']);
                $price   = number_format((float) $item['SalesPrice'], 2, '.', '');
                $name    = own($item['Name'] ?? $item['SKU']);
            ?>
                <li class="line" data-ordered="<?php echo $ordered; ?>" data-price="<?php echo $price; ?>" data-name="<?php echo $name; ?>" data-codes="<?php echo htmlspecialchars(json_encode(array_values(array_unique([$item['SKU'], ...array_slice(codeParams((string) ($item['Barcode'] ?? '') ?: $item['SKU']), 1)])), JSON_INVALID_UTF8_SUBSTITUTE)); ?>">
                    <div class="ticket<?php echo $ordered > 9999 ? ' long' : ''; ?>">
                        <b><?php echo number_format($ordered); ?></b>
                        <span class="verdict" aria-live="polite">ordered</span>
                    </div>
                    <div>
                        <h2><?php echo $name; ?></h2>
                        <div class="sku"><?php echo htmlspecialchars($item['SKU']); ?></div>
                        <div class="cost">
                            <span class="cost-text">$<?php echo number_format((float) $price, 2); ?> each</span>
                            <button type="button" class="rd-link cost-toggle" aria-expanded="false" aria-label="Change cost of <?php echo $name; ?>">Change cost</button>
                        </div>
                        <div class="cost"><button type="button" class="rd-link batch-toggle" aria-expanded="<?php echo $item['HasBatches'] ? 'true' : 'false'; ?>" aria-label="Batch or expiry date of <?php echo $name; ?>">Batch or expiry date</button></div>
                        <div class="batch-edit"<?php echo $item['HasBatches'] ? '' : ' hidden'; ?>>
                            <div class="batch-line">
                                <label>Batch <input type="text" name="batch[<?php echo $id; ?>][0][code]" maxlength="60" autocomplete="off"></label>
                                <label>Expires <input type="date" name="batch[<?php echo $id; ?>][0][expires]" min="2000-01-01" max="2199-12-31"></label>
                                <label class="batch-qty" hidden>How many <input type="number" inputmode="numeric" name="batch[<?php echo $id; ?>][0][qty]" min="0" step="1" placeholder="The rest"></label>
                            </div>
                            <button type="button" class="rd-link batch-more" aria-label="Another batch of <?php echo $name; ?>">Another batch</button>
                        </div>
                        <div class="cost-edit" hidden>
                            <span aria-hidden="true">$</span>
                            <input type="number" inputmode="decimal" class="price-input" name="price[<?php echo $id; ?>]" min="0" step="0.01" value="<?php echo $price; ?>" aria-label="Unit cost of <?php echo $name; ?>">
                            <span>each</span>
                        </div>
                    </div>
                    <div class="act">
                        <button type="button" class="rd-btn all-here" aria-pressed="false" aria-label="All arrived: <?php echo $ordered; ?> of <?php echo $name; ?>">All arrived</button>
                        <div class="rd-step">
                            <button type="button" data-by="-1" aria-label="One fewer <?php echo $name; ?>">−</button>
                            <input type="number" inputmode="numeric" class="qty-input" name="received[<?php echo $id; ?>]" min="0" step="1" value="<?php echo $ordered; ?>" aria-label="How many <?php echo $name; ?> arrived">
                            <button type="button" data-by="1" aria-label="One more <?php echo $name; ?>">+</button>
                        </div>
                    </div>
                </li>
            <?php endforeach; ?>
            </ul>

            <aside class="docket" aria-label="Delivery summary">
                <h2 id="progressText">Count what arrived</h2>
                <progress id="progress" max="<?php echo count($items); ?>" value="0" aria-labelledby="progressText"></progress>
                <ul id="issues"></ul>
                <dl>
                    <div><dt>Ordered</dt><dd>$<?php echo number_format($orderedTotal, 2); ?></dd></div>
                    <div><dt id="arrivedLabel">Arrived so far</dt><dd id="arrivedTotal">$<?php echo number_format($orderedTotal, 2); ?></dd></div>
                    <div class="diff" id="diffRow" hidden><dt>Difference</dt><dd id="diffTotal"></dd></div>
                </dl>
                <fieldset class="rest" id="rest" hidden disabled>
                    <legend id="restText"></legend>
                    <label><input type="radio" name="rest" value="later" checked> Coming later</label>
                    <div id="restWhen"><label for="restDate">When, if you know</label><input type="date" id="restDate" name="restDate" min="<?php echo localToday(); ?>"></div>
                    <label><input type="radio" name="rest" value="none"> Not coming</label>
                </fieldset>
                <button type="submit" class="rd-btn solid" id="submitBtn">Add to stock</button>
                <button type="button" class="rd-btn" id="restHere" hidden>The rest arrived</button>
                <button type="button" class="rd-btn" id="noMore" hidden>Nothing else came</button>
                <p class="msg" id="formError" role="alert" hidden></p>
            </aside>
        </form>
        <section class="delivery-photos" aria-labelledby="photosTitle"><h2 id="photosTitle">Is something damaged?</h2><p>Take a photo to show the supplier. It is saved with the order.</p><?php echo photoStrip('delivery', $orderID, $photos, 'the delivery'); ?></section>
        <?php endif; ?>
    </main>

    <?php include 'includes/flash.php'; ?>
    <script src="<?php echo asset('js/photos.js'); ?>"></script>
    <script>
    document.addEventListener('DOMContentLoaded', function () {
        const form = document.getElementById('receiveForm');
        if (!form) return;
        const lines = Array.from(form.querySelectorAll('.line'));
        const orderedTotal = <?php echo json_encode(round($orderedTotal, 2)); ?>;
        const $ = function (id) { return document.getElementById(id); };
        const money = function (n) {
            return '$' + n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        };
        const count = function (n) { return n.toLocaleString('en-US'); };

        // What one line says. Nothing counts until someone has checked it.
        function read(line) {
            const ordered = parseInt(line.dataset.ordered, 10);
            const qtyText = line.querySelector('.qty-input').value.trim();
            const priceText = line.querySelector('.price-input').value.trim();
            const qty = parseInt(qtyText, 10);
            const price = parseFloat(priceText);
            const valid = /^\d+$/.test(qtyText) && priceText !== '' && price >= 0;
            const checked = line.dataset.checked === '1';
            const costChanged = valid && Math.abs(price - parseFloat(line.dataset.price)) > 0.004;
            let state = '', verdict = 'ordered';
            if (!valid) { state = 'bad'; verdict = 'check number'; }
            else if (checked && qty === ordered) { state = 'ok'; verdict = 'all here'; }
            else if (checked && qty === 0) { state = 'missing'; verdict = 'none came'; }
            else if (checked && qty < ordered) { state = 'short'; verdict = count(ordered - qty) + ' short'; }
            else if (checked) { state = 'extra'; verdict = count(qty - ordered) + ' extra'; }
            return { valid: valid, checked: checked, qty: valid ? qty : 0, price: valid ? price : 0, state: state, verdict: verdict, costChanged: costChanged };
        }

        function refresh() {
            let done = 0, units = 0, total = 0, bad = 0, short = 0;
            const issues = [];
            const note = function (cls, text) {
                const li = document.createElement('li');
                li.className = cls;
                li.textContent = text;
                issues.push(li);
            };
            lines.forEach(function (line) {
                const r = read(line);
                line.dataset.state = r.state;
                line.querySelector('.verdict').textContent = r.verdict;
                line.querySelector('.all-here').setAttribute('aria-pressed', r.state === 'ok');
                line.querySelector('.all-here').textContent = r.state === 'ok' ? 'Undo' : 'All arrived';
                line.querySelector('.all-here').setAttribute('aria-label', line.querySelector('.all-here').getAttribute('aria-label').replace(/^[^:]+/, r.state === 'ok' ? 'Undo' : 'All arrived'));
                line.querySelector('.cost-text').textContent = r.valid ? money(r.price) + ' each' : 'Check the cost';
                if (!r.valid) { bad++; note('bad', line.dataset.name + ': check the numbers'); return; }
                if (!r.checked) return;
                done++;
                units += r.qty;
                total += r.qty * r.price;
                short += Math.max(0, parseInt(line.dataset.ordered, 10) - r.qty);
                if (r.state !== 'ok') note(r.state, line.dataset.name + ': ' + r.verdict);
                if (r.costChanged) note('cost', line.dataset.name + ': cost was ' + money(parseFloat(line.dataset.price)));
            });
            const left = lines.length - done;
            $('progress').value = done;
            $('progressText').textContent = done === lines.length ? 'Everything is checked' : done + ' of ' + lines.length + ' checked';
            $('issues').replaceChildren.apply($('issues'), issues);
            $('arrivedLabel').textContent = left ? 'Arrived so far' : 'Arrived';
            $('arrivedTotal').textContent = money(total);
            const diff = Math.round((total - orderedTotal) * 100) / 100;
            $('diffRow').hidden = left > 0 || diff === 0;
            $('diffTotal').textContent = (diff < 0 ? '−' : '+') + money(Math.abs(diff));
            $('submitBtn').textContent = left === 0 && units > 0 ? 'Add ' + count(units) + (units === 1 ? ' unit' : ' units') + ' to stock' : 'Add to stock';
            $('restHere').hidden = left === 0 || bad > 0;
            $('restHere').textContent = done === 0 ? 'Everything arrived' : 'The rest arrived';
            $('noMore').hidden = left === 0 || bad > 0 || units === 0;
            // Some of it is missing: is it still coming?
            $('rest').hidden = $('rest').disabled = left > 0 || bad > 0 || short === 0 || units === 0;
            $('restText').textContent = count(short) + (short === 1 ? ' unit didn’t come' : ' units didn’t come');
            $('restWhen').hidden = form.elements.rest.value !== 'later';
            return { left: left, units: units, bad: bad };
        }

        function mark(line, checked) { line.dataset.checked = checked ? '1' : ''; }

        lines.forEach(function (line) {
            const qty = line.querySelector('.qty-input');
            line.querySelector('.all-here').addEventListener('click', function () {
                const undo = line.dataset.state === 'ok';
                qty.value = line.dataset.ordered;
                mark(line, !undo);
                refresh();
            });
            line.querySelectorAll('[data-by]').forEach(function (button) {
                button.addEventListener('click', function () {
                    qty.value = Math.max(0, (parseInt(qty.value, 10) || 0) + parseInt(button.dataset.by, 10));
                    mark(line, true);
                    refresh();
                });
            });
            qty.addEventListener('focus', function () { qty.select(); });
            qty.addEventListener('input', function () { mark(line, true); });
            line.querySelector('.cost-toggle').addEventListener('click', function (e) {
                const box = line.querySelector('.cost-edit');
                box.hidden = !box.hidden;
                e.currentTarget.setAttribute('aria-expanded', !box.hidden);
                e.currentTarget.textContent = box.hidden ? 'Change cost' : 'Done';
                if (!box.hidden) line.querySelector('.price-input').select();
            });
        });
        form.addEventListener('input', function () { $('formError').hidden = true; refresh(); });
        form.addEventListener('click', function () { $('formError').hidden = true; }, true);

        $('restHere').addEventListener('click', function () {
            lines.forEach(function (line) { if (line.dataset.checked !== '1') mark(line, true); });
            refresh();
            $('submitBtn').focus();
        });

        // Batches: one is all of the line; with more of them, each says how many
        function batchRows(line) { return Array.from(line.querySelectorAll('.batch-line')); }
        function field(row, name) { return row.querySelector('[name$="[' + name + ']"]'); }
        function openBatches(line) { line.querySelector('.batch-edit').hidden = false; line.querySelector('.batch-toggle').setAttribute('aria-expanded', 'true'); }
        function addBatchRow(line) {
            const rows = batchRows(line), row = rows[0].cloneNode(true);
            delete row.dataset.scans;
            row.querySelectorAll('input').forEach(function (i) { i.value = ''; i.name = i.name.replace(/\[\d+\](\[\w+\])$/, '[' + rows.length + ']$1'); });
            rows[rows.length - 1].after(row);
            batchRows(line).forEach(function (r) { r.querySelector('.batch-qty').hidden = false; });
            return row;
        }
        lines.forEach(function (line) {
            line.querySelector('.batch-toggle').addEventListener('click', function (e) {
                const box = line.querySelector('.batch-edit');
                box.hidden = !box.hidden;
                e.currentTarget.setAttribute('aria-expanded', !box.hidden);
                if (!box.hidden) box.querySelector('input').focus();
            });
            line.querySelector('.batch-more').addEventListener('click', function () { field(addBatchRow(line), 'code').focus(); });
            line.querySelector('.batch-edit').addEventListener('input', function (e) { e.stopPropagation(); $('formError').hidden = true; });
        });
        // The same rules as readBatches() in batches.php, so nothing typed is lost
        function batchProblem() {
            for (const line of lines) {
                const got = parseInt(line.querySelector('.qty-input').value, 10) || 0;
                let sum = 0, rest = 0;
                for (const row of batchRows(line)) {
                    const code = field(row, 'code'), expires = field(row, 'expires'), qty = field(row, 'qty'), n = qty.value.trim();
                    const stop = function (text, at) { return { text: line.dataset.name + ': ' + text, field: at, line: line }; };
                    if (!expires.validity.valid) return stop('choose a real expiry date.', expires);
                    if (!code.value.trim() && !expires.value) {
                        if (n !== '' && n !== '0') return stop('give the batch a number or an expiry date.', code);
                        continue;
                    }
                    if (!qty.validity.valid || (n === '' && rest++)) return stop('enter how many are in each batch.', qty);
                    sum += parseInt(n, 10) || 0;
                    if (sum > got) return stop('the batches hold ' + sum + ' together, but ' + got + ' arrived.', qty);
                }
            }
            return null;
        }
        // A label that also says the batch and the date fills them in
        function scannedBatch(line, label) {
            let row = batchRows(line).find(function (r) { return field(r, 'code').value.trim() === label.lot && field(r, 'expires').value === label.expires; });
            if (!row) {
                row = batchRows(line).find(function (r) { return !field(r, 'code').value.trim() && !field(r, 'expires').value; }) || addBatchRow(line);
                field(row, 'code').value = label.lot;
                field(row, 'expires').value = label.expires;
                openBatches(line);
            }
            row.dataset.scans = (parseInt(row.dataset.scans, 10) || 0) + 1;
            if (batchRows(line).length > 1) batchRows(line).forEach(function (r) { if (r.dataset.scans) field(r, 'qty').value = r.dataset.scans; });
        }

        // Scanning counts one at a time. The first scan of a line starts it at 1.
        function scanned(code, say) {
            const label = window.gs1 && window.gs1(code);
            if (label) code = label.gtin;
            const hits = lines.filter(function (l) { return JSON.parse(l.dataset.codes).some(function (c) { return c.toLowerCase() === code.toLowerCase(); }); });
            const line = hits.find(function (l) { return l.dataset.checked !== '1' || parseInt(l.querySelector('.qty-input').value, 10) < parseInt(l.dataset.ordered, 10); }) || hits[0];
            if (!line) { say(code + ' is not on this order.'); return; }
            const qty = line.querySelector('.qty-input');
            qty.value = (line.dataset.checked === '1' ? parseInt(qty.value, 10) || 0 : 0) + 1;
            if (label && (label.lot || label.expires)) scannedBatch(line, label);
            mark(line, true);
            refresh();
            say(line.dataset.name + ': ' + qty.value + ' of ' + line.dataset.ordered);
        }
        const scanIn = $('scanIn'), said = function (text) { $('scanSaid').textContent = text; };
        scanIn.addEventListener('keydown', function (e) {
            if (e.key !== 'Enter') return;
            e.preventDefault();
            const code = scanIn.value.trim();
            scanIn.value = '';
            if (code) scanned(code, said);
        });
        scanIn.addEventListener('input', function (e) { e.stopPropagation(); });
        scanIn.addEventListener('scanned', function (e) { e.preventDefault(); scanned(e.detail.code, function (text) { said(text); e.detail.say(text); }); });

        $('noMore').addEventListener('click', function () {
            lines.forEach(function (line) { if (line.dataset.checked !== '1') { line.querySelector('.qty-input').value = 0; mark(line, true); } });
            refresh();
            $('submitBtn').focus();
        });

        form.addEventListener('submit', function (e) {
            const state = refresh();
            let problem = '', target = null;
            if (state.bad) {
                problem = 'Counts must be whole numbers, and costs 0 or more.';
                target = lines.find(function (l) { return l.dataset.state === 'bad'; });
                target.querySelector('.cost-edit').hidden = false;
            } else if (state.left) {
                problem = state.left + (state.left === 1 ? ' item still needs' : ' items still need') + ' checking.';
                target = lines.find(function (l) { return l.dataset.checked !== '1'; });
            } else if (!state.units) {
                problem = 'Nothing arrived, so there is nothing to add. Leave the order waiting, or delete it.';
            }
            const batches = problem ? null : batchProblem();
            if (batches) {
                e.preventDefault();
                $('formError').textContent = batches.text;
                $('formError').hidden = false;
                openBatches(batches.line);
                batches.field.focus();
                return;
            }
            if (problem) {
                e.preventDefault();
                $('formError').textContent = problem;
                $('formError').hidden = false;
                if (target) target.querySelector('.qty-input').focus();
                return;
            }
            $('submitBtn').disabled = true; // one tap is enough
        });
        // Coming back with the browser's Back button
        window.addEventListener('pageshow', function () { $('submitBtn').disabled = false; });

        refresh();
    });
    </script>
    <?php echo $footer; ?>
</body>
</html>
