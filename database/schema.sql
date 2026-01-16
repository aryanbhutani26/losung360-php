-- Bulk Order Assignment System - Database Schema
-- MySQL 8.0+ with InnoDB storage engine

-- Create database
CREATE DATABASE IF NOT EXISTS order_management
CHARACTER SET utf8mb4
COLLATE utf8mb4_unicode_ci;

USE order_management;

-- Orders Table
CREATE TABLE IF NOT EXISTS orders (
    order_id INT PRIMARY KEY AUTO_INCREMENT,
    order_date DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    delivery_location VARCHAR(100) NOT NULL,
    order_value DECIMAL(10, 2) NOT NULL,
    status ENUM('NEW', 'ASSIGNED', 'UNASSIGNED') NOT NULL DEFAULT 'NEW',
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_status (status),
    INDEX idx_delivery_location (delivery_location),
    INDEX idx_order_date (order_date),
    CONSTRAINT chk_order_value CHECK (order_value > 0)
) ENGINE=InnoDB;

-- Couriers Table
CREATE TABLE IF NOT EXISTS couriers (
    id INT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL,
    serviceable_locations TEXT NOT NULL,
    daily_capacity INT NOT NULL,
    current_assigned_count INT NOT NULL DEFAULT 0,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_capacity (current_assigned_count, daily_capacity),
    CONSTRAINT chk_daily_capacity CHECK (daily_capacity > 0),
    CONSTRAINT chk_assigned_count CHECK (current_assigned_count >= 0),
    CONSTRAINT chk_capacity_limit CHECK (current_assigned_count <= daily_capacity)
) ENGINE=InnoDB;

-- Order Assignments Table
CREATE TABLE IF NOT EXISTS order_assignments (
    assignment_id INT PRIMARY KEY AUTO_INCREMENT,
    order_id INT NOT NULL UNIQUE,
    agent_id INT NOT NULL,
    assignment_date DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_assignment_date (assignment_date),
    INDEX idx_agent_id (agent_id),
    FOREIGN KEY (order_id) REFERENCES orders(order_id) ON DELETE CASCADE,
    FOREIGN KEY (agent_id) REFERENCES couriers(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Assignment Logs Table
CREATE TABLE IF NOT EXISTS assignment_logs (
    log_id INT PRIMARY KEY AUTO_INCREMENT,
    order_id INT,
    courier_id INT,
    operation VARCHAR(50) NOT NULL,
    status VARCHAR(20) NOT NULL,
    error_message TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_created_at (created_at),
    INDEX idx_status (status)
) ENGINE=InnoDB;
