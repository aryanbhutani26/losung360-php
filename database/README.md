# Database Setup Guide

This directory contains the database schema and setup scripts for the Bulk Order Assignment System.

## Prerequisites

- MySQL 8.0+ installed and running
- PHP 7.4+ with PDO MySQL extension
- MySQL credentials with CREATE DATABASE privileges

## Files

- `schema.sql` - Complete database schema with all tables and indexes
- `sample_data.sql` - Sample data for testing (optional)
- `setup.php` - Automated setup script
- `test_connection.php` - Connection and schema verification script

## Quick Start

### 1. Configure Database Connection

Copy the environment template and configure your database credentials:

```bash
cp .env.example .env
```

Edit `.env` and set your MySQL credentials:

```
DB_HOST=localhost
DB_PORT=3306
DB_NAME=order_management
DB_USER=root
DB_PASS=your_password
```

### 2. Create Database Schema

Run the setup script to create the database and all tables:

```bash
php database/setup.php
```

To also load sample data for testing:

```bash
php database/setup.php --with-sample-data
```

### 3. Verify Connection

Test the database connection and verify the schema:

```bash
php database/test_connection.php
```

You should see output confirming:
- ✓ Connection successful
- ✓ All required tables exist
- ✓ All indexes are created

## Manual Setup

If you prefer to set up the database manually:

1. Connect to MySQL:
   ```bash
   mysql -u root -p
   ```

2. Execute the schema file:
   ```sql
   source database/schema.sql;
   ```

3. (Optional) Load sample data:
   ```sql
   source database/sample_data.sql;
   ```

## Database Schema

### Tables

1. **orders** - Stores delivery orders
   - Primary key: `order_id`
   - Indexes: `idx_status`, `idx_delivery_location`, `idx_order_date`
   - Constraints: `order_value > 0`

2. **couriers** - Stores courier information
   - Primary key: `id`
   - Indexes: `idx_capacity` (composite on current_assigned_count, daily_capacity)
   - Constraints: `daily_capacity > 0`, `current_assigned_count >= 0`, `current_assigned_count <= daily_capacity`

3. **order_assignments** - Stores order-to-courier assignments
   - Primary key: `assignment_id`
   - Unique constraint: `order_id` (prevents duplicate assignments)
   - Indexes: `idx_assignment_date`, `idx_agent_id`
   - Foreign keys: `order_id` → `orders`, `agent_id` → `couriers`

4. **assignment_logs** - Audit trail for all assignment operations
   - Primary key: `log_id`
   - Indexes: `idx_created_at`, `idx_status`

## Troubleshooting

### Connection Failed

If you see "Connection failed" error:

1. Verify MySQL is running:
   ```bash
   # Windows (XAMPP)
   Check XAMPP Control Panel
   
   # Linux/Mac
   sudo systemctl status mysql
   ```

2. Check credentials in `config/database.php`

3. Verify user has necessary privileges:
   ```sql
   GRANT ALL PRIVILEGES ON order_management.* TO 'your_user'@'localhost';
   FLUSH PRIVILEGES;
   ```

### Tables Don't Exist

If tables are missing:

1. Run the setup script:
   ```bash
   php database/setup.php
   ```

2. Check for SQL errors in the output

3. Verify MySQL version is 8.0+:
   ```bash
   mysql --version
   ```

### Permission Denied

If you get permission errors:

1. Ensure the database user has CREATE DATABASE privileges
2. Try connecting as root initially
3. Create a dedicated user with proper privileges:
   ```sql
   CREATE USER 'order_admin'@'localhost' IDENTIFIED BY 'secure_password';
   GRANT ALL PRIVILEGES ON order_management.* TO 'order_admin'@'localhost';
   FLUSH PRIVILEGES;
   ```

## Sample Data

The sample data includes:
- 5 couriers with various serviceable locations and capacities
- 10 orders with different locations and values
- All orders start with 'NEW' status
- All couriers start with 0 assigned orders

This data is useful for:
- Testing the bulk assignment algorithm
- Verifying API endpoints
- Running integration tests
- Manual testing and demonstration

## Next Steps

After setting up the database:

1. Implement the DatabaseConnection class (Task 2)
2. Create data models (Task 3)
3. Implement repository layer (Task 4)
4. Build the assignment engine (Task 7)
5. Create REST API endpoints (Task 10)

See `tasks.md` for the complete implementation plan.
