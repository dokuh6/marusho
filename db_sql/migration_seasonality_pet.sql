-- Create seasonal_rates table
CREATE TABLE IF NOT EXISTS `seasonal_rates` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(255) NOT NULL COMMENT 'Season Name (e.g. GW, Obon)',
  `start_date` DATE NOT NULL,
  `end_date` DATE NOT NULL,
  `multiplier` DECIMAL(3, 2) NOT NULL DEFAULT 1.00 COMMENT 'Price Multiplier (e.g. 1.20)',
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Add has_pet column to bookings table
-- Check if column exists is not directly supported in standard SQL for ADD COLUMN in a simple way without procedures,
-- but since we know the state, we just try to add it. If it fails due to duplicate, we can ignore or handle.
-- Placing it after `notes` as requested (or `num_children` if `notes` is at end, let's put it after `num_children` to be safe/logical if `notes` is text).
-- User requested "notesカラムの前あたり". `notes` is usually at the end of inputs. 
-- Let's put it after `num_children`.

ALTER TABLE `bookings` ADD COLUMN `has_pet` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '0: No pet, 1: With pet' AFTER `num_children`;
