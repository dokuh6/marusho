-- Migration for Guest Registry (Enhanced)
-- Drops existing table (if any) and recreates it with new columns for legal compliance

DROP TABLE IF EXISTS booking_guests;

CREATE TABLE booking_guests (
    id INT AUTO_INCREMENT PRIMARY KEY,
    booking_id INT NOT NULL,
    name VARCHAR(255) NOT NULL COMMENT 'Guest Name',
    address VARCHAR(255) NOT NULL COMMENT 'Guest Address (Required by law)',
    occupation VARCHAR(255) NOT NULL COMMENT 'Guest Occupation (Required by law)',
    nationality VARCHAR(100) DEFAULT NULL COMMENT 'Nationality (Required for foreigners)',
    passport_number VARCHAR(100) DEFAULT NULL COMMENT 'Passport Number (Required for foreigners)',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
