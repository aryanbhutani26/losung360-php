-- Test data for Final Integration Testing
-- This includes a comprehensive mix of orders, couriers, and assignments

USE order_management;

-- Clear existing data for clean test environment
SET FOREIGN_KEY_CHECKS = 0;
TRUNCATE TABLE assignment_logs;
TRUNCATE TABLE order_assignments;
TRUNCATE TABLE orders;
TRUNCATE TABLE couriers;
SET FOREIGN_KEY_CHECKS = 1;

-- Insert test couriers with various locations and capacities
INSERT INTO couriers (id, name, serviceable_locations, daily_capacity, current_assigned_count) VALUES
(1, 'John Doe', 'Downtown,Midtown', 50, 15),
(2, 'Jane Smith', 'Downtown,Uptown', 40, 25),
(3, 'Bob Johnson', 'Midtown,Suburbs', 30, 10),
(4, 'Alice Williams', 'Uptown,Downtown', 45, 5),
(5, 'Charlie Brown', 'Suburbs,Midtown', 35, 30),
(6, 'David Lee', 'Downtown', 20, 0),
(7, 'Emma Davis', 'Midtown,Uptown,Suburbs', 60, 40),
(8, 'Frank Miller', 'Uptown', 25, 25),
(9, 'Grace Wilson', 'Suburbs', 15, 0),
(10, 'Henry Moore', 'Downtown,Midtown,Uptown,Suburbs', 100, 50);

-- Insert test orders with mix of statuses
-- NEW orders (ready for assignment)
INSERT INTO orders (order_id, order_date, delivery_location, order_value, status) VALUES
(1, '2024-01-15 08:00:00', 'Downtown', 150.50, 'NEW'),
(2, '2024-01-15 08:15:00', 'Downtown', 200.00, 'NEW'),
(3, '2024-01-15 08:30:00', 'Midtown', 175.25, 'NEW'),
(4, '2024-01-15 08:45:00', 'Uptown', 300.00, 'NEW'),
(5, '2024-01-15 09:00:00', 'Suburbs', 125.75, 'NEW'),
(6, '2024-01-15 09:15:00', 'Downtown', 180.00, 'NEW'),
(7, '2024-01-15 09:30:00', 'Midtown', 220.50, 'NEW'),
(8, '2024-01-15 09:45:00', 'Uptown', 195.00, 'NEW'),
(9, '2024-01-15 10:00:00', 'Suburbs', 160.25, 'NEW'),
(10, '2024-01-15 10:15:00', 'Downtown', 210.00, 'NEW'),
(11, '2024-01-15 10:30:00', 'Midtown', 145.75, 'NEW'),
(12, '2024-01-15 10:45:00', 'Uptown', 275.00, 'NEW'),
(13, '2024-01-15 11:00:00', 'Suburbs', 190.50, 'NEW'),
(14, '2024-01-15 11:15:00', 'Downtown', 165.25, 'NEW'),
(15, '2024-01-15 11:30:00', 'Midtown', 230.00, 'NEW'),
(16, '2024-01-15 11:45:00', 'Uptown', 185.75, 'NEW'),
(17, '2024-01-15 12:00:00', 'Suburbs', 155.00, 'NEW'),
(18, '2024-01-15 12:15:00', 'Downtown', 205.50, 'NEW'),
(19, '2024-01-15 12:30:00', 'Midtown', 170.25, 'NEW'),
(20, '2024-01-15 12:45:00', 'Uptown', 240.00, 'NEW');

-- ASSIGNED orders (already assigned to couriers)
INSERT INTO orders (order_id, order_date, delivery_location, order_value, status) VALUES
(21, '2024-01-14 08:00:00', 'Downtown', 150.00, 'ASSIGNED'),
(22, '2024-01-14 08:30:00', 'Downtown', 175.50, 'ASSIGNED'),
(23, '2024-01-14 09:00:00', 'Midtown', 200.00, 'ASSIGNED'),
(24, '2024-01-14 09:30:00', 'Uptown', 225.75, 'ASSIGNED'),
(25, '2024-01-14 10:00:00', 'Suburbs', 180.25, 'ASSIGNED'),
(26, '2024-01-14 10:30:00', 'Downtown', 195.00, 'ASSIGNED'),
(27, '2024-01-14 11:00:00', 'Midtown', 210.50, 'ASSIGNED'),
(28, '2024-01-14 11:30:00', 'Uptown', 165.00, 'ASSIGNED'),
(29, '2024-01-14 12:00:00', 'Suburbs', 190.75, 'ASSIGNED'),
(30, '2024-01-14 12:30:00', 'Downtown', 220.00, 'ASSIGNED'),
(31, '2024-01-14 13:00:00', 'Midtown', 155.25, 'ASSIGNED'),
(32, '2024-01-14 13:30:00', 'Uptown', 245.50, 'ASSIGNED'),
(33, '2024-01-14 14:00:00', 'Suburbs', 170.00, 'ASSIGNED'),
(34, '2024-01-14 14:30:00', 'Downtown', 185.75, 'ASSIGNED'),
(35, '2024-01-14 15:00:00', 'Midtown', 215.00, 'ASSIGNED');

-- UNASSIGNED orders (failed previous assignment attempts)
INSERT INTO orders (order_id, order_date, delivery_location, order_value, status) VALUES
(36, '2024-01-13 08:00:00', 'Downtown', 160.00, 'UNASSIGNED'),
(37, '2024-01-13 08:30:00', 'Midtown', 185.50, 'UNASSIGNED'),
(38, '2024-01-13 09:00:00', 'Uptown', 210.00, 'UNASSIGNED'),
(39, '2024-01-13 09:30:00', 'Suburbs', 175.75, 'UNASSIGNED'),
(40, '2024-01-13 10:00:00', 'Downtown', 195.25, 'UNASSIGNED');

-- Create assignments for ASSIGNED orders
INSERT INTO order_assignments (order_id, agent_id, assignment_date) VALUES
(21, 1, '2024-01-14 08:05:00'),
(22, 1, '2024-01-14 08:35:00'),
(23, 3, '2024-01-14 09:05:00'),
(24, 2, '2024-01-14 09:35:00'),
(25, 5, '2024-01-14 10:05:00'),
(26, 1, '2024-01-14 10:35:00'),
(27, 3, '2024-01-14 11:05:00'),
(28, 2, '2024-01-14 11:35:00'),
(29, 5, '2024-01-14 12:05:00'),
(30, 1, '2024-01-14 12:35:00'),
(31, 3, '2024-01-14 13:05:00'),
(32, 2, '2024-01-14 13:35:00'),
(33, 5, '2024-01-14 14:05:00'),
(34, 1, '2024-01-14 14:35:00'),
(35, 3, '2024-01-14 15:05:00');

-- Add some assignment logs for testing
INSERT INTO assignment_logs (order_id, courier_id, operation, status, error_message, created_at) VALUES
(21, 1, 'ASSIGN', 'SUCCESS', NULL, '2024-01-14 08:05:00'),
(22, 1, 'ASSIGN', 'SUCCESS', NULL, '2024-01-14 08:35:00'),
(23, 3, 'ASSIGN', 'SUCCESS', NULL, '2024-01-14 09:05:00'),
(36, NULL, 'ASSIGN', 'FAILED', 'No available courier for location: Downtown', '2024-01-13 08:05:00'),
(37, NULL, 'ASSIGN', 'FAILED', 'No available courier for location: Midtown', '2024-01-13 08:35:00'),
(38, NULL, 'ASSIGN', 'FAILED', 'Courier at capacity', '2024-01-13 09:05:00');

-- Summary of test data:
-- Couriers: 10 total
--   - Various capacities (15-100)
--   - Various current assignments (0-50)
--   - Some at capacity (courier 8), some with no assignments (couriers 6, 9)
--   - Different location coverage
-- Orders: 40 total
--   - 20 NEW (ready for assignment)
--   - 15 ASSIGNED (already assigned)
--   - 5 UNASSIGNED (failed previous attempts)
--   - Distributed across all locations
-- Assignments: 15 total (matching ASSIGNED orders)
-- Logs: 6 entries (3 success, 3 failures)
