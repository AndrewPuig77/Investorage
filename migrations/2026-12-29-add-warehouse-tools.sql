-- Barcodes on items, pick lists, stock counts, suppliers and customers, roles,
-- batches, recovery codes, backups, and orders from other programs.
-- Run once on an existing database, after 2026-12-28-add-inventory-indexes.sql and before
-- uploading the new site files. Nothing you have is changed.
ALTER TABLE Inventory
  ADD COLUMN Barcode VARCHAR(64) NULL AFTER SKU,
  ADD COLUMN SupplierID INT NULL,
  ADD COLUMN CountedAt DATETIME NULL,
  ADD KEY idx_group_barcode (GroupID, Barcode),
  ADD KEY idx_group_counted (GroupID, CountedAt),
  ADD KEY idx_group_supplier (GroupID, SupplierID);
ALTER TABLE WarehouseGroups
  ADD COLUMN JoinRole VARCHAR(20) NOT NULL DEFAULT 'Staff',
  ADD COLUMN BackupAt DATETIME NULL,
  ADD COLUMN CountEvery SMALLINT NOT NULL DEFAULT 7,
  ADD COLUMN CountItems SMALLINT NOT NULL DEFAULT 10,
  ADD COLUMN CountNextOn DATE NULL,
  ADD COLUMN DemoSeenAt DATETIME NULL,
  ADD KEY idx_demo (DemoSeenAt);
-- Demos that were left behind are deleted a day from now.
UPDATE WarehouseGroups g SET DemoSeenAt = NOW()
  WHERE g.GroupName LIKE 'Demo Warehouse %' AND EXISTS (SELECT 1 FROM RoleAccess r WHERE r.GroupID = g.GroupID AND r.email LIKE 'demo\\_%@investorage.com');
ALTER TABLE RoleAccess
  ADD COLUMN RecoveryHash CHAR(64) NULL,
  ADD COLUMN TotpSecret VARCHAR(64) NULL,
  ADD COLUMN TotpStep INT NOT NULL DEFAULT 0,
  ADD COLUMN Language VARCHAR(5) NOT NULL DEFAULT '';
ALTER TABLE Orders
  ADD COLUMN ContactID INT NULL,
  ADD COLUMN AssignedTo INT NULL,
  ADD KEY idx_contact (ContactID, OrderDate);
ALTER TABLE ExportOrders
  ADD COLUMN ContactID INT NULL,
  ADD COLUMN Reference VARCHAR(60) NULL,
  ADD KEY idx_group_reference (GroupID, Reference),
  ADD KEY idx_contact (ContactID, ExportDate);
ALTER TABLE ExportOrderItems ADD COLUMN Price DECIMAL(12,2) NULL, ADD KEY idx_sku (SKU);
ALTER TABLE inventory_log ADD KEY idx_sku (SKU, LogID);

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
