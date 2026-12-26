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
    <link rel="stylesheet" href="<?php echo asset('css/help.css'); ?>">
</head>
<body class="new">
    <?php echo $isSignedIn ? $navActive : $nav; ?>

    <main class="page help">
      <header class="page-header"><div class="titles"><h1>How Investorage works</h1></div></header>
      <div class="find-help"><label class="visually-hidden" for="helpSearch">Search help</label><input class="form-control" type="search" id="helpSearch" autocomplete="off" placeholder="Search help, such as returns or labels"></div>
<?php if (language() === 'es'): include 'includes/helpText.es.php'; else: ?>
      <nav class="toc" aria-label="Help topics"><a href="#start">Getting started</a><a href="#find">Find anything</a><a href="#day">Your jobs</a><a href="#inventory">Inventory</a><a href="#map">Warehouse map</a><a href="#lowstock">Running low</a><a href="#incoming">Orders coming in</a><a href="#outgoing">Orders going out</a><a href="#reports">Reports</a><a href="#roles">Roles</a><a href="#team">Team and account</a><a href="#problems">Problems</a></nav>

      <div class="topics">
      <section class="topic" id="start">
        <h2>Getting started</h2>
        <p>Everyone in a warehouse shares the same stock, orders and history.</p>
        <ul>
          <li><b>Start a warehouse:</b> sign up and choose <b>Start a new warehouse</b>. You become its admin and pick a name and password for it.</li>
          <li><b>Join one:</b> sign up, choose <b>Join a warehouse</b>, and enter the name and password your admin gave you. An admin then lets you in.</li>
          <li><b>Bring your stock:</b> <a href="stockImport.php">import a spreadsheet</a> from any program. Your shelves can be drawn from it.</li>
          <li><b>Just looking?</b> <a href="actions/createDemoAccount.php">Try the demo</a>. It opens a sample warehouse and deletes it when you sign out.</li>
        </ul>
      </section>

      <section class="topic" id="find">
        <h2>Find anything</h2>
        <p>Press <b>/</b> on any page, or choose <b>Search</b> in the menu. Type a name, SKU, order number, supplier, customer or shelf, or the page you want.</p>
        <p>No label on it? Choose <b>Find by photo</b> there and take a photo of the item. It finds items that have a photo on their page, so add one to each item you often mix up.</p>
        <p>There are more keyboard shortcuts, such as <b>G</b> then <b>I</b> for Inventory.<?php if ($isSignedIn): ?> <button type="button" class="btn-row" data-keys>See them all</button><?php endif; ?></p>
      </section>

      <section class="topic" id="day">
        <h2>Your jobs</h2>
        <p><a href="work.php">Your jobs</a> lists what has to be done now: deliveries to check in, stock to put away, orders to collect and pack, and shelves to count.</p>
        <ul>
          <li><b>Scan an item</b> at the top to move it, count it or change it.</li>
          <li><b>Give a job to someone:</b> choose their name on it. It moves to the top of their list.</li>
          <li><b>Collect several orders in one walk:</b> tick them and collect them together. Each shelf says how many go to which order.</li>
          <li><b>Pack:</b> scan each thing as it goes in the box. It warns you when something doesn't belong in the order.</li>
          <li><b>Put stock away:</b> each item comes with a shelf that suits it. Take it or choose another.</li>
        </ul>
      </section>

      <section class="topic" id="inventory">
        <h2>Inventory</h2>
        <p>Your items are on <a href="searchInventory.php">Inventory</a>. Choose an item's name to see its photos, where it is, how fast it goes and everything that happened to it.</p>
        <h3>Find an item</h3>
        <ul>
          <li>Type a name, SKU, category or shelf. The list changes as you type.</li>
          <li>Narrow it by category, status or supplier, or choose <b>Running low</b>. <b>Save this search</b> keeps it one click away.</li>
          <li>Choose a column's heading to sort by it.</li>
        </ul>
        <h3>Add, edit and remove</h3>
        <ul>
          <li><b>Add an item</b> asks for a name, SKU, stock and price. If the SKU exists already, that item opens instead.</li>
          <li><b>Adjust</b> is for when you took some out or put some in. Say how many and why.</li>
          <li><b>Change many at once:</b> tick items, then choose <b>Change</b> to set their category, supplier, price or warning level.</li>
          <li><b>Undo</b> shows after you change something and puts it back as it was. If someone changed the item since, it's left alone.</li>
        </ul>
        <h3>Selling price and cost</h3>
        <p>You set the <b>selling price</b>, and an order never changes it. The <b>cost</b> is what you pay for one, and receiving an order updates it. A new item starts with a selling price equal to its cost, so check it after the first delivery.</p>
        <h3>Import a spreadsheet</h3>
        <p><a href="stockImport.php">Import stock</a> reads an Excel or CSV file from any program. The names of your columns don't matter. You see what each column is taken for, fix what is wrong, and only then save. A whole import can be taken back later.</p>
        <h3>Count your stock</h3>
        <ol>
          <li>Open <a href="stockCounts.php">Count your stock</a> and pick a rack, a category, or the items not counted for the longest.</li>
          <li>Go from spot to spot and enter how many you see, or scan them one by one.</li>
          <li>An admin or manager looks at what is different and chooses <b>Update the stock</b>.</li>
        </ol>
        <p>You see what was expected only after your own number. Several people can count at once while the warehouse keeps working. An admin can also have a few items counted regularly.</p>
        <h3>Batches and expiry dates</h3>
        <ul>
          <li>Add them when a delivery arrives, or when you edit an item.</li>
          <li>What expires first goes out first, and expired stock can't be sent.</li>
          <li>If a batch is recalled, find its number under <a href="batches.php">Batches and expiry dates</a>. You see what is left and which customers got it.</li>
        </ul>
        <h3>Barcodes and labels</h3>
        <ul>
          <li>Choose <b>Scan</b> next to a search box to use your camera. The picture stays on your phone. A handheld scanner works in the same box.</li>
          <li>The maker's barcode goes in the item's <b>Barcode</b> field. Without one, the SKU is the barcode.</li>
          <li>Tick items and choose <b>Print labels</b>, or open a rack on the map for shelf labels. They fit Avery sheets and label printers.</li>
        </ul>
      </section>

      <section class="topic" id="map">
        <h2>Warehouse map</h2>
        <p>The <a href="warehouseMap.php">map</a> shows your site, each building, and each rack from the front.</p>
        <ul>
          <li><b>Search</b> for an item or spot and every place it's in lights up.</li>
          <li><b>Empty</b> shows where there is room. <b>Busy</b> shows which shelves people walk to the most, so you can move what sells closer.</li>
          <li><b>Draw it</b> (admins and managers): choose <b>Change the map</b>, then <b>Add a rack</b>, and drag on the floor. <b>Add more like this</b> fills an aisle.</li>
          <li><b>Spots name themselves:</b> B-2-3 is rack B, bay 2, shelf 3, counted from the bottom.</li>
          <li><b>Move around</b> by dragging. Scroll or pinch to zoom, and right-drag or use two fingers to turn.</li>
          <li>A rack can't be removed while it has stock in it.</li>
        </ul>
        <p>When stock goes down without a spot being chosen, units that weren't put away go first, then the spots with the fewest.</p>
      </section>

      <section class="topic" id="lowstock">
        <h2>Running low</h2>
        <p>Every item has a <b>warning level</b>. At or below it, the item is <span class="pill pill-low">Low</span>. Within 10 of it, it's <span class="pill pill-watch">Getting low</span>.</p>
        <ol>
          <li>Open <a href="searchInventory.php?stock=low">Running low</a> and choose <b>Reorder these</b>, or tick the items you want.</li>
          <li>The amounts come from how fast each item goes and how long its supplier takes. Change them if you like.</li>
          <li>Leave <b>Who from?</b> empty to order each item from its usual supplier. Each supplier gets an order.</li>
        </ol>
      </section>

      <section class="topic" id="incoming">
        <h2>Orders coming in</h2>
        <h3>Add an order</h3>
        <ul>
          <li><a href="newOrder.php">Add an order</a>, then type or scan each item and say how many. Something new can be added there too.</li>
          <li><b>Read it from a file</b> takes the lines from your supplier's Excel or CSV file. Check them, then save.</li>
          <li><b>Order the same again</b> on an order you placed before starts a new one with the same items. <a href="regular.php">Regular orders</a> remind you when it's time.</li>
          <li>You're told when something on it is already on its way.</li>
        </ul>
        <h3>Receive a delivery</h3>
        <ol>
          <li>Choose <b>Check it in</b> when it arrives.</li>
          <li>Choose <b>All arrived</b> on each line, or enter how many came. You can change a cost, and add photos of damage.</li>
          <li>If some is missing, say whether it's <b>coming later</b> or <b>not coming</b>. What comes later stays on the way.</li>
          <li><b>Add to stock</b> puts what arrived in your inventory. Then print labels or put it away.</li>
        </ol>
        <h3>Suppliers</h3>
        <p><a href="contacts.php?kind=supplier">Suppliers</a> keeps their details, their orders and how often they're on time. When an order is late, its page has a message to them ready to send.</p>
      </section>

      <section class="topic" id="outgoing">
        <h2>Orders going out</h2>
        <ul>
          <li>Admins and managers choose <b>Send stock</b> under <a href="exportWarehouseView.php">Orders</a>, and say where to and how many.</li>
          <li><b>Make a pick list</b> when someone still has to collect it. <b>Send now</b> takes it out of your stock at once.</li>
          <li>What is on a pick list stays in your stock until it's sent, but nobody can send it somewhere else.</li>
          <li>Deleting what was sent only removes the record. The stock isn't added back.</li>
        </ul>
        <h3>Collect with a pick list</h3>
        <ol>
          <li>It shows the next shelf, how many to take, and the shortest way there on the map.</li>
          <li>Choose <b>Got all</b>, or <b>There aren't enough here</b> and say how many you found.</li>
          <li><b>Send</b> at the end takes what you collected out of your stock.</li>
        </ol>
        <h3>Returns</h3>
        <p>Open the order, or <a href="returns.php">Returns</a>, and choose <b>Something came back</b>. Say why, add photos, and choose whether it goes back in stock or is damaged.</p>
        <h3>Customers</h3>
        <p><a href="contacts.php?kind=customer">Customers</a> keeps every place you send to. If someone is in it twice, open one and choose <b>Remove, or join with another</b>.</p>
        <h3>Shopify and QuickBooks</h3>
        <p><a href="connections.php">Shopify and QuickBooks</a> work through the files those programs export and import, so no account is linked. Shopify orders become pick lists, your stock goes back to Shopify, and what you sent and received goes to QuickBooks as invoices and bills.</p>
      </section>

      <section class="topic" id="reports">
        <h2>Reports</h2>
        <ul>
          <li><a href="activeHome.php">The dashboard</a> has what needs doing today.</li>
          <li><a href="week.php">Your week</a> shows what to order now, what went out most, late deliveries and what isn't selling.</li>
          <li><a href="inventoryReport.php">Reports</a> shows what you have, and what came in, went out and changed in any period. <b>Download PDF</b> saves the same.</li>
          <li><a href="activity.php">Who did what</a> (admins) shows changes to people, orders, contacts, the map and backups.</li>
        </ul>
        <p>Dates and times are shown in your own time zone.</p>
      </section>

      <section class="topic" id="roles">
        <h2>Roles</h2>
        <p>An admin chooses who can do what under <a href="team.php">Team</a>. A change counts straight away.</p>
        <div class="sheet table-wrap" tabindex="0" role="group" aria-label="What each role can do">
                <table class="data-table perm-table">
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

      <section class="topic" id="team">
        <h2>Team and account</h2>
        <ul>
          <li><b>Add someone</b> (admins): send them the link and the warehouse password from <a href="team.php">Team</a>. When they've signed up, choose their role and let them in.</li>
          <li><b>Forgot their password</b> on the team page gives someone a new one. It's shown once.</li>
          <li><b>Remove from the team</b> stops them logging in. Their work stays, and you can let them back.</li>
          <li><b>Two-step login</b> under <a href="account.php">Account</a> asks for a code from an app on your phone as well as your password.</li>
          <li><b>A recovery code</b> lets you back in if you forget your password. Make one, above all if you're the only admin.</li>
          <li><b>Backups</b> (admins): <a href="backup.php">download everything</a> as one file, or put it back. Keep it private, because it has your customers' details.</li>
          <li><b>Language:</b> choose English or Spanish under <a href="account.php#language">Account</a>.</li>
        </ul>
      </section>

      <section class="topic" id="problems">
        <h2>Problems</h2>
        <ul>
          <li><b>"This form expired":</b> the page was open too long. Refresh it and try again.</li>
          <li><b>"Too many tries":</b> logging in went wrong too often. Wait for the time it says, then try again.</li>
          <li><b>Forgot your password:</b> ask an admin for a new one, or <a href="forgot.php">use your recovery code</a>.</li>
          <li><b>"Waiting for an admin":</b> someone in your warehouse still has to let you in.</li>
          <li><b>A button from this page is missing:</b> your role doesn't include it. See Roles above.</li>
          <li><b>An Excel file won't open:</b> take its password off, or save it as CSV and use that.</li>
          <li><b>The demo is empty:</b> it was deleted when you signed out. <a href="actions/createDemoAccount.php">Start a new one</a>.</li>
        </ul>
      </section>

<?php endif; ?>
      <div class="empty-state sheet" id="noResults" role="status" hidden><h2>Nothing matches that</h2><p>Try another word.</p></div>
      </div>
    </main>

    <?php echo $footer; ?>

    <script>
    document.addEventListener('DOMContentLoaded', function () {
        const sections = Array.from(document.querySelectorAll('.topic'));
        const noResults = document.getElementById('noResults');
        document.getElementById('helpSearch').addEventListener('input', function () {
            const words = this.value.trim().toLowerCase().split(/\s+/).filter(Boolean);
            let shown = 0;
            sections.forEach(function (section) {
                const text = section.textContent.toLowerCase();
                const match = words.every(function (w) { return text.includes(w); });
                section.hidden = !match;
                document.querySelector('.toc a[href="#' + section.id + '"]').hidden = !match;
                if (match) shown++;
            });
            noResults.hidden = shown > 0;
        });
    });
    </script>
</body>
</html>
