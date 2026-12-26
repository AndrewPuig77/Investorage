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
  ADD COLUMN BackupAt DATETIME NULL;
ALTER TABLE RoleAccess ADD COLUMN RecoveryHash CHAR(64) NULL;
ALTER TABLE Orders
  ADD COLUMN ContactID INT NULL,
  ADD KEY idx_contact (ContactID, OrderDate);
ALTER TABLE ExportOrders
  ADD COLUMN ContactID INT NULL,
  ADD COLUMN Reference VARCHAR(60) NULL,
  ADD KEY idx_group_reference (GroupID, Reference),
  ADD KEY idx_contact (ContactID, ExportDate);
ALTER TABLE ExportOrderItems ADD COLUMN Price DECIMAL(12,2) NULL;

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
  KEY idx_group (GroupID)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS PickItems (
  PickID      INT NOT NULL,
  InventoryID INT NOT NULL,
  SKU         VARCHAR(50) NOT NULL,
  Name        VARCHAR(255) NOT NULL,
  Quantity    INT NOT NULL,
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
