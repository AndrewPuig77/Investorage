<?php
// warehouseExport.php - Fixed version
require_once __DIR__ . '/includes/bootstrap.php';
include 'includes/connection.php';
include 'includes/indexElements.php';

// Check session properly
if (!isset($_SESSION["userID"]) || !isset($_SESSION["GroupID"])) {
    header("Location: logIn.php");
    exit();
}

$User_Id = $_SESSION["userID"];
$GroupID = $_SESSION["GroupID"];
$Role = $_SESSION["Role"] ?? '';

// Check permissions - Staff cannot export
if ($Role === 'Staff') {
    header("Location: exportWarehouseView.php?error=" . urlencode("Only admins can create exports."));
    exit();
}

// A big warehouse doesn't fit on one page: show the first items, and search for the rest
const ITEMS_SHOWN = 50;
$find = is_string($_GET['find'] ?? null) ? trim($_GET['find']) : '';
$like = '%' . addcslashes($find, '\\%_') . '%';
$stmt = $conn->prepare("
    SELECT InventoryID, SKU, Name, Category, Stock, SalesPrice FROM Inventory
    WHERE GroupID = ?" . ($find === '' ? '' : " AND (SKU = ? OR Name LIKE ? OR SKU LIKE ? OR Category LIKE ?)") . "
    ORDER BY " . ($find === '' ? '' : 'SKU = ? DESC, ') . "Name, InventoryID LIMIT " . (ITEMS_SHOWN + 1));
if ($find === '') {
    $stmt->bind_param("i", $GroupID);
} else {
    $stmt->bind_param("isssss", $GroupID, $find, $like, $like, $like, $find);
}
$stmt->execute();
$result = $stmt->get_result();

$inventory = [];
while ($row = $result->fetch_assoc()) {
    $inventory[] = $row;
}
$stmt->close();
$conn->close();
$more = count($inventory) > ITEMS_SHOWN;
$inventory = array_slice($inventory, 0, ITEMS_SHOWN);

ob_start();
foreach ($inventory as $item):
    $id    = (int) $item['InventoryID'];
    $sku   = htmlspecialchars($item['SKU']);
    $name  = htmlspecialchars($item['Name']);
    $stock = (int) $item['Stock'];
?>
                            <tr data-id="<?php echo $id; ?>">
                                <td>
                                    <input type="checkbox" name="selectedItems[<?php echo $id; ?>]" value="<?php echo $sku; ?>"
                                           class="form-check-input item-check" aria-label="Include <?php echo $name; ?>"
                                           <?php echo $stock === 0 ? 'disabled' : ''; ?>>
                                </td>
                                <td>
                                    <div style="font-weight: 600"><?php echo $name; ?></div>
                                    <div class="cell-sub mono"><?php echo $sku; ?></div>
                                </td>
                                <td><?php echo htmlspecialchars($item['Category'] ?? ''); ?></td>
                                <td class="num">$<?php echo number_format((float) $item['SalesPrice'], 2); ?></td>
                                <td>
                                    <div class="qty-cell">
                                        <input type="number" name="quantity[<?php echo $id; ?>]" class="form-control qty-input"
                                               min="0" max="<?php echo $stock; ?>" step="1" placeholder="0"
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
    <title>New export | Investorage</title>
    <style>
        .export-form {
            display: flex;
            flex-direction: column;
            gap: 20px;
        }

        .destination {
            max-width: 560px;
        }

        .destination .form-label {
            margin-bottom: 6px;
            font-size: 0.875rem;
            font-weight: 500;
            color: var(--ink);
        }

        .search-box {
            flex: 1 1 260px;
            max-width: 360px;
            display: flex;
            align-items: center;
            gap: 10px;
            height: 40px;
            padding: 0 12px;
            border: 1px solid var(--border-color);
            border-radius: 10px;
            background: var(--dark-bg);
            color: var(--text-muted);
        }

        .search-box input {
            flex: 1;
            min-width: 0;
            border: 0;
            outline: 0;
            background: transparent;
            color: var(--text-primary);
            font-size: 0.875rem;
        }

        .data-table tr.selected td {
            background: var(--raise);
        }

        .qty-cell {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 8px;
        }

        .qty-cell input {
            width: 96px;
            min-height: 38px;
            text-align: right;
        }

        .qty-cell .of {
            width: 64px;
            font-size: 0.8125rem;
            color: var(--text-muted);
        }

        .form-check-input {
            width: 18px;
            height: 18px;
            margin: 0;
            background-color: var(--dark-bg);
            border-color: var(--ink);
            cursor: pointer;
        }

        .form-check-input:checked {
            background-color: var(--accent-strong);
            border-color: var(--accent-strong);
        }

        .send-bar {
            position: sticky;
            bottom: 0;
            z-index: 5;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 14px 20px;
            border-top: 1px solid var(--border-color);
            border-radius: 0 0 14px 14px;
            background: var(--card-bg);
            font-size: 0.875rem;
            color: var(--text-secondary);
        }

        .send-bar strong {
            color: var(--text-primary);
            font-variant-numeric: tabular-nums;
        }

        .form-error {
            font-size: 0.8125rem;
            color: var(--red);
        }
    </style>
</head>
<body>
    <?php echo $navActive; ?>

    <main class="page">
        <header class="page-header">
            <div class="titles">
                <a class="back-link" href="exportWarehouseView.php"><i class="fas fa-arrow-left" aria-hidden="true"></i> Outgoing orders</a>
                <h1>New export</h1>
            </div>
        </header>

        <?php if (!empty($inventory)): ?>
        <form action="actions/processExportOrder.php" method="post" class="export-form" id="exportForm" novalidate>
            <?php echo csrfField(); ?>
            <div class="destination">
                <label for="location" class="form-label">Where is it going?</label>
                <input type="text" name="location" id="location" class="form-control" placeholder="e.g. Branch Office - New York" required>
                <div class="form-error" id="locationError" hidden>Enter a destination.</div>
            </div>

            <section class="panel" aria-label="Items to send">
                <div class="panel-bar">
                    <label class="search-box">
                        <i class="fas fa-search" aria-hidden="true"></i>
                        <span class="visually-hidden">Find an item</span>
                        <input type="search" id="itemSearch" placeholder="Find by name, SKU or category">
                    </label>
                    <span>Enter how many of each item to send. Quantities come out of inventory.</span>
                </div>

                <div class="table-wrap">
                    <table class="data-table" style="min-width: 720px">
                        <thead>
                            <tr>
                                <th style="width: 44px"><span class="visually-hidden">Include</span></th>
                                <th>Product</th>
                                <th>Category</th>
                                <th class="num">Price</th>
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
                    <div class="d-flex align-items-center gap-3">
                        <span class="form-error" id="itemsError" hidden></span>
                        <a href="exportWarehouseView.php" class="btn btn-secondary">Cancel</a>
                        <button type="submit" class="btn btn-primary"><i class="fas fa-truck" aria-hidden="true"></i> Create export</button>
                    </div>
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
        let timer, asked = 0;
        function find() {
            const q = search.value.trim(), mine = ++asked;
            fetch('warehouseExport.php?rows=1&find=' + encodeURIComponent(q)).then(function (answer) {
                if (!answer.ok) throw new Error(answer.status);
                return answer.json();
            }).then(function (found) {
                if (mine !== asked) return;   // typed on since
                const keep = picked();
                const have = new Set(keep.map(function (row) { return row.dataset.id; }));
                const fresh = document.createElement('tbody');
                fresh.innerHTML = found.rows;
                body.replaceChildren.apply(body, keep.concat(Array.from(fresh.rows).filter(function (row) { return !have.has(row.dataset.id); })));
                note.hidden = !found.more && found.shown > 0;
                note.textContent = found.shown === 0 ? 'Nothing matches "' + q + '".' : 'Showing the first ' + found.shown + '. Type more to narrow it down.';
            }).catch(function () {
                if (mine !== asked) return;
                note.hidden = false;
                note.textContent = 'The search didn\'t work. Check your connection and try again.';
            });
        }
        search.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(find, 250); });
        search.addEventListener('keydown', function (e) {
            if (e.key !== 'Enter') return;   // Enter, or a scanner, searches instead of sending the form
            e.preventDefault();
            clearTimeout(timer);
            find();
        });

        // Check the form before sending
        form.addEventListener('submit', function (e) {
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
            if (!window.confirm('Send ' + selected.length + (selected.length === 1 ? ' item' : ' items') + ' to ' + location.value.trim() + '? The quantities will be taken out of inventory.')) {
                e.preventDefault();
            }
        });
    });
    </script>
    <?php echo $footer; ?>
</body>
</html>
