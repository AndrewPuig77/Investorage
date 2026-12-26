#  Investorage
**Modern Full-Stack Inventory Management System**

A comprehensive web-based inventory management platform designed for small-to-medium enterprises, featuring real-time tracking, intelligent analytics, and seamless team collaboration.

**🔗 Live demo:** [Open a demo warehouse](https://investorage.infinityfree.me/actions/createDemoAccount.php) (sample data, no sign-up) · [Home page](https://investorage.infinityfree.me/)

[![PHP](https://img.shields.io/badge/PHP-8%2B-777BB4?style=flat-square&logo=php)](https://php.net)
[![MySQL](https://img.shields.io/badge/MySQL-8.0%2B-4479A1?style=flat-square&logo=mysql)](https://mysql.com)
[![HTML5](https://img.shields.io/badge/HTML5-Latest-E34F26?style=flat-square&logo=html5)](https://developer.mozilla.org/en-US/docs/Web/HTML)
[![CSS3](https://img.shields.io/badge/CSS3-Latest-1572B6?style=flat-square&logo=css3)](https://developer.mozilla.org/en-US/docs/Web/CSS)
[![Bootstrap](https://img.shields.io/badge/Bootstrap-5.3-7952B3?style=flat-square&logo=bootstrap)](https://getbootstrap.com)
[![JavaScript](https://img.shields.io/badge/JavaScript-Vanilla-F7DF1E?style=flat-square&logo=javascript)](https://developer.mozilla.org/en-US/docs/Web/JavaScript)
[![Git](https://img.shields.io/badge/Git-Version%20Control-F05032?style=flat-square&logo=git)](https://git-scm.com)
[![License](https://img.shields.io/badge/License-MIT-green?style=flat-square)](LICENSE)

---

##  Key Features

###  **Advanced Authentication & Security**
- **Role-Based Access Control (RBAC)** - Admin, Manager, Staff, Floor and Viewer
- **Recovery codes and backups** - Reset a forgotten password without email, and download or restore the whole warehouse
- **Warehouse Group Management** - Multi-tenant architecture for team collaboration
- **Session Security** - Automatic timeouts and CSRF protection
- **Demo Account System** - Try the platform with pre-loaded sample data

###  **Smart Inventory Management**
- **Real-Time Dashboard** - Modern analytics with interactive charts and KPIs
- **Intelligent Low-Stock Alerts** - Customizable thresholds with visual indicators
- **Advanced Search & Filtering** - Multi-criteria search with pagination and sorting
- **Bulk Operations** - Select and manage multiple items simultaneously
- **Stock Level Indicators** - Visual progress bars and color-coded status badges

###  **Warehouse Map**
- **Your real site in 3D** - Several buildings, racks of any size, open areas and named zones
- **Find anything** - Search by name, SKU or spot, and its shelf lights up in whichever building it's in
- **Draw it once** - Real sizes in feet or metres, and whole rows of racks added at once

###  **Order Processing & Workflow**
- **Multi-Format Import** - Support for CSV, JSON, and Excel files
- **Smart Validation** - Real-time error detection with detailed feedback
- **Order Confirmation System** - Pending → Confirmed workflow with inventory sync
- **Export Management** - Track shipments to different locations
- **Duplicate Detection** - Prevent accidental duplicate entries
- **Pick lists and stock counts** - A walking route on the 3D map, and counting spot by spot while work goes on
- **Barcodes** - Scan with a phone or handheld scanner, and print labels
- **Batches and expiry dates** - What expires first goes out first, and recalls can be traced
- **Suppliers and customers** - Kept with their orders
- **Shopify and QuickBooks files** - Orders in as pick lists, stock, invoices and bills out

###  **Comprehensive Reporting**
- **Interactive Analytics Dashboard** - Real-time metrics and trends
- **Customizable Date Ranges** - Filter reports by specific time periods
- **PDF Export** - Professional reports for stakeholders
- **Activity Logging** - Complete audit trail of all inventory changes
- **Low Stock Reports** - Proactive inventory management alerts

###  **Modern User Experience**
- **Responsive Design** - Works perfectly on desktop, tablet, and mobile
- **Clean, light interface** - One clear main action per page, with small 3D details
- **Progressive Enhancement** - JavaScript-enhanced UX with graceful degradation
- **Real-Time Updates** - Live notifications and status updates
- **Intuitive Navigation** - User-friendly interface with contextual help

---

##  Tech Stack

| Category | Technologies |
|----------|-------------|
| **Frontend** | HTML5, CSS3, Bootstrap 5, Vanilla JavaScript, Font Awesome |
| **Backend** | PHP 8+, Session Management, File Processing |
| **Database** | MySQL 8.0+ (InnoDB), Prepared Statements |
| **Security** | RBAC, Input Sanitization, SQL Injection Prevention |
| **Hosting** | Apache/Nginx, Cloud Linux Compatible |
| **Development** | Git, Modern PHP Standards, MVC Architecture |

---

##  Usage Guide

###  **Dashboard Overview**
- **Quick Stats** - Total items, low stock alerts, pending orders, inventory value
- **Recent Activity** - Latest inventory changes with user attribution
- **Quick Actions** - One-click access to common tasks
- **System Status** - Storage usage and health indicators

###  **Inventory Management**
1. **Add New Items**
   - Fill in product details with live preview
   - Set custom low-stock thresholds
   - Choose from predefined categories or create new ones

2. **Update Existing Items**
   - Search and select items to modify
   - Toggle individual fields for precise updates
   - Real-time validation and error handling

3. **Remove Items**
   - Bulk selection with search filtering
   - Undo after adjusting, editing or removing, bulk changes included
   - Complete audit trail maintenance

###  **Order Processing**
1. **Import Orders**
   - Drag-and-drop file upload
   - Real-time validation with error highlighting
   - Preview before final import
   - Support for custom date ranges

2. **Export Inventory**
   - Select items and quantities
   - Specify destination locations
   - Automatic stock deduction
   - Generate shipping documents

###  **Reports & Analytics**
- **Inventory Reports** - Current stock levels, values, and trends
- **Low Stock Alerts** - Items requiring attention with reorder suggestions
- **Activity Logs** - Complete change history with user tracking
- **Custom Date Ranges** - Filter any report by specific time periods

---

##  Architecture

### Database Schema
```
├── RoleAccess (Users & Authentication)
├── WarehouseGroups (Multi-tenant Organization)
├── Inventory (Core Product Data)
├── Orders & OrderItems (Import Management)
├── ExportOrders & ExportOrderItems (Export Management)
├── Buildings, Areas & Spots (Warehouse Map, in centimetres)
├── SpotStock (What Is in Each Spot)
└── inventory_log (Audit Trail)
```

### File Structure
Everything the website serves lives in `public/`, sorted by what each file does.
```
investorage/
├──  public/                    # Upload the contents of this folder
│   ├──  index.php, activeHome.php, searchInventory.php, ...
│   │                           # Pages: the screens you open in the browser
│   ├──  actions/               # Form handlers: change data, then redirect to a page
│   │                           #   (confirmOrder, removeOrder, processOrderImport, ...)
│   ├──  includes/              # Shared code pulled into pages
│   │   ├──  connection.php     #   Opens the database connection
│   │   ├──  config.example.php #   Template for config.php (database login)
│   │   ├──  indexElements.php  #   Shared <head>, theme, sidebar and footer
│   │   ├──  dashboardData.php  #   What the dashboard shows
│   │   ├──  spots.php          #   Buildings, racks and the stock in each spot
│   │   └──  addInventoryLogic.php
│   ├──  assets/images/         # Logos and pictures
│   └──  lib/                   # Third-party code: FPDF, Bootstrap, Font Awesome, the font and the barcode reader
├──  legacy/                    # Older files no page uses; kept for reference, not deployed
├──  schema.sql                 # Creates all database tables
└──  Investorage Software Documentation Package.pdf
```

### Setup
1. Create a MySQL database and import `schema.sql` into it (phpMyAdmin → Import).
2. In `public/includes/`, copy `config.example.php` to `config.php` and fill in your database host, user, password and name. `config.php` is in `.gitignore`, so it is never committed.
3. Upload the **contents** of `public/` to your host's web root (e.g. `htdocs`), or point XAMPP at it locally.
   Updating an existing site? Run any new files in `migrations/` on your database first.
4. Open `index.php` and click **Try Demo** to fill a sample warehouse.

### Automatic uploads
GitHub checks every pull request, and can upload the site to InfinityFree after each merge into `main` (`.github/workflows/site.yml`). It never replaces `config.php` and never deletes files on the server. To turn it on, in the repository's **Settings → Secrets and variables → Actions**:
1. Under **Secrets**, add `FTP_USERNAME` and `FTP_PASSWORD` from your InfinityFree account.
2. Back up the live database and run any files in `migrations/` it doesn't have yet, in order.
3. Under **Variables**, add `LIVE_DATABASE` with the name of the last one you ran, e.g. `2026-12-28-add-inventory-indexes.sql`.
4. Upload the first time from **Actions → Site → Run workflow**.

When a merge brings a new file in `migrations/`, the upload stops until you have run it on the live database and updated `LIVE_DATABASE`.

---

##  Security Features

- **Password Hashing** - User and warehouse passwords are stored with `password_hash()`
- **SQL Injection Prevention** - Prepared statements throughout
- **Session Management** - Sessions time out after an hour of inactivity
- **Role-Based Access** - Admin and Staff roles per warehouse
- **Credentials Kept Out of Git** - Database login lives in an ignored `config.php`

---

##  Key Highlights

- **Multi-Tenant Architecture** - Support for multiple warehouse groups
- **Real-Time Collaboration** - Team members see live updates
- **Smart Data Validation** - Prevent errors before they happen
- **Comprehensive Audit Trail** - Track every change with full context
- **Mobile-First Design** - Fully responsive across all devices
- **Scalable Codebase** - Clean, maintainable PHP with modern practices




## 📄 License

This project is licensed under the MIT License - see the [LICENSE](LICENSE) file for details.



