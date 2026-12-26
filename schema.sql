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
  UNIQUE KEY uq_groupname (GroupName)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- User accounts. Role is 'Admin' or 'Staff'.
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
  KEY idx_email (email),
  KEY idx_group (GroupID)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Stock on hand, scoped to a warehouse by GroupID.
-- Status values used: In-Stock, Ordered, Backordered, Reserved, Dropped.
CREATE TABLE IF NOT EXISTS Inventory (
  InventoryID     INT AUTO_INCREMENT PRIMARY KEY,
  SKU             VARCHAR(50)  NOT NULL,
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
  KEY idx_sku_group (SKU, GroupID),
  KEY idx_group (GroupID),
  KEY idx_group_name (GroupID, Name),
  KEY idx_group_category (GroupID, Category, Name),
  KEY idx_group_status (GroupID, Status, Name),
  KEY idx_group_stock (GroupID, Stock, LowStockWarning, SalesPrice),
  KEY idx_group_price (GroupID, SalesPrice),
  KEY idx_user (User_Id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Audit trail. ChangeType values used: add, updateInventory, removeAll,
-- removeSelected, import, confirmImport, export, adjust, stockImport, move, undo.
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
  KEY idx_user_created (User_Id, CreatedAt)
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
  KEY idx_user (UserID)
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
  KEY idx_user (UserID),
  KEY idx_group (GroupID)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS ExportOrderItems (
  id               INT AUTO_INCREMENT PRIMARY KEY,
  ExportOrderID    VARCHAR(64) NOT NULL,
  SKU              VARCHAR(50) NOT NULL,
  Category         VARCHAR(100),
  QuantityExported INT NOT NULL DEFAULT 0,
  KEY idx_export (ExportOrderID)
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
