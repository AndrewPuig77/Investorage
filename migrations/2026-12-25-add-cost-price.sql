-- Keeps what you pay for an item (CostPrice) apart from what you sell it for (SalesPrice).
-- Run once on an existing database, before uploading the new site files.
-- NULL means the cost isn't known yet; it is filled in when an order is received.
ALTER TABLE Inventory ADD COLUMN CostPrice DECIMAL(12,2) NULL AFTER SalesPrice;
