-- Investorage database schema
-- Reconstructed from the queries in the PHP source (the original database
-- was lost with the iFastNet hosting account). Column names match the code
-- exactly, including its mixed casing (UserID vs User_Id).
--
-- No foreign keys on purpose: several pages delete parent rows before child
-- rows (e.g. removeOrder.php, deleteExportOrder.php), which FKs would reject.

-- Import into an existing database: select it in phpMyAdmin first (shared
-- hosts like InfinityFree don't allow CREATE DATABASE from SQL).

-- A warehouse; users join one by name + password at signup.
CREATE TABLE IF NOT EXISTS WarehouseGroups (
  GroupID       INT AUTO_INCREMENT PRIMARY KEY,
  GroupName     VARCHAR(100) NOT NULL,
  GroupPassword VARCHAR(255) NOT NULL,
  -- What the map is measured in: 'ft' or 'm'. Lengths are always stored in centimetres.
  MapUnit       VARCHAR(2) NOT NULL DEFAULT 'ft',
  -- The role of someone who joins with the warehouse password.
  JoinRole      VARCHAR(20) NOT NULL DEFAULT 'Staff',
  -- When an admin last downloaded a backup.
  BackupAt      DATETIME NULL,
  -- Regular counts: how many days apart (0 is off), how many items each time, and when the next one is due.
  CountEvery    SMALLINT NOT NULL DEFAULT 7,
  CountItems    SMALLINT NOT NULL DEFAULT 10,
  CountNextOn   DATE NULL,
  -- Only for a demo: when it was last used. It is deleted a day later.
  DemoSeenAt    DATETIME NULL,
  KEY idx_demo (DemoSeenAt),
  UNIQUE KEY uq_groupname (GroupName)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- User accounts. Role is Admin, Manager, Staff, Floor or Viewer (see includes/access.php), Waiting until an admin
-- lets someone in, or Removed.
CREATE TABLE IF NOT EXISTS RoleAccess (
  UserID    INT AUTO_INCREMENT PRIMARY KEY,
  email     VARCHAR(255) NOT NULL,
  entryDate DATE,
  FirstName VARCHAR(100),
  LastName  VARCHAR(100),
  password  VARCHAR(255) NOT NULL,
  Role      VARCHAR(20)  NOT NULL DEFAULT 'Staff',
  userName  VARCHAR(100),
  GroupID   INT NOT NULL,
  -- Of the code that resets a forgotten password, SHA-256.
  RecoveryHash CHAR(64) NULL,
  -- For two-step login: the key the phone app has too, and the half minute of the last code used.
  TotpSecret VARCHAR(64) NULL,
  TotpStep   INT NOT NULL DEFAULT 0,
  -- 'es' for Spanish; empty is English.
  Language   VARCHAR(5) NOT NULL DEFAULT '',
  KEY idx_email (email),
  KEY idx_group (GroupID)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Stock on hand, scoped to a warehouse by GroupID.
-- Status values used: In-Stock, Ordered, Backordered, Reserved, Dropped.
CREATE TABLE IF NOT EXISTS Inventory (
  InventoryID     INT AUTO_INCREMENT PRIMARY KEY,
  SKU             VARCHAR(50)  NOT NULL,
  -- The maker's barcode, when it isn't the SKU.
  Barcode         VARCHAR(64) NULL,
  Name            VARCHAR(255) NOT NULL,
  Category        VARCHAR(100),
  Description     TEXT,
  SalesPrice      DECIMAL(12,2) NOT NULL DEFAULT 0,
  -- What was paid per unit on the last order received; NULL until known.
  CostPrice       DECIMAL(12,2) NULL,
  Stock           INT NOT NULL DEFAULT 0,
  LowStockWarning INT NOT NULL DEFAULT 0,
  Status          VARCHAR(30) DEFAULT 'In-Stock',
  GroupID         INT NOT NULL,
  User_Id         INT,
  -- Who it was last bought from, or usually is: a ContactID.
  SupplierID      INT NULL,
  -- When someone last counted all of it.
  CountedAt       DATETIME NULL,
  KEY idx_sku_group (SKU, GroupID),
  KEY idx_group (GroupID),
  KEY idx_group_name (GroupID, Name),
  KEY idx_group_category (GroupID, Category, Name),
  KEY idx_group_status (GroupID, Status, Name),
  KEY idx_group_stock (GroupID, Stock, LowStockWarning, SalesPrice),
  KEY idx_group_price (GroupID, SalesPrice),
  KEY idx_group_barcode (GroupID, Barcode),
  KEY idx_group_counted (GroupID, CountedAt),
  KEY idx_group_supplier (GroupID, SupplierID),
  KEY idx_user (User_Id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Audit trail. ChangeType values used: add, updateInventory, removeAll,
-- removeSelected, import, confirmImport, export, adjust, stockImport, move, undo, count, batch.
CREATE TABLE IF NOT EXISTS inventory_log (
  LogID      INT AUTO_INCREMENT PRIMARY KEY,
  SKU        VARCHAR(50),
  ChangeType VARCHAR(30) NOT NULL,
  OldValue   TEXT,
  NewValue   TEXT,
  CreatedAt  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  User_Id    INT,
  -- Read by reporting/generateInventoryReportPDF.php but never written.
  GroupID    INT NULL,
  KEY idx_user_created (User_Id, CreatedAt),
  KEY idx_sku (SKU, LogID)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Incoming (import) orders. OrderStatus: pending, complete.
CREATE TABLE IF NOT EXISTS Orders (
  OrderID              VARCHAR(64) PRIMARY KEY,
  OrderDate            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  OrderStatus          VARCHAR(20) NOT NULL DEFAULT 'pending',
  ExpectedDeliveryDate DATETIME NULL,
  DateCompleted        DATETIME NULL,
  TotalAmount          DECIMAL(12,2) NOT NULL DEFAULT 0,
  UserID               INT NOT NULL,
  OrderType            VARCHAR(20) NULL,
  ContactID            INT NULL,
  -- Who takes it in when it arrives.
  AssignedTo           INT NULL,
  KEY idx_user (UserID),
  KEY idx_contact (ContactID, OrderDate)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- SalesPrice here is the unit cost on the order, not the selling price.
CREATE TABLE IF NOT EXISTS OrderItems (
  id              INT AUTO_INCREMENT PRIMARY KEY,
  OrderID         VARCHAR(64) NOT NULL,
  SKU             VARCHAR(50) NOT NULL,
  Name            VARCHAR(255),
  Category        VARCHAR(100),
  Description     TEXT,
  SalesPrice      DECIMAL(12,2) NOT NULL DEFAULT 0,
  Stock           INT NOT NULL DEFAULT 0,
  LowStockWarning INT NOT NULL DEFAULT 0,
  Status          VARCHAR(30),
  User_Id         INT,
  Quantity        INT NOT NULL DEFAULT 0,
  KEY idx_order (OrderID),
  KEY idx_sku (SKU),
  KEY idx_user (User_Id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Outgoing shipments to another location.
CREATE TABLE IF NOT EXISTS ExportOrders (
  ExportOrderID VARCHAR(64) PRIMARY KEY,
  ExportDate    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  Destination   VARCHAR(255),
  ExportedBy    VARCHAR(100),
  UserID        INT NOT NULL,
  GroupID       INT NOT NULL,
  TotalItems    INT NOT NULL DEFAULT 0,
  TotalValue    DECIMAL(12,2) NOT NULL DEFAULT 0,
  ContactID     INT NULL,
  -- The order's number in another program, such as #1001 in Shopify.
  Reference     VARCHAR(60) NULL,
  KEY idx_user (UserID),
  KEY idx_group (GroupID),
  KEY idx_group_reference (GroupID, Reference),
  KEY idx_contact (ContactID, ExportDate)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS ExportOrderItems (
  id               INT AUTO_INCREMENT PRIMARY KEY,
  ExportOrderID    VARCHAR(64) NOT NULL,
  SKU              VARCHAR(50) NOT NULL,
  Category         VARCHAR(100),
  QuantityExported INT NOT NULL DEFAULT 0,
  -- What one of them sold for at the time.
  Price            DECIMAL(12,2) NULL,
  KEY idx_export (ExportOrderID),
  KEY idx_sku (SKU)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- The warehouse map: the buildings on the site, seen from above. SiteX and SiteY are
-- the building's back left corner on the plot. All lengths are in centimetres.
CREATE TABLE IF NOT EXISTS Buildings (
  BuildingID INT AUTO_INCREMENT PRIMARY KEY,
  GroupID    INT NOT NULL,
  Name       VARCHAR(60) NOT NULL,
  ShortCode  VARCHAR(10) NOT NULL,
  Width      INT NOT NULL,
  Depth      INT NOT NULL,
  SiteX      INT NOT NULL DEFAULT 0,
  SiteY      INT NOT NULL DEFAULT 0,
  UNIQUE KEY uq_building_code (GroupID, ShortCode)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- What stands in a building: a rack (Bays wide, Shelves high), an open space, or a zone,
-- which only names a part of the floor. Zones have no short code, bays or shelves.
CREATE TABLE IF NOT EXISTS Areas (
  AreaID      INT AUTO_INCREMENT PRIMARY KEY,
  GroupID     INT NOT NULL,
  BuildingID  INT NOT NULL,
  Name        VARCHAR(60) NOT NULL,
  ShortCode   VARCHAR(10) NULL,
  Kind        VARCHAR(10) NOT NULL DEFAULT 'rack',
  PosX        INT NOT NULL,
  PosY        INT NOT NULL,
  Width       INT NOT NULL,
  Depth       INT NOT NULL,
  Bays        INT NOT NULL DEFAULT 1,
  Shelves     INT NOT NULL DEFAULT 1,
  -- The side people pick from: S is towards the bottom of the plan. Bay 1 is on the left there.
  Facing      CHAR(1) NOT NULL DEFAULT 'S',
  -- Height of one shelf; NULL is the usual height.
  ShelfHeight INT NULL,
  UNIQUE KEY uq_area_code (BuildingID, ShortCode),
  KEY idx_group (GroupID)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- A place to put things. Shelf 1 is at the bottom. An open area has one spot.
-- Two buildings can both have a B-2-3; includes/spots.php adds the building's code then.
CREATE TABLE IF NOT EXISTS Spots (
  SpotID     INT AUTO_INCREMENT PRIMARY KEY,
  AreaID     INT NOT NULL,
  BuildingID INT NOT NULL,
  GroupID    INT NOT NULL,
  Code       VARCHAR(40) NOT NULL,
  Bay        INT NOT NULL DEFAULT 1,
  Shelf      INT NOT NULL DEFAULT 1,
  UNIQUE KEY uq_spot_code (BuildingID, Code),
  UNIQUE KEY uq_spot_place (AreaID, Bay, Shelf),
  KEY idx_group_code (GroupID, Code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- How much of an item is in each spot. Inventory.Stock is always the total; whatever
-- isn't in a spot counts as "not placed". includes/spots.php keeps the two in step.
CREATE TABLE IF NOT EXISTS SpotStock (
  SpotID      INT NOT NULL,
  InventoryID INT NOT NULL,
  Quantity    INT NOT NULL,
  PRIMARY KEY (SpotID, InventoryID),
  KEY idx_inventory (InventoryID)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Something to collect before it is sent. The list is deleted once it is sent (it becomes an export
-- order) or cancelled, so every list here is still open and its items are spoken for.
CREATE TABLE IF NOT EXISTS PickLists (
  PickID      INT AUTO_INCREMENT PRIMARY KEY,
  GroupID     INT NOT NULL,
  Destination VARCHAR(255) NOT NULL,
  ContactID   INT NULL,
  -- The order's number in another program, such as #1001 in Shopify.
  Reference   VARCHAR(60) NULL,
  UserID      INT NOT NULL,
  CreatedAt   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  AssignedTo  INT NULL,
  KEY idx_group (GroupID)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS PickItems (
  PickID      INT NOT NULL,
  InventoryID INT NOT NULL,
  SKU         VARCHAR(50) NOT NULL,
  Name        VARCHAR(255) NOT NULL,
  Quantity    INT NOT NULL,
  -- How many were scanned into the box.
  Packed      INT NOT NULL DEFAULT 0,
  PRIMARY KEY (PickID, InventoryID),
  KEY idx_inventory (InventoryID)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Where someone has been and what they took. SpotID 0 is stock that isn't in a spot. A quantity
-- of 0 means they looked and it wasn't there. Stock only goes down when the list is sent.
CREATE TABLE IF NOT EXISTS PickTakes (
  PickID      INT NOT NULL,
  InventoryID INT NOT NULL,
  SpotID      INT NOT NULL,
  Quantity    INT NOT NULL,
  TakenAt     DATETIME(3) NOT NULL,
  PRIMARY KEY (PickID, InventoryID, SpotID),
  KEY idx_inventory (InventoryID)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- A stock count that is still going on. It is deleted when its differences are put into stock or it is
-- cancelled; what changed is in the log. Expected is what the system said at the moment of counting,
-- so stock can keep moving meanwhile. SpotID 0 is stock that isn't in a spot.
CREATE TABLE IF NOT EXISTS StockCounts (
  CountID   INT AUTO_INCREMENT PRIMARY KEY,
  GroupID   INT NOT NULL,
  Name      VARCHAR(120) NOT NULL,
  UserID    INT NOT NULL,
  CreatedAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  AssignedTo INT NULL,
  KEY idx_group (GroupID)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS CountLines (
  CountID     INT NOT NULL,
  InventoryID INT NOT NULL,
  SpotID      INT NOT NULL,
  Expected    INT NULL,
  Counted     INT NULL,
  UserID      INT NULL,
  PRIMARY KEY (CountID, InventoryID, SpotID)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Who stock comes from (Kind supplier) and goes to (Kind customer). A new name typed on an order is
-- added by itself. Removed ones that have orders stay for the record and are no longer suggested.
CREATE TABLE IF NOT EXISTS Contacts (
  ContactID INT AUTO_INCREMENT PRIMARY KEY,
  GroupID   INT NOT NULL,
  Kind      VARCHAR(10) NOT NULL,
  Name      VARCHAR(190) NOT NULL,
  Email     VARCHAR(190) NOT NULL DEFAULT '',
  Phone     VARCHAR(50) NOT NULL DEFAULT '',
  Address   VARCHAR(500) NOT NULL DEFAULT '',
  Notes     TEXT NULL,
  -- Of a supplier: days between ordering and arriving, when someone filled it in.
  LeadDays  SMALLINT NULL,
  Removed   TINYINT NOT NULL DEFAULT 0,
  UNIQUE KEY idx_group_kind_name (GroupID, Kind, Name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- So many of an item with the same batch number and expiry date. What isn't in a batch is just stock.
CREATE TABLE IF NOT EXISTS Batches (
  BatchID     INT AUTO_INCREMENT PRIMARY KEY,
  GroupID     INT NOT NULL,
  InventoryID INT NOT NULL,
  Code        VARCHAR(60) NOT NULL DEFAULT '',
  Expires     DATE NULL,
  Quantity    INT NOT NULL,
  KEY idx_item (InventoryID),
  KEY idx_group_expires (GroupID, Expires)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Which batches went out with an export order, to trace a recall.
CREATE TABLE IF NOT EXISTS ExportBatches (
  ExportBatchID INT AUTO_INCREMENT PRIMARY KEY,
  GroupID       INT NOT NULL,
  ExportOrderID VARCHAR(64) NOT NULL,
  SKU           VARCHAR(50) NOT NULL,
  Code          VARCHAR(60) NOT NULL DEFAULT '',
  Expires       DATE NULL,
  Quantity      INT NOT NULL,
  KEY idx_export (ExportOrderID),
  KEY idx_group_sku (GroupID, SKU)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Passwords tried and demos started, to slow down guessing. Mark is a fingerprint; rows go after a day.
CREATE TABLE IF NOT EXISTS Tries (
  TryID   BIGINT AUTO_INCREMENT PRIMARY KEY,
  Mark    CHAR(64) NOT NULL,
  TriedAt DATETIME NOT NULL,
  KEY idx_mark (Mark, TriedAt),
  KEY idx_tried (TriedAt)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Who did what, other than changes to stock (those are in inventory_log). The name is kept, also when the person is gone.
CREATE TABLE IF NOT EXISTS Activity (
  ActivityID BIGINT AUTO_INCREMENT PRIMARY KEY,
  GroupID    INT NOT NULL,
  UserID     INT NOT NULL,
  UserName   VARCHAR(100) NOT NULL,
  Kind       VARCHAR(20) NOT NULL,
  What       VARCHAR(500) NOT NULL,
  CreatedAt  DATETIME NOT NULL,
  KEY idx_group (GroupID, ActivityID),
  KEY idx_group_kind (GroupID, Kind, ActivityID)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- A spreadsheet someone uploaded and is still checking (Data is compressed JSON). Gone after a day.
CREATE TABLE IF NOT EXISTS ImportDrafts (
  DraftID   INT AUTO_INCREMENT PRIMARY KEY,
  GroupID   INT NOT NULL,
  UserID    INT NOT NULL,
  Data      MEDIUMBLOB NOT NULL,
  Choices   MEDIUMTEXT NOT NULL,
  CreatedAt DATETIME NOT NULL,
  KEY idx_user (UserID),
  KEY idx_created (CreatedAt)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Spreadsheets that were imported, and what is needed to take one back (compressed JSON). LogID is the last
-- line of history that belongs to it. Gone after 60 days.
CREATE TABLE IF NOT EXISTS Imports (
  ImportID  INT AUTO_INCREMENT PRIMARY KEY,
  GroupID   INT NOT NULL,
  UserID    INT NOT NULL,
  FileName  VARCHAR(190) NOT NULL,
  Added     INT NOT NULL,
  Changed   INT NOT NULL,
  LogID     INT NOT NULL,
  Kept      LONGBLOB NOT NULL,
  CreatedAt DATETIME NOT NULL,
  UndoneAt  DATETIME NULL,
  KEY idx_group (GroupID, ImportID)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Stock a customer sent back. State good went back into stock; damaged didn't. PhotoKey is the Ref of its photos.
CREATE TABLE IF NOT EXISTS Returns (
  ReturnID      INT AUTO_INCREMENT PRIMARY KEY,
  GroupID       INT NOT NULL,
  ExportOrderID VARCHAR(64) NULL,
  ContactID     INT NULL,
  SKU           VARCHAR(50) NOT NULL,
  Name          VARCHAR(255) NOT NULL,
  Quantity      INT NOT NULL,
  State         VARCHAR(10) NOT NULL,
  Reason        VARCHAR(60) NOT NULL DEFAULT '',
  Note          VARCHAR(500) NOT NULL DEFAULT '',
  PhotoKey      VARCHAR(64) NULL,
  UserID        INT NOT NULL,
  CreatedAt     DATETIME NOT NULL,
  KEY idx_group (GroupID, ReturnID),
  KEY idx_export (ExportOrderID)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Small JPEG photos. Kind item: Ref is the SKU. Kind return: Ref is Returns.PhotoKey. Kind delivery: Ref is the OrderID.
-- Marks are the numbers that say what an item looks like, to find it by photo.
CREATE TABLE IF NOT EXISTS Photos (
  PhotoID   INT AUTO_INCREMENT PRIMARY KEY,
  GroupID   INT NOT NULL,
  Kind      VARCHAR(10) NOT NULL,
  Ref       VARCHAR(64) NOT NULL,
  Data      MEDIUMBLOB NOT NULL,
  Marks     BLOB NULL,
  UserID    INT NOT NULL,
  CreatedAt DATETIME NOT NULL,
  KEY idx_ref (GroupID, Kind, Ref)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Orders that come back every so often. Direction in is bought, out is sent. It only reminds; a person says yes.
-- Items is JSON: [{"sku": "A1", "qty": 5}, ...]
CREATE TABLE IF NOT EXISTS RegularOrders (
  RegularID   INT AUTO_INCREMENT PRIMARY KEY,
  GroupID     INT NOT NULL,
  Direction   VARCHAR(3) NOT NULL,
  ContactID   INT NULL,
  Destination VARCHAR(255) NOT NULL DEFAULT '',
  Items       MEDIUMTEXT NOT NULL,
  Every       VARCHAR(10) NOT NULL,
  NextOn      DATE NOT NULL,
  UserID      INT NOT NULL,
  CreatedAt   DATETIME NOT NULL,
  KEY idx_group (GroupID, NextOn)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Filters of the inventory list that someone gave a name.
CREATE TABLE IF NOT EXISTS SavedSearches (
  SearchID INT AUTO_INCREMENT PRIMARY KEY,
  GroupID  INT NOT NULL,
  UserID   INT NOT NULL,
  Name     VARCHAR(60) NOT NULL,
  Query    VARCHAR(500) NOT NULL,
  UNIQUE KEY uq_user_name (UserID, Name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
