# Investorage

Warehouse software for small teams: what you have, where it is, what is coming, and what goes out. It runs in the browser, on a phone or a computer, on ordinary PHP hosting.

**[Open a demo warehouse](https://investorage.infinityfree.me/actions/createDemoAccount.php)** (sample data, no sign-up) · [Home page](https://investorage.infinityfree.me/)

[![PHP](https://img.shields.io/badge/PHP-8%2B-777BB4?style=flat-square&logo=php)](https://php.net)
[![MySQL](https://img.shields.io/badge/MySQL-8.0%2B-4479A1?style=flat-square&logo=mysql)](https://mysql.com)
[![Bootstrap](https://img.shields.io/badge/Bootstrap-5.3-7952B3?style=flat-square&logo=bootstrap)](https://getbootstrap.com)
[![JavaScript](https://img.shields.io/badge/JavaScript-Vanilla-F7DF1E?style=flat-square&logo=javascript)](https://developer.mozilla.org/en-US/docs/Web/JavaScript)
[![License](https://img.shields.io/badge/License-MIT-green?style=flat-square)](LICENSE)

## What it does

**Stock**
- Search, filter and sort a large inventory, with a page for each item: photos, where it is, how fast it goes, and its whole history
- Import any Excel or CSV file. It works out the columns, shows what is wrong before saving, and can take the import back
- Change many items at once, and undo
- Batches and expiry dates: what expires first goes out first, and a recall shows who got it
- Counting spot by spot while the warehouse keeps working

**A map of the real building**
- Several buildings in 3D, with racks of any size, open areas and zones
- Find an item and its shelf lights up. Color the shelves by stock, by empty room, or by how often people walk there

**Orders**
- Type or scan an order, read it from the supplier's file, or repeat an earlier one
- Check a delivery in line by line, in parts if some is missing
- Pick lists with the shortest route, several orders in one walk, and a packing check by scanner
- Returns with photos, regular orders, late deliveries, suppliers and customers
- Order amounts suggested from what really sells and how long each supplier takes
- Files for Shopify and QuickBooks

**The team**
- Admin, manager, staff, floor and viewer, with new people let in by an admin
- Jobs given to people, a log of who did what, and a page about the week
- Search anything with `/`, or find an item by taking a photo of it, and keyboard shortcuts
- The whole app in English or Spanish

## How it is built

Plain PHP 8 and MySQL 8, without a framework or a build step. The pages use Bootstrap, a little JavaScript, and Three.js for the 3D. Everything is served from the site itself.

```
public/                 the website: upload the contents of this folder
  *.php                 pages you open in the browser
  actions/              form handlers: change data, then go back to a page
  includes/             shared code
    bootstrap.php       sessions, form protection, headers, time zones
    access.php          which role can open or do what
    config.example.php  copy to config.php and fill in the database login
  assets/               styles, scripts and pictures
  lib/                  other people's code: Bootstrap, FPDF, the font, the barcode reader, the photo model
schema.sql              makes all tables
migrations/             changes for a database that exists already, oldest first
tests/pages.sh          opens every page of a running copy and looks for errors
```

### Security

- Passwords are hashed. Two-step login is optional, and guessing is slowed down after a few tries
- Every query is a prepared statement and only reads the user's own warehouse
- Every form has a token, and a strict content policy allows only the site's own files
- The database login stays in `config.php`, which Git ignores

### Times

The database keeps every time in UTC. Pages show it in the visitor's own time zone (`timeHere()` in `bootstrap.php`).

## Set it up
1. Create a MySQL database and import `schema.sql` into it (phpMyAdmin → Import).
2. In `public/includes/`, copy `config.example.php` to `config.php` and fill in your database host, user, password and name. `config.php` is in `.gitignore`, so it is never committed.
3. Upload the **contents** of `public/` to your host's web root (e.g. `htdocs`), or point XAMPP at it locally.
   Updating an existing site? Run any new files in `migrations/` on your database first.
4. Open `index.php` and choose the demo to fill a sample warehouse.

## Automatic uploads
GitHub checks every pull request, and can upload the site to InfinityFree after each merge into `main` (`.github/workflows/site.yml`). It never replaces `config.php` and never deletes files on the server. To turn it on, in the repository's **Settings → Secrets and variables → Actions**:
1. Under **Secrets**, add `FTP_USERNAME` and `FTP_PASSWORD` from your InfinityFree account.
2. Back up the live database and run any files in `migrations/` it doesn't have yet, in order.
3. Under **Variables**, add `LIVE_DATABASE` with the name of the last one you ran, e.g. `2026-12-29-add-warehouse-tools.sql`.
4. Upload the first time from **Actions → Site → Run workflow**.

When a merge brings a new file in `migrations/`, the upload stops until you have run it on the live database and updated `LIVE_DATABASE`.

## License

[MIT](LICENSE)
