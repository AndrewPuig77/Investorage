<?php
require_once __DIR__ . '/includes/bootstrap.php';
include 'includes/indexElements.php';
echo $license;
?>
<html lang="en">
<head>
  <?php echo $head; ?>
  <meta name="description" content="Investorage is a free inventory manager for small warehouses: see how many you have, which shelf they're on and what to reorder. Import orders, print reports and see who changed what.">
  <title>Investorage | Inventory management for small warehouses</title>
  <link rel="stylesheet" href="<?php echo asset('css/home.css'); ?>">
</head>
<body class="new">
<div class="band"><?php echo $nav; ?></div>
<main>
<div class="band"><section class="hero">
  <div>
    <h1>Know what's on every shelf. <span>Before you run out.</span></h1>
    <p>Free stock tracking for small warehouses. See how many you have, where they are, and what to reorder.</p>
    <div class="btns"><a class="btn btn-primary btn-lg" href="actions/createDemoAccount.php">Try the demo</a><a class="btn btn-secondary btn-lg" href="logInSignUp.php">Create an account</a></div>
    <p>The demo opens a sample warehouse straight away. No sign-up needed.</p>
  </div>
  <div class="hero-art"><canvas class="detail" data-object="box" aria-hidden="true"></canvas></div>
</section></div>

<section class="sample"><div class="sheet">
  <div class="sample-top"><h2>A sample warehouse</h2><input class="form-control" type="search" id="q" aria-label="Find an item" placeholder="Find an item" autocomplete="off"></div>
  <table class="data-table"><thead class="visually-hidden"><tr><th>Item</th><th>Spot</th><th>Level</th><th>In stock</th></tr></thead><tbody id="rows"></tbody></table>
</div></section>

<section class="dark" id="map"><div class="wrap">
  <div><h2>Ask where something is</h2><p>Draw your racks once and the map builds itself. Search for an item and it lights up on the right shelf.</p><div class="btns" id="asks"></div><output id="where"></output></div>
  <div class="live"><canvas id="live" data-fit="1" aria-hidden="true"></canvas><div id="tag" aria-hidden="true"></div></div>
</div></section>

<div class="wrap">
<section class="try">
  <div class="tile">
    <div class="tile-top"><div><h2>Count a delivery in</h2><p>10 printers were ordered. How many came?</p></div><div><canvas class="detail" data-object="forklift" id="fork" aria-hidden="true"></canvas></div></div>
    <div class="sheet">
      <div class="split"><b>Printer Laser Color</b><span class="pill pill-ok" id="cState">All here</span></div>
      <div class="split"><div class="stepper"><button type="button" data-c="-1" aria-label="One less printer">&minus;</button><input type="number" id="c" min="0" value="10" aria-label="Printers that came"><button type="button" data-c="1" aria-label="One more printer">+</button></div><button type="button" class="btn btn-sm" id="cAdd">Add to stock</button></div>
      <p class="muted" id="cSay" role="status">Only what came is added to your stock.</p>
    </div>
  </div>
  <div class="tile">
    <div class="tile-top"><div><h2>Know before you run out</h2><p>This one warns you at 5.</p></div><div><canvas class="detail" data-object="shelf" id="shelf" aria-hidden="true"></canvas></div></div>
    <div class="sheet"><div class="split"><b>Webcam 1080p</b><span id="wState" role="status"></span></div><div class="split"><span class="big" id="w">7</span><button type="button" class="btn btn-secondary btn-sm" id="wTake">Take one out</button></div></div>
  </div>
</section>

<section class="steps"><h2>Three steps to set up</h2><ol>
  <li><h3>Name your warehouse</h3><p>Pick the password your team will use to join it.</p></li>
  <li><h3>Bring in your stock</h3><p>Import the spreadsheet you already have, or add items by hand.</p></li>
  <li><h3>Draw your racks</h3><p>Set the bays and shelves, then put your stock away.</p></li>
</ol></section>

<section class="pairs more"><div><h2>Orders and reports are in here too</h2></div><dl>
  <div><dt>What you order</dt><dd>Type it in, or read it from your supplier's file. When it arrives, count it in and your stock goes up.</dd></div>
  <div><dt>Stock you send out</dt><dd>Send items to another site. The units come off your stock and the shipment stays on record.</dd></div>
  <div><dt>Reports</dt><dd>See your stock value and what came in or went out between any two dates. Download it as a PDF.</dd></div>
</dl></section>

<section class="pairs team"><div><h2>Everyone sees the same stock</h2><p>Your team joins with the warehouse password. Every change is saved with who made it and when.</p></div>
  <div class="sheet"><table class="data-table"><thead><tr><th>What you can do</th><th>Admin</th><th>Staff</th></tr></thead><tbody>
    <tr><td>Find items and use the map</td><td>Yes</td><td>Yes</td></tr><tr><td>Adjust stock and put it away</td><td>Yes</td><td>Yes</td></tr><tr><td>Draw the racks</td><td>Yes</td><td class="muted">No</td></tr><tr><td>Send stock to another site</td><td>Yes</td><td class="muted">No</td></tr><tr><td>See reports</td><td>Yes</td><td class="muted">No</td></tr>
  </tbody></table></div>
</section>

<section class="pairs"><div><h2>Before you start</h2></div><div>
  <details open><summary>What does it cost?</summary><p>Nothing. There are no subscriptions and no card to enter.</p></details>
  <details><summary>I already have a spreadsheet. Can I use it?</summary><p>Yes, from Excel or any other program. Every row is checked first, and nothing changes until you say so.</p></details>
  <details><summary>Does it work on a phone?</summary><p>Yes, in the phone's browser. There's nothing to install, so you can count and put stock away while standing at the shelf.</p></details>
  <details><summary>Do I need special labels or scanners?</summary><p>No. Search by name, item code or spot. If you like, print labels here and scan them with a phone.</p></details>
</div></section>
</div>

<section class="last band"><div class="wrap"><h2>Have a look around first</h2><div class="btns"><a class="btn btn-primary btn-lg" href="actions/createDemoAccount.php">Try the demo</a><a class="btn btn-secondary btn-lg" href="logInSignUp.php">Create an account</a></div></div></section>
</main>
<?php echo $footer, $scripts3d; ?>
<script src="<?php echo asset('js/rackmodel.js'); ?>"></script>
<script src="<?php echo asset('js/home.js'); ?>"></script>
</body>
</html>
