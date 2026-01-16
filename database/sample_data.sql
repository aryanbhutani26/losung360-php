-- Sample data for testing the Bulk Order Assignment System

USE order_management;

-- Insert sample couriers
INSERT INTO couriers (name, serviceable_locations, daily_capacity, current_assigned_count) VALUES
('John Doe', 'Downtown,Midtown', 50, 0),
('Jane Smith', 'Downtown,Uptown', 40, 0),
('Bob Johnson', 'Midtown,Suburbs', 30, 0),
('Alice Williams', 'Uptown,Downtown', 45, 0),
('Charlie Brown', 'Suburbs,Midtown', 35, 0);

-- Insert sample orders
INSERT INTO orders (order_date, delivery_location, order_value, status) VALUES
('2024-01-15 10:00:00', 'Downtown', 150.50, 'NEW'),
('2024-01-15 10:15:00', 'Downtown', 200.00, 'NEW'),
('2024-01-15 10:30:00', 'Midtown', 175.25, 'NEW'),
('2024-01-15 10:45:00', 'Uptown', 300.00, 'NEW'),
('2024-01-15 11:00:00', 'Suburbs', 125.75, 'NEW'),
('2024-01-15 11:15:00', 'Downtown', 180.00, 'NEW'),
('2024-01-15 11:30:00', 'Midtown', 220.50, 'NEW'),
('2024-01-15 11:45:00', 'Uptown', 195.00, 'NEW'),
('2024-01-15 12:00:00', 'Suburbs', 160.25, 'NEW'),
('2024-01-15 12:15:00', 'Downtown', 210.00, 'NEW');
