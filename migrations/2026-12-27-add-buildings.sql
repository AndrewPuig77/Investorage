-- The bigger map: several buildings on one site, and real sizes instead of a fixed grid.
-- Run once on an existing database, after 2026-12-26-add-warehouse-map.sql and before
-- uploading the new site files. Every map already drawn becomes its warehouse's first
-- building: one old square is 50 cm. Spots, their names and the stock in them don't change.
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

INSERT INTO Buildings (GroupID, Name, ShortCode, Width, Depth)
SELECT DISTINCT GroupID, 'Main warehouse', 'MAIN', 2000, 1200 FROM Areas;

ALTER TABLE WarehouseGroups ADD COLUMN MapUnit VARCHAR(2) NOT NULL DEFAULT 'ft';

ALTER TABLE Areas
  ADD COLUMN BuildingID  INT NOT NULL DEFAULT 0 AFTER GroupID,
  ADD COLUMN Facing      CHAR(1) NOT NULL DEFAULT 'S' AFTER Shelves,
  ADD COLUMN ShelfHeight INT NULL,
  MODIFY COLUMN ShortCode VARCHAR(10) NULL,
  CHANGE COLUMN GridX PosX  INT NOT NULL,
  CHANGE COLUMN GridY PosY  INT NOT NULL,
  CHANGE COLUMN GridW Width INT NOT NULL,
  CHANGE COLUMN GridH Depth INT NOT NULL;

UPDATE Areas a INNER JOIN Buildings b ON b.GroupID = a.GroupID
SET a.BuildingID = b.BuildingID, a.PosX = a.PosX * 50, a.PosY = a.PosY * 50, a.Width = a.Width * 50, a.Depth = a.Depth * 50;
-- Racks drawn top to bottom have their front on the right
UPDATE Areas SET Facing = 'E' WHERE Kind = 'rack' AND Depth > Width;

ALTER TABLE Areas
  ALTER COLUMN BuildingID DROP DEFAULT,
  DROP INDEX uq_area_code,
  ADD UNIQUE KEY uq_area_code (BuildingID, ShortCode),
  ADD KEY idx_group (GroupID);

-- Two buildings can both have a B-2-3
ALTER TABLE Spots ADD COLUMN BuildingID INT NOT NULL DEFAULT 0 AFTER AreaID;
UPDATE Spots s INNER JOIN Areas a ON a.AreaID = s.AreaID SET s.BuildingID = a.BuildingID;
ALTER TABLE Spots
  ALTER COLUMN BuildingID DROP DEFAULT,
  DROP INDEX uq_spot_code,
  ADD UNIQUE KEY uq_spot_code (BuildingID, Code),
  ADD KEY idx_group_code (GroupID, Code);
