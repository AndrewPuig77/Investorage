<?php
// help.php - how to use Investorage; open to everyone, with the main menu when signed in
require_once __DIR__ . '/includes/bootstrap.php';
if (isset($_SESSION['userID'])) {
    include 'includes/connection.php';
}
include 'includes/indexElements.php';
require_once 'includes/access.php';

$isSignedIn = isset($_SESSION["userID"], $_SESSION["GroupID"]);
echo $license;
?>
<html lang="en">
<head>
    <?php echo $head; ?>
    <title>Help | Investorage</title>
    <style>
        .help {
            max-width: 1320px;
        }

        .public-help {
            padding-top: 24px;
        }

        .help-topics {
            display: grid;
            grid-template-columns: minmax(0, 1fr);
            gap: 20px;
            min-width: 0;
        }

        /* Room for the topics at the side: they stay in view while the text scrolls */
        @media (min-width: 1200px) {
            .help {
                display: grid;
                grid-template-columns: 220px minmax(0, 1fr);
                align-items: start;
                gap: 20px 40px;
            }

            .help .page-header,
            .help .help-search {
                grid-column: 1 / -1;
            }

            .help .help-search {
                width: 480px;
            }

            .help .toc {
                position: sticky;
                top: 24px;
                display: grid;
                gap: 2px;
            }

            .help .toc a {
                min-height: 40px;
                border: 0;
                border-radius: 8px;
                font-size: 1rem;
            }

            .help .toc a:hover {
                background: var(--raise);
            }
        }

        .help-search {
            display: flex;
            align-items: center;
            gap: 10px;
            height: 44px;
            max-width: 480px;
            padding: 0 14px;
            border: 1px solid var(--border-color);
            border-radius: 10px;
            background: var(--card-bg);
            color: var(--text-muted);
        }

        .help-search:focus-within {
            border-color: var(--primary-color);
        }

        .help-search input {
            flex: 1;
            min-width: 0;
            border: 0;
            outline: 0;
            background: transparent;
            color: var(--text-primary);
            font-size: 0.875rem;
        }

        .toc {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
        }

        .toc a {
            display: inline-flex;
            align-items: center;
            min-height: 36px;
            padding: 0 14px;
            border: 1px solid var(--field);
            border-radius: 999px;
            color: var(--text-secondary);
            font-size: 0.8125rem;
            font-weight: 500;
        }

        .toc a:hover {
            color: var(--text-primary);
            border-color: var(--ink);
        }

        .help-section {
            scroll-margin-top: 24px;
        }

        .help-section h2 {
            margin: 0 0 12px;
            font-size: 1.25rem;
            letter-spacing: -0.01em;
        }

        .help-section h3 {
            margin: 20px 0 8px;
            font-size: 1rem;
            font-weight: 600;
        }

        .help-section p,
        .help-section li {
            color: var(--text-secondary);
            line-height: 1.65;
        }

        .help-section strong {
            color: var(--text-primary);
        }

        .help-section ul,
        .help-section ol {
            padding-left: 20px;
            margin-bottom: 0;
        }

        .help-section li + li {
            margin-top: 6px;
        }

        .help-section code {
            padding: 1px 6px;
            border-radius: 4px;
            background: var(--card-hover);
            color: var(--ink);
            font-size: 0.8125rem;
        }

        .help-section pre {
            margin: 8px 0 0;
            padding: 14px 16px;
            border: 1px solid var(--border-color);
            border-radius: 10px;
            background: var(--dark-bg);
            color: var(--text-primary);
            font-size: 0.8125rem;
            overflow-x: auto;
        }

        .note {
            margin-top: 16px;
            padding: 12px 16px;
            border-radius: 10px;
            background: var(--raise);
            color: var(--text-secondary);
            font-size: 0.875rem;
        }

        .perm-table td:not(:first-child),
        .perm-table th:not(:first-child) {
            text-align: center;
            width: 110px;
        }

        .yes { color: var(--green); }
        .no { color: var(--red); }
    </style>
</head>
<body>
    <?php echo $isSignedIn ? $navActive : $nav; ?>

    <main class="page help<?php echo $isSignedIn ? '' : ' public-help'; ?>">
        <header class="page-header">
            <div class="titles">
                <p class="page-eyebrow">Help</p>
                <h1>How Investorage works</h1>
            </div>
        </header>

        <label class="help-search">
            <i class="fas fa-search" aria-hidden="true"></i>
            <span class="visually-hidden">Search help</span>
            <input type="search" id="helpSearch" placeholder="Search help, e.g. receive, low stock, CSV">
        </label>

        <nav class="toc" aria-label="Help topics">
            <a href="#start">Getting started</a>
            <a href="#inventory">Inventory</a>
            <a href="#map">Warehouse map</a>
            <a href="#lowstock">Low stock &amp; restocking</a>
            <a href="#incoming">Orders coming in</a>
            <a href="#outgoing">Orders going out</a>
            <a href="#reports">Reports</a>
            <a href="#roles">Roles</a>
            <a href="#team">Team and account</a>
            <a href="#problems">Problems</a>
        </nav>

        <div class="help-topics">
        <section class="panel panel-pad help-section" id="start">
            <h2>Getting started</h2>
            <p>Everyone in a warehouse shares the same stock, orders and history.</p>
            <ul>
                <li><strong>Start a new warehouse:</strong> sign up and choose <em>Start a new warehouse</em>. You become its admin, and you pick a warehouse name and password.</li>
                <li><strong>Join a warehouse:</strong> sign up, choose <em>Join a warehouse</em>, and enter the name and password your admin gives you. An admin decides what you can do.</li>
                <li><strong>Just looking?</strong> <a href="actions/createDemoAccount.php">Try the demo</a>. It opens a sample warehouse with items, orders and an export already in it, and deletes everything when you sign out.</li>
            </ul>
        </section>

        <section class="panel panel-pad help-section" id="inventory">
            <h2>Inventory</h2>
            <p>Everything about your items happens on <a href="searchInventory.php">Inventory</a>.</p>
            <h3>Find an item</h3>
            <ul>
                <li>Type in the search box to match a name, SKU, category or description, or type a spot's name to see what's in it. The list updates as you type.</li>
                <li>Narrow it with the category menu, or click <strong>Running low</strong>. A status menu shows up once your items have different statuses.</li>
                <li>Click a column heading to sort by it; click again to reverse. Under the list you can show 25, 50 or 100 items at a time.</li>
                <li><strong>On the way</strong> under an item's stock is what you've ordered and not received yet.</li>
            </ul>
            <h3>Add, edit and remove</h3>
            <ul>
                <li><strong>Add an item</strong> opens a panel for the name, SKU, category, stock, warning level and selling price, with cost, status and description folded away. Use <strong>Save, add another</strong> to enter several in a row. If the SKU already exists, that item opens instead, so you never get duplicates.</li>
                <li><strong>Edit</strong> on a row opens a panel with the item's selling price, cost, stock (with − and + buttons), warning level and status.</li>
                <li><strong>Adjust</strong> is the quick way to say you took some out or put some in. Enter how many and why; the new count is worked out for you and logged.</li>
                <li>To remove, choose <strong>Remove this item</strong> in the edit panel, or tick several rows and choose <strong>Remove</strong>. You're always asked first, and removals are logged.</li>
                <li><strong>Undo</strong> appears after you adjust, edit or remove. It puts the item back exactly as it was, spots included, and the log shows both. Use it before you leave the page. If someone else has changed the item since, it says so and leaves the item alone.</li>
            </ul>
            <h3>Selling price and cost</h3>
            <p>The <strong>selling price</strong> is yours to set and is never changed by an order. The <strong>cost</strong> is what you pay per unit, and receiving an order updates it. A brand new item starts with its selling price equal to its cost, so check it after the first delivery.</p>
            <h3>Import stock you already have</h3>
            <p><a href="stockImport.php">Import stock</a> puts a CSV file straight into inventory. It needs columns for SKU, Name and Stock; Category, Description, Price, Cost, Warning level, Barcode, Batch and Expires are optional. You choose whether items you already have are left alone or updated. If any row has a problem, nothing is imported and each problem is listed.</p>
            <h3>Count your stock</h3>
            <ol>
                <li>Choose <a href="stockCounts.php">Count your stock</a> under <strong>More</strong>, and pick a rack, a category, the items not counted for the longest, or everything. You can also tick items and choose <strong>Count</strong>.</li>
                <li>Go from spot to spot and enter how many you see. Each number is saved by itself. Or scan: the shelf label says where you are, and each scan of an item counts one.</li>
                <li>You only see what was expected after you've entered your number, so nobody counts towards it. Count again if it's different.</li>
                <li>An admin or manager looks at what is different and chooses <strong>Update the stock</strong>. Spots you didn't count stay as they are.</li>
            </ol>
            <p>Several people can count at the same time, and the warehouse can keep working: what is sent or moved after you counted a spot is still taken into account.</p>
            <h3>Batches and expiry dates</h3>
            <ul>
                <li><strong>When a delivery arrives,</strong> choose <strong>Batch or expiry date</strong> on its line. If it came in more than one batch, add another and say how many are in each. A box label that holds the batch and the date (GS1) fills them in when you scan it.</li>
                <li><strong>For stock you already have,</strong> choose <strong>Edit</strong> in Inventory, then <strong>Batches and expiry dates</strong>.</li>
                <li><strong>What expires first goes out first.</strong> A pick list says which batch to take. Expired stock can't be sent.</li>
                <li><strong>To clear out expired stock,</strong> choose <strong>Adjust</strong> with the reason <strong>Expired</strong>.</li>
                <li><strong>If a batch is recalled,</strong> find its number under <strong>More</strong>, then <a href="batches.php">Batches and expiry dates</a>. You see what is left and which customers got it.</li>
            </ul>
            <p>Items without a batch work as before. The dashboard tells you about anything that expired or will within 30 days.</p>
            <h3>Barcodes and scanning</h3>
            <ul>
                <li><strong>Scan with your phone:</strong> tap <strong>Scan</strong> next to a search box on Inventory, the map, a new order, a delivery or Send stock, and point the camera at the barcode. The first time, your browser asks to use the camera. The picture never leaves your phone.</li>
                <li><strong>A handheld scanner</strong> works too. Click in the same box and scan.</li>
                <li><strong>The maker's barcode</strong> goes in the item's <strong>Barcode</strong> field, when you add or edit it. Without one, the SKU is the barcode.</li>
                <li><strong>Print labels:</strong> tick items and choose <strong>Print labels</strong>, or open a rack on the map and choose <strong>Print shelf labels</strong>. They fit Avery 5160 and 5163 sheets and 2.25 × 1.25 inch label printers.</li>
            </ul>
            <h3>Download</h3>
            <p><strong>More</strong>, then <strong>Download this list</strong> saves whatever you're looking at, every page of it: all items, a search, a category or the low stock view.</p>
        </section>

        <section class="panel panel-pad help-section" id="map">
            <h2>Warehouse map</h2>
            <p>The <a href="warehouseMap.php">map</a> shows your whole site, each building, and each rack from the front, so you can see which shelf something is on.</p>
            <ul>
                <li><strong>Find something:</strong> search for a name, SKU or spot. Every spot it's in lights up, in every building. Shelf 1 is at the bottom.</li>
                <li><strong>Draw the map</strong> (admins and managers): choose <strong>Change the map</strong>, then <strong>Add a rack</strong>, and drag on the floor. Sizes are real, in feet or metres. Set how many bays wide and shelves high each rack is, then use <strong>Add more like this</strong> to fill an aisle.</li>
                <li><strong>Spot names</strong> are made for you: B-2-3 is rack B, bay 2, shelf 3. With more than one building, the building goes in front: MAIN-B-2-3. Admins can rename a spot to match its real label.</li>
                <li><strong>Several buildings</strong> (admins and managers): show <strong>The whole site</strong> while drawing to add a building and drag it to where it stands.</li>
                <li><strong>Zones</strong> name a part of the floor, like Cold store or Aisle 4. Racks standing in one say so.</li>
                <li><strong>Move around the map:</strong> drag to move, scroll or pinch to zoom, and right-drag or use two fingers to turn.</li>
                <li><strong>Put away and move:</strong> new stock waits under <strong>Waiting to be put away</strong>. An item can be in several spots. Type or scan the spot's name to say where it goes. Moving never changes your total stock.</li>
                <li>A rack or shelf can't be removed while it still has stock in it. Move the stock first.</li>
            </ul>
            <p>When stock goes down without a spot being chosen, such as an export, units that weren't put away are used first, then the spots holding the fewest.</p>
        </section>

        <section class="panel panel-pad help-section" id="lowstock">
            <h2>Low stock and restocking</h2>
            <p>Every item has a <strong>warning level</strong>. Its health on the list follows from that:</p>
            <ul>
                <li><span class="pill pill-low">Low</span> stock is at or below the warning level.</li>
                <li><span class="pill pill-watch">Getting low</span> stock is within 10 of the warning level.</li>
                <li><span class="pill pill-ok">Healthy</span> everything else.</li>
            </ul>
            <p><a href="searchInventory.php?stock=low">Running low</a> at the top of your inventory shows just the Low and Getting low items.</p>
            <h3>Reorder</h3>
            <ol>
                <li>Click <strong>Reorder these</strong> on the Running low view, or tick items on any view and choose <strong>Reorder</strong>.</li>
                <li>Each item is suggested enough to bring it up to three times its warning level. Change the amounts, costs and arrival date as needed.</li>
                <li>Leave <strong>Who from?</strong> empty to order each item from its usual supplier. With several suppliers, you get an order for each.</li>
                <li><strong>Create order</strong> adds it to <a href="orderManagement.php">Orders coming in</a>, waiting for delivery.</li>
            </ol>
        </section>

        <section class="panel panel-pad help-section" id="incoming">
            <h2>Orders coming in</h2>
            <p>Stock arriving from suppliers. Find them under <a href="orderManagement.php">Orders › Coming in</a>.</p>
            <h3>Add an order</h3>
            <p>Choose <a href="newOrder.php">Add an order</a> and type a name or SKU, or scan a barcode with a scanner. Pick the item, then set how many you ordered and what one costs. Picking or scanning it again adds one more. Something you haven't had before can be added as a new item.</p>
            <p>Say who it's from by typing the supplier's name. Names you've used before are suggested, and a new one is added to your suppliers.</p>
            <h3>Suppliers</h3>
            <p><a href="contacts.php?kind=supplier">Suppliers</a> keeps each one's phone, email, address and notes, with every order from them, how many came on time, and what you buy from them. Each item remembers who it was last bought from as its usual supplier; you can change that when you edit the item. If you give an email address, an order on its way gets an <strong>Email the supplier</strong> button that writes the order into a new message in your own mail program.</p>
            <h3>Upload an order file</h3>
            <p>On the same page, <a href="orderImport.php">Upload a file instead</a> lets you download the CSV or JSON template, fill one row per product, and upload it. The preview marks any row with a problem and says what's wrong; only the ready rows are imported.</p>
            <p>Columns: <code>SKU</code>, <code>Name</code>, <code>Category</code>, <code>Description</code>, <code>SalesPrice</code> (what you pay per unit on this order), <code>Stock</code> (quantity ordered), <code>LowStockWarning</code>, <code>Status</code>. Optional: <code>OrderID</code>, to use your own order number. Status must be one of In-Stock, Ordered, Backordered, Reserved or Dropped.</p>
            <pre tabindex="0">SKU,Name,Category,Description,SalesPrice,Stock,LowStockWarning,Status
SKU101,Desk Fan,Furniture,Quiet 3-speed fan,24.99,40,8,Ordered
SKU102,USB Cable,Electronics,1m braided cable,6.49,200,30,Ordered</pre>
            <h3>Receive a delivery</h3>
            <ol>
                <li>When the delivery arrives, choose <strong>Check it in</strong>.</li>
                <li>Go down the list. Tap <strong>All arrived</strong> when a line is complete, or enter how many came. Use <strong>Change cost</strong> if you were charged a different price. Each ticket turns green, or says what is short, extra or missing.</li>
                <li>If some of it is missing, say whether it's <strong>coming later</strong> or <strong>not coming</strong>. What arrived is saved as its own received order, with <code>-1</code> after the number, and the rest stays on the way under the same order number.</li>
                <li>Once every line is checked, <strong>Add to stock</strong> puts what arrived in inventory, saves the corrected order and total, and logs every difference.</li>
            </ol>
            <p>Orders still on the way are at the top, the most urgent first. Before one arrives you can change or delete it under <strong>More</strong>, where you can also see what's in it, download it as a spreadsheet, or open a PDF.</p>
        </section>

        <section class="panel panel-pad help-section" id="outgoing">
            <h2>Orders going out</h2>
            <p>Stock sent to another location, under <a href="exportWarehouseView.php">Orders › Going out</a>.</p>
            <ul>
                <li>Admins and managers choose <strong>Send stock</strong>, enter where it's going and how many of each item. You can't send more than you have.</li>
                <li><strong>Make a pick list</strong> when someone still has to collect it. <strong>Send now</strong> when it's already packed; that takes it out of your stock straight away.</li>
                <li>Anyone can view an export and download it as CSV. Deleting is for admins and managers.</li>
                <li>Deleting an export only removes the record. Stock that was sent is not added back.</li>
            </ul>
            <h3>Customers</h3>
            <p>Every place you send stock to is kept under <a href="contacts.php?kind=customer">Customers</a>, with its contact details and everything you've sent there. An address you add also shows on the PDF of what you send them.</p>
            <p>If someone is in the list twice, an admin or manager can open one, choose <strong>Remove, or join with another</strong>, and join them. Removing one keeps its orders.</p>
            <h3>Shopify and QuickBooks</h3>
            <p>Under <a href="connections.php">Orders › Going out › Shopify and QuickBooks</a>, for admins and managers. They work through the files those programs export and import, so no account has to be linked.</p>
            <ul>
                <li><strong>Shopify orders</strong> that still have to go out become pick lists. Upload a new file whenever you like; orders that are already here are skipped. Each one that can't be made says why.</li>
                <li><strong>Shopify stock:</strong> upload its inventory file and get it back with your numbers, matched by SKU.</li>
                <li><strong>QuickBooks Online:</strong> download what you sent as invoices and what you received as bills. QuickBooks takes 100 at a time, so a busy period comes in parts. It can't import invoices when its sales tax is turned on.</li>
            </ul>
            <h3>Collect with a pick list</h3>
            <ol>
                <li>Open it under <strong>To collect</strong>. Staff can do this too. It shows the next spot, how many to take, and the shortest way there on the map, round the racks.</li>
                <li>Take the items and choose <strong>Got all</strong>. You can scan the item or the shelf first to check it's the right one.</li>
                <li>If there are too few, choose <strong>There aren't enough here</strong> and say how many you found. If there are more on another shelf, that one is added to your walk.</li>
                <li>At the end, <strong>Send</strong> takes what you collected out of your stock, from the spots you took it from.</li>
            </ol>
            <p>What's on a pick list is spoken for: it stays in your stock until it's sent, but nobody can send it somewhere else. The walk starts and ends at your packing table or loading dock, if you've drawn one as an open space on the map. You can also print the list.</p>
        </section>

        <section class="panel panel-pad help-section" id="reports">
            <h2>Reports</h2>
            <p><a href="inventoryReport.php">Reports</a> (admins, managers and viewers) show:</p>
            <ul>
                <li><strong>Right now:</strong> products, units on hand, inventory value and low stock count.</li>
                <li><strong>In this period:</strong> incoming and outgoing orders, and every change from the activity log. Pick a period, or <strong>Custom</strong> for exact dates.</li>
                <li><strong>Current stock:</strong> every item, lowest stock first.</li>
            </ul>
            <p><strong>Download PDF</strong> creates the same report for the period you picked.</p>
            <h3>The activity log</h3>
            <p>Every change is recorded with who made it and when: <span class="pill pill-ok">Add</span> <span class="pill pill-info">Update</span> <span class="pill pill-low">Removed</span> <span class="pill pill-watch">Import</span> (one line per item received, including shortfalls and price changes) and <span class="pill pill-info">Export</span>.</p>
        </section>

        <section class="panel help-section" id="roles">
            <div class="panel-pad" style="padding-bottom: 8px"><h2>Roles</h2><p>An admin chooses who can do what under <a href="team.php">Account › Team</a>. A change counts straight away.</p></div>
            <div class="table-wrap" tabindex="0">
                <table class="data-table perm-table" style="min-width: 760px">
                    <thead><tr><th>What you can do</th><th>Admin</th><th>Manager</th><th>Staff</th><th>Floor</th><th>Viewer</th></tr></thead>
                    <tbody>
                        <tr><td>Look at stock, the map and orders</td><td class="yes">Yes</td><td class="yes">Yes</td><td class="yes">Yes</td><td class="yes">Yes</td><td class="yes">Yes</td></tr>
                        <tr><td>Receive, put away, adjust, collect and count</td><td class="yes">Yes</td><td class="yes">Yes</td><td class="yes">Yes</td><td class="yes">Yes</td><td class="no">No</td></tr>
                        <tr><td>Add, change and remove items</td><td class="yes">Yes</td><td class="yes">Yes</td><td class="yes">Yes</td><td class="no">No</td><td class="no">No</td></tr>
                        <tr><td>Place, change and delete incoming orders</td><td class="yes">Any</td><td class="yes">Any</td><td class="yes">Their own</td><td class="no">No</td><td class="no">No</td></tr>
                        <tr><td>Open incoming orders</td><td class="yes">Any</td><td class="yes">Any</td><td class="yes">Their own</td><td class="yes">Their own</td><td class="yes">Any</td></tr>
                        <tr><td>Change suppliers and customers</td><td class="yes">Yes</td><td class="yes">Yes</td><td class="yes">Yes</td><td class="no">No</td><td class="no">No</td></tr>
                        <tr><td>Send stock, cancel pick lists, delete what was sent</td><td class="yes">Yes</td><td class="yes">Yes</td><td class="no">No</td><td class="no">No</td><td class="no">No</td></tr>
                        <tr><td>Finish a count, remove or join suppliers and customers</td><td class="yes">Yes</td><td class="yes">Yes</td><td class="no">No</td><td class="no">No</td><td class="no">No</td></tr>
                        <tr><td>Draw the map</td><td class="yes">Yes</td><td class="yes">Yes</td><td class="no">No</td><td class="no">No</td><td class="no">No</td></tr>
                        <tr><td>Reports and PDFs of what was sent</td><td class="yes">Yes</td><td class="yes">Yes</td><td class="no">No</td><td class="no">No</td><td class="yes">Yes</td></tr>
                        <tr><td>The team, their roles and passwords</td><td class="yes">Yes</td><td class="no">No</td><td class="no">No</td><td class="no">No</td><td class="no">No</td></tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="panel panel-pad help-section" id="team">
            <h2>Team and account</h2>
            <p>Under <a href="account.php">Account</a> you change your own name, email and password. A new password signs you out everywhere else.</p>
            <p><strong>Make a recovery code</strong> there too, above all if you're the only admin. It lets you choose a new password if you forget yours. It's shown once and works once.</p>
            <h3>Backups</h3>
            <p>Under <a href="backup.php">Account › Backups</a> an admin downloads everything in the warehouse as one file, or puts such a file back. Putting one back replaces what is there now; the team stays as it is. The dashboard reminds you every 30 days. Keep the file private, because it holds your customers' details.</p>
            <p>Admins also have <strong>Team</strong> there:</p>
            <ul>
                <li><strong>Add someone</strong> by sending them the link and the warehouse password. You choose the role new people start with.</li>
                <li><strong>Change a role</strong> next to the person's name.</li>
                <li><strong>Forgot their password</strong>, under More, gives them a new one that you pass on. It's shown once.</li>
                <li><strong>Remove from the team</strong> stops them logging in. Their orders and changes stay, and you can let them back in.</li>
            </ul>
        </section>

        <section class="panel panel-pad help-section" id="problems">
            <h2>Problems</h2>
            <ul>
                <li><strong>"This form expired":</strong> the page was open too long or in another session. Refresh the page and try again. This protects your account from other websites submitting forms for you.</li>
                <li><strong>An import row says something is missing:</strong> check the column names match the template exactly, including capitals. Commas inside a value split it into two columns, so leave them out of names and descriptions, or use the JSON template.</li>
                <li><strong>Can't log in:</strong> check the email you signed up with. Each email can have one account.</li>
                <li><strong>Forgot your password:</strong> ask an admin for a new one, or use your recovery code under <a href="forgot.php">Forgot your password?</a></li>
                <li><strong>A button from this page is missing:</strong> your role doesn't include it. See Roles above, and ask an admin.</li>
                <li><strong>The demo is empty after signing out:</strong> demo data is deleted when you sign out. <a href="actions/createDemoAccount.php">Start a new demo</a>.</li>
            </ul>
        </section>

        <div class="empty-state panel" id="noResults" hidden>
            <h2>Nothing matches that search</h2>
            <p>Try another word, or pick a topic above.</p>
        </div>
        </div>
    </main>

    <?php echo $footer; ?>

    <script>
    document.addEventListener('DOMContentLoaded', function () {
        const sections = Array.from(document.querySelectorAll('.help-section'));
        const noResults = document.getElementById('noResults');
        document.getElementById('helpSearch').addEventListener('input', function () {
            const words = this.value.trim().toLowerCase().split(/\s+/).filter(Boolean);
            let shown = 0;
            sections.forEach(function (section) {
                const text = section.textContent.toLowerCase();
                const match = words.every(function (w) { return text.includes(w); });
                section.hidden = !match;
                if (match) shown++;
            });
            noResults.hidden = shown > 0;
        });
    });
    </script>
</body>
</html>
