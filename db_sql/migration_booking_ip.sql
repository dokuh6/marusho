-- Add ip_address to bookings for security tracking
ALTER TABLE bookings ADD COLUMN ip_address VARCHAR(45) AFTER total_price;
