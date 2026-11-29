-- Database Migration v2: Optional Email, Flexible Fee Cycle, Room Fee, and Grouped Approved Visitors

-- 1. Ensure students.email is nullable with NULL default
ALTER TABLE students MODIFY COLUMN email VARCHAR(100) NULL DEFAULT NULL;

-- 2. Ensure rooms.monthly_fee has safe default
ALTER TABLE rooms MODIFY COLUMN monthly_fee DECIMAL(10,2) NOT NULL DEFAULT 0.00;

-- 3. Add parent_visitor_id and status to visitors table to support appending extra visitors
SET @dbname = DATABASE();
SET @tablename = "visitors";
SET @columnname = "parent_visitor_id";
SET @preparedStatement = (SELECT IF(
  (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE
      TABLE_SCHEMA = @dbname
      AND TABLE_NAME = @tablename
      AND COLUMN_NAME = @columnname
  ) > 0,
  "SELECT 1",
  "ALTER TABLE visitors ADD COLUMN parent_visitor_id INT(11) UNSIGNED NULL DEFAULT NULL AFTER id, ADD INDEX (parent_visitor_id)"
));
PREPARE alterIfNotExists FROM @preparedStatement;
EXECUTE alterIfNotExists;
DEALLOCATE PREPARE alterIfNotExists;

SET @columnname = "status";
SET @preparedStatement = (SELECT IF(
  (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE
      TABLE_SCHEMA = @dbname
      AND TABLE_NAME = @tablename
      AND COLUMN_NAME = @columnname
  ) > 0,
  "SELECT 1",
  "ALTER TABLE visitors ADD COLUMN status VARCHAR(20) NOT NULL DEFAULT 'approved' AFTER relation"
));
PREPARE alterIfNotExists FROM @preparedStatement;
EXECUTE alterIfNotExists;
DEALLOCATE PREPARE alterIfNotExists;
