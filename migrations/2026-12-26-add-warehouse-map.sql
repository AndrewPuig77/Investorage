-- The warehouse map: areas drawn on a grid, the spots in them, and what is in each spot.
-- Run once on an existing database, after 2026-12-25-add-cost-price.sql and before
-- uploading the new site files.
CREATE TABLE IF NOT EXISTS Areas (
  AreaID    INT AUTO_INCREMENT PRIMARY KEY,
  GroupID   INT NOT NULL,
  Name      VARCHAR(60) NOT NULL,
  ShortCode VARCHAR(10) NOT NULL,
  Kind      VARCHAR(10) NOT NULL DEFAULT 'rack',
  GridX     INT NOT NULL,
  GridY     INT NOT NULL,
  GridW     INT NOT NULL,
  GridH     INT NOT NULL,
  Bays      INT NOT NULL DEFAULT 1,
  Shelves   INT NOT NULL DEFAULT 1,
  UNIQUE KEY uq_area_code (GroupID, ShortCode)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS Spots (
  SpotID  INT AUTO_INCREMENT PRIMARY KEY,
  AreaID  INT NOT NULL,
  GroupID INT NOT NULL,
  Code    VARCHAR(40) NOT NULL,
  Bay     INT NOT NULL DEFAULT 1,
  Shelf   INT NOT NULL DEFAULT 1,
  UNIQUE KEY uq_spot_code (GroupID, Code),
  UNIQUE KEY uq_spot_place (AreaID, Bay, Shelf)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS SpotStock (
  SpotID      INT NOT NULL,
  InventoryID INT NOT NULL,
  Quantity    INT NOT NULL,
  PRIMARY KEY (SpotID, InventoryID),
  KEY idx_inventory (InventoryID)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
