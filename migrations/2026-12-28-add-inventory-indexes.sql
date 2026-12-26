-- Keeps the inventory pages quick in a warehouse with hundreds of thousands of items.
-- Run once on an existing database. It changes no data, and the site works without it, only slower.
ALTER TABLE Inventory
  ADD KEY idx_group_name (GroupID, Name),
  ADD KEY idx_group_category (GroupID, Category, Name),
  ADD KEY idx_group_status (GroupID, Status, Name),
  ADD KEY idx_group_stock (GroupID, Stock, LowStockWarning, SalesPrice),
  ADD KEY idx_group_price (GroupID, SalesPrice);
ALTER TABLE OrderItems ADD KEY idx_sku (SKU);
