<?php
// warehouseExport.php - Fixed version
require_once __DIR__ . '/includes/bootstrap.php';
include 'includes/connection.php';
include 'includes/indexElements.php';
include 'includes/codes.php';
include 'includes/contacts.php';
include 'includes/picking.php';
include 'includes/orderAccess.php';
include 'includes/repeat.php';

// Check session properly
if (!isset($_SESSION["userID"]) || !isset($_SESSION["GroupID"])) {
    header("Location: logIn.php");
    exit();
}

$User_Id = $_SESSION["userID"];
$GroupID = $_SESSION["GroupID"];

// A big warehouse doesn't fit on one page: show the first items, and search for the rest
const ITEMS_SHOWN = 50;
$find = is_string($_GET['find'] ?? null) ? trim($_GET['find']) : '';
$like = '%' . addcslashes($find, '\\%_') . '%';
$codes = $find === '' ? '0' : idsByCode($conn, (int) $GroupID, $find);
$only  = $codes !== '0' && isset($_GET['scan']);   // a scan that found its item needs no others
$today = localToday();
$start = isset($_GET['rows']) ? null : startWith($conn, (int) $GroupID, 'out');   // the same as was sent before
if (!$start && isset($_GET['again'])) {
    header("Location: exportWarehouseView.php?error=" . urlencode('That order can\'t be sent again.'));
    exit();
}
$wanted = [];
foreach ($start['lines'] ?? [] as $line) if ($line['id']) $wanted[$line['id']] = $line['qty'];
$short  = array_map(fn($line) => $line['name'] . ' (no longer in your inventory)', array_filter($start['lines'] ?? [], fn($line) => !$line['id']));
if ($wanted) {
    $codes = implode(',', array_keys($wanted));
    $only  = true;
}
$stmt = $conn->prepare("
    SELECT InventoryID, SKU, Barcode, Name, Category, Stock, SalesPrice,
           (SELECT COALESCE(SUM(p.Quantity), 0) FROM PickItems p WHERE p.InventoryID = Inventory.InventoryID) AS Promised,
           (SELECT COALESCE(SUM(b.Quantity), 0) FROM Batches b WHERE b.InventoryID = Inventory.InventoryID AND b.Expires < ?) AS Expired FROM Inventory
    WHERE GroupID = ?" . ($only ? " AND InventoryID IN ($codes)" : ($find === '' ? '' : " AND (InventoryID IN ($codes) OR Name LIKE ? OR SKU LIKE ? OR Category LIKE ?)")) . "
    ORDER BY " . ($find === '' ? '' : "InventoryID IN ($codes) DESC, ") . "Name, InventoryID LIMIT " . ($wanted ? 5000 : ITEMS_SHOWN + 1));
if ($find === '' || $only) {
    $stmt->bind_param("si", $today, $GroupID);
} else {
    $stmt->bind_param("sisss", $today, $GroupID, $like, $like, $like);
}
$stmt->execute();
$result = $stmt->get_result();

$inventory = [];
while ($row = $result->fetch_assoc()) {
    $inventory[] = $row;
}
$stmt->close();
$to = is_string($_GET['to'] ?? null) ? findContact($conn, $GroupID, (int) $_GET['to']) : null;   // coming from a customer's page
$to = $to && $to['Kind'] === 'customer' ? $to['Name'] : ($start['name'] ?? '');
$customers = isset($_GET['rows']) ? '' : contactOptions($conn, $GroupID, 'customer', 'customers');
$conn->close();
$more = !$wanted && count($inventory) > ITEMS_SHOWN;
$inventory = $wanted ? $inventory : array_slice($inventory, 0, ITEMS_SHOWN);

$exact = explode(',', $codes);
ob_start();
foreach ($inventory as $item):
    $id    = (int) $item['InventoryID'];
    $sku   = htmlspecialchars($item['SKU']);
    $name  = own($item['Name']);
    $stock = max(0, (int) $item['Stock'] - (int) $item['Promised'] - (int) $item['Expired']);   // what is on a pick list is spoken for
    $send  = min($stock, $wanted[$id] ?? 0);
    if ($send < ($wanted[$id] ?? 0)) $short[] = $item['Name'] . ' (' . number_format($send) . ' of ' . number_format($wanted[$id]) . ')';
?>
                            <tr data-id="<?php echo $id; ?>"<?php echo $find !== '' && in_array($id, $exact) ? ' data-exact' : ''; ?>>
                                <td>
                                    <input type="checkbox" name="selectedItems[<?php echo $id; ?>]" value="<?php echo $sku; ?>"
                                           class="form-check-input item-check" aria-label="Include <?php echo $name; ?>"
                                           <?php echo $stock === 0 ? 'disabled' : ($send ? 'checked' : ''); ?>>
                                </td>
                                <td>
                                    <b><?php echo $name; ?></b>
                                    <div class="cell-sub mono"><?php echo $sku; ?></div>
                                    <?php if ($item['Promised']): ?><div class="cell-sub"><?php echo number_format((int) $item['Promised']); ?> on a pick list</div><?php endif; ?>
                                    <?php if ($item['Expired']): ?><div class="cell-sub"><?php echo number_format((int) $item['Expired']), (int) $item['Expired'] === 1 ? ' has' : ' have'; ?> expired</div><?php endif; ?>
                                </td>
                                <td class="extra"><?php echo own($item['Category'] ?? ''); ?></td>
                                <td class="num extra">$<?php echo number_format((float) $item['SalesPrice'], 2); ?></td>
                                <td>
                                    <div class="qty-cell">
                                        <input type="number" name="quantity[<?php echo $id; ?>]" class="form-control qty-input"
                                               min="0" max="<?php echo $stock; ?>" step="1" placeholder="0"<?php echo $send ? " value=\"$send\"" : ''; ?>
                                               data-price="<?php echo (float) $item['SalesPrice']; ?>"
                                               aria-label="Quantity of <?php echo $name; ?> to send"
                                               <?php echo $stock === 0 ? 'disabled' : ''; ?>>
                                        <span class="of">of <?php echo $stock; ?></span>
                                    </div>
                                </td>
                            </tr>
<?php endforeach;
$rowsHtml = ob_get_clean();

// The search box asks for just the rows
if (isset($_GET['rows'])) {
    header('Content-Type: application/json');
    echo json_encode(['rows' => $rowsHtml, 'shown' => count($inventory), 'more' => $more]);
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php echo $head; ?>
    <title>Send stock | Investorage</title>
    <link rel="stylesheet" href="<?php echo asset('css/orders.css'); ?>">
</head>
<body class="new">
    <?php echo $navActive; ?>

    <main class="page">
        <header class="page-header">
            <div class="titles">
                <a class="back-link" href="exportWarehouseView.php"><i class="fas fa-arrow-left" aria-hidden="true"></i> Orders</a>
                <h1>Send stock</h1>
            </div>
        </header>

        <?php if (!empty($inventory)): ?>
        <form action="actions/processExportOrder.php" method="post" class="export-form" id="exportForm" novalidate>
            <?php echo csrfField(); ?><?php if (isset($start['regular'])): ?><input type="hidden" name="regular" value="<?php echo $start['regular']; ?>"><?php endif; ?>
            <?php if ($short): ?><p class="alert alert-warning">Not everything is in stock: <?php echo htmlspecialchars(implode(', ', array_slice($short, 0, 10))), count($short) > 10 ? ' and ' . (count($short) - 10) . ' more' : ''; ?>.</p><?php endif; ?>
            <div class="destination">
                <label for="location" class="form-label">Where is it going?</label>
                <input type="text" name="location" id="location" class="form-control" placeholder="e.g. Branch Office - New York" maxlength="190" autocomplete="off" list="customers" value="<?php echo htmlspecialchars($to); ?>" required>
                <?php echo $customers; ?>
                <div class="field-error" id="locationError" hidden>Enter a destination.</div>
            </div>

            <section class="panel" aria-label="Items to send">
                <div class="panel-bar">
                    <label class="search-box">
                        <i class="fas fa-search" aria-hidden="true"></i>
                        <span class="visually-hidden">Find an item</span>
                        <input type="search" id="itemSearch" placeholder="Find by name, SKU or category" data-scan="an item to send" data-scan-many>
                    </label>
                    <span>Enter how many of each item to send.</span>
                </div>

                <div class="table-wrap" tabindex="0">
                    <table class="data-table send-table">
                        <thead>
                            <tr>
                                <th style="width: 44px"><span class="visually-hidden">Include</span></th>
                                <th>Product</th>
                                <th class="extra">Category</th>
                                <th class="num extra">Price</th>
                                <th class="num">Send</th>
                            </tr>
                        </thead>
                        <tbody>
<?php echo $rowsHtml; ?>
                        </tbody>
                    </table>
                </div>
                <p class="panel-pad" id="listNote" role="status"<?php echo $more ? '' : ' hidden'; ?>>Showing the first <?php echo ITEMS_SHOWN; ?> items. Search to find the rest.</p>

                <div class="send-bar">
                    <span id="sendSummary">Nothing selected yet</span>
                    <span class="field-error" id="itemsError" role="alert" hidden></span>
                    <div>
                        <button type="submit" class="btn btn-secondary">Send now</button>
                        <button type="submit" class="btn btn-primary" name="how" value="pick">Make a pick list</button>
                    </div>
                    <p class="muted">A pick list leads someone from shelf to shelf, and stock goes down once it's sent. Choose Send now if it's already packed.</p>
                </div>
            </section>
        </form>
        <?php else: ?>
            <section class="panel">
                <div class="empty-state">
                    <h2>Nothing to export yet</h2>
                    <p>Add items to your inventory first.</p>
                    <a href="searchInventory.php?add=1" class="btn btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> Add item</a>
                </div>
            </section>
        <?php endif; ?>
    </main>

    <?php include 'includes/flash.php'; ?>
    <script>
    document.addEventListener('DOMContentLoaded', function () {
        const form = document.getElementById('exportForm');
        if (!form) return;
        const body = form.querySelector('tbody');
        const note = document.getElementById('listNote');
        const picked = function () { return Array.from(body.rows).filter(function (row) { return row.querySelector('.item-check').checked; }); };
        const allRows = function () { return Array.from(body.rows); };

        // Typing a quantity selects the item; ticking it suggests 1
        function sync(row, fromCheckbox) {
            const check = row.querySelector('.item-check');
            const qty = row.querySelector('.qty-input');
            const max = parseInt(qty.max, 10);
            if (fromCheckbox) {
                if (check.checked && !(parseInt(qty.value, 10) > 0)) qty.value = 1;
                if (!check.checked) qty.value = '';
            } else {
                let value = parseInt(qty.value, 10) || 0;
                if (value > max) { value = max; qty.value = max; }
                check.checked = value > 0;
            }
            row.classList.toggle('selected', check.checked);
            updateSummary();
        }

        function updateSummary() {
            let items = 0, units = 0, value = 0;
            picked().forEach(function (row) {
                const qty = row.querySelector('.qty-input');
                const n = parseInt(qty.value, 10) || 0;
                items++;
                units += n;
                value += n * parseFloat(qty.dataset.price);
            });
            document.getElementById('sendSummary').innerHTML = items
                ? '<strong>' + items + '</strong> ' + (items === 1 ? 'item' : 'items') + ' · <strong>' + units + '</strong> units · <strong>$' +
                  value.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + '</strong>'
                : 'Nothing selected yet';
        }

        body.addEventListener('change', function (e) { if (e.target.matches('.item-check')) sync(e.target.closest('tr'), true); });
        body.addEventListener('input', function (e) { if (e.target.matches('.qty-input')) sync(e.target.closest('tr'), false); });
        allRows().forEach(function (row) { row.classList.toggle('selected', row.querySelector('.item-check').checked); });
        updateSummary();

        // Find an item. What is already picked stays, on top of what was found.
        const search = document.getElementById('itemSearch');
        let timer, asked = 0, scans = Promise.resolve();   // scans wait their turn, so none is lost
        // With a scanned code, one of that item is counted and scanned() is told what happened
        function find(code, scanned) {
            const q = scanned ? code : search.value.trim(), mine = ++asked;
            return fetch('warehouseExport.php?rows=1' + (scanned ? '&scan=1' : '') + '&find=' + encodeURIComponent(q)).then(function (answer) {
                if (!answer.ok) throw new Error(answer.status);
                return answer.json();
            }).then(function (found) {
                if (mine !== asked && !scanned) return;   // typed on since
                const keep = picked();
                const have = new Set(keep.map(function (row) { return row.dataset.id; }));
                const fresh = document.createElement('tbody');
                fresh.innerHTML = found.rows;
                const exact = fresh.querySelector('tr[data-exact]');
                body.replaceChildren.apply(body, keep.concat(Array.from(fresh.rows).filter(function (row) { return !have.has(row.dataset.id); })));
                // A scan counts one of that item
                const hit = scanned && exact && allRows().find(function (row) { return row.dataset.id === exact.dataset.id; });
                if (hit) {
                    const qty = hit.querySelector('.qty-input'), n = parseInt(qty.value, 10) || 0, max = parseInt(qty.max, 10);
                    if (n < max) { qty.value = n + 1; sync(hit, false); }
                    scanned(qty.getAttribute('aria-label').replace('Quantity of ', '').replace(/ to send$/, '') + (n < max ? ': ' + (n + 1) : max ? ': that is all ' + max + ' of them' : ': none in stock'));
                } else if (scanned) scanned('No item has the code ' + q + '.');
                note.hidden = !found.more && found.shown > 0;
                note.textContent = found.shown === 0 ? 'Nothing matches "' + q + '".' : 'Showing the first ' + found.shown + '. Type more to narrow it down.';
            }).catch(function () {
                if (scanned) scanned('The search didn\'t work, so this one was not counted.');
                if (mine !== asked) return;
                note.hidden = false;
                note.textContent = 'The search didn\'t work. Check your connection and try again.';
            });
        }
        function count(code, say) { scans = scans.then(function () { return find(code, say); }); }
        search.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(function () { find(); }, 250); });
        search.addEventListener('scanned', function (e) { e.preventDefault(); clearTimeout(timer); search.value = e.detail.code; count(e.detail.code, e.detail.say); });
        search.addEventListener('keydown', function (e) {
            if (e.key !== 'Enter') return;   // a scanner in the hand types the code and presses Enter
            e.preventDefault();
            clearTimeout(timer);
            const code = search.value.trim();
            if (code === '') { find(); return; }
            search.select();   // the next scan takes its place
            count(code, function () {});
        });

        // Check the form before sending
        let sure = false;
        form.addEventListener('submit', function (e) {
            if (sure) return;
            const location = document.getElementById('location');
            const locationError = document.getElementById('locationError');
            const itemsError = document.getElementById('itemsError');
            const selected = picked();
            locationError.hidden = location.value.trim() !== '';
            itemsError.hidden = true;

            if (!locationError.hidden) {
                e.preventDefault();
                location.focus();
                return;
            }
            if (selected.length === 0) {
                e.preventDefault();
                itemsError.textContent = 'Enter a quantity for at least one item.';
                itemsError.hidden = false;
                return;
            }
            e.preventDefault();
            const button = e.submitter, pick = button && button.name === 'how', body = new FormData();
            body.set('csrf_token', form.elements.csrf_token.value); body.set('place', location.value);
            selected.forEach(function (row) { body.append('sku[]', row.querySelector('.item-check').value); });
            const go = function () { sure = true; form.requestSubmit(button); };
            // Did they just get some of the same?
            fetch('actions/sameOrder.php', { method: 'POST', body: body }).then(function (r) { return r.json(); }).catch(function () { return { text: '' }; }).then(function (same) {
                if (same.text ? window.confirm(same.text + '\n\nSend it anyway?') : pick || window.confirm('Send ' + selected.length + (selected.length === 1 ? ' item' : ' items') + ' to ' + location.value.trim() + '? The quantities will be taken out of inventory.')) go();
            });
        });
        addEventListener('pageshow', function () { sure = false; });
    });
    </script>
    <?php echo $footer; ?>
</body>
</html>
