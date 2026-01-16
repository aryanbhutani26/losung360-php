# Bulk Order Assignment System

A PHP-based backend service for efficiently assigning delivery orders to couriers at scale, handling 1,000-10,000 orders per day with robust concurrency control and error handling.

---

## Table of Contents

- [Overview](#overview)
- [Features](#features)
- [System Requirements](#system-requirements)
- [Installation](#installation)
- [Quick Start](#quick-start)
- [API Documentation](#api-documentation)
- [Testing](#testing)
- [Architecture](#architecture)
- [Project Structure](#project-structure)
- [Configuration](#configuration)
- [Performance](#performance)
- [Troubleshooting](#troubleshooting)
- [Contributing](#contributing)
- [License](#license)

---

## Overview

The Bulk Order Assignment System automates the process of matching delivery orders to available couriers based on:
- **Location matching**: Couriers service specific delivery locations
- **Capacity constraints**: Each courier has a daily order limit
- **Concurrency control**: Prevents duplicate assignments and race conditions
- **Partial success handling**: Some orders can succeed even if others fail

### Key Capabilities

- ✅ Bulk assignment of multiple orders in a single operation
- ✅ Real-time courier availability checking
- ✅ Transaction-safe operations with automatic retry
- ✅ Comprehensive assignment history and audit trail
- ✅ RESTful JSON APIs for easy integration
- ✅ Property-based testing for correctness guarantees

---

## Features

### Core Functionality

- **Order Management**: Track orders through NEW → ASSIGNED/UNASSIGNED lifecycle
- **Courier Management**: Manage courier capacity and serviceable locations
- **Bulk Assignment**: Efficiently assign hundreds of orders in seconds
- **Assignment History**: Complete audit trail with filtering and pagination

### Technical Features

- **Transaction Safety**: All operations use database transactions
- **Concurrency Control**: Row-level locking prevents race conditions
- **Error Resilience**: Automatic retry with exponential backoff
- **Performance Optimization**: Indexed queries and batch processing
- **Comprehensive Testing**: 32 correctness properties validated via property-based tests

---

## System Requirements

### Required

- **PHP**: 7.4 or higher
- **MySQL**: 8.0 or higher
- **Composer**: Latest version
- **Web Server**: Apache (XAMPP) or Nginx

### Optional

- **Postman**: For GUI-based API testing
- **cURL**: For command-line API testing
- **Git**: For version control

---

## Installation

### 1. Clone Repository

```bash
git clone <repository-url>
cd bulk-order-assignment
```

### 2. Install Dependencies

```bash
composer install
```

### 3. Configure Database

Edit `config/database.php` with your MySQL credentials:

```php
return [
    'host' => 'localhost',
    'database' => 'order_management',
    'username' => 'root',
    'password' => 'your_password',
    'charset' => 'utf8mb4'
];
```

### 4. Set Up Database

```bash
php database/setup.php
```

This creates:
- Database: `order_management`
- Tables: `orders`, `couriers`, `order_assignments`, `assignment_logs`
- Indexes for performance
- Sample test data

### 5. Verify Installation

```bash
# Test database connection
php database/test_connection.php

# Expected output: "Database connection successful!"
```

---

## Quick Start

### Start Web Server

```bash
# Option 1: PHP built-in server
php -S localhost:8000 -t .

# Option 2: XAMPP
# Start Apache and MySQL from XAMPP control panel
```

### Test API

```bash
# Get unassigned orders
curl http://localhost/api/orders/unassigned

# Get available couriers
curl http://localhost/api/couriers/available

# Assign orders
curl -X POST http://localhost/api/assignments/bulk \
  -H "Content-Type: application/json" \
  -d '{"order_ids": [1, 2, 3]}'

# View assignment history
curl http://localhost/api/assignments
```

### Run Tests

```bash
# Run all tests
./vendor/bin/phpunit

# Run specific test suite
./vendor/bin/phpunit tests/Engine/

# Run with coverage
./vendor/bin/phpunit --coverage-html coverage/
```

---

## API Documentation

### Endpoints Overview

| Method | Endpoint | Description |
|--------|----------|-------------|
| GET | `/api/orders/unassigned` | Retrieve orders awaiting assignment |
| GET | `/api/couriers/available` | Retrieve couriers with capacity |
| POST | `/api/assignments/bulk` | Assign multiple orders to couriers |
| GET | `/api/assignments` | View assignment history |

### Example: Bulk Assignment

**Request**:
```bash
curl -X POST http://localhost/api/assignments/bulk \
  -H "Content-Type: application/json" \
  -d '{
    "order_ids": [1, 2, 3, 4, 5]
  }'
```

**Response**:
```json
{
  "success": true,
  "summary": {
    "total_requested": 5,
    "successfully_assigned": 4,
    "failed": 1
  },
  "assignments": [
    {
      "order_id": 1,
      "courier_id": 5,
      "courier_name": "John Doe",
      "status": "assigned"
    }
  ],
  "failures": [
    {
      "order_id": 5,
      "reason": "No available courier for location: Uptown"
    }
  ]
}
```

### Complete Documentation

For detailed API documentation, see:
- **[API_DOCUMENTATION.md](API_DOCUMENTATION.md)** - Complete API reference with examples
- **[ERROR_CODES.md](ERROR_CODES.md)** - Error codes and troubleshooting
- **[TESTING_GUIDE.md](TESTING_GUIDE.md)** - Testing procedures and scenarios

### Postman Collection

Import `Bulk_Order_Assignment_API.postman_collection.json` into Postman for:
- Pre-configured API requests
- Test workflows
- Environment variables

---

## Testing

### Test Categories

1. **Unit Tests**: Test individual components
   ```bash
   ./vendor/bin/phpunit tests/Models/
   ./vendor/bin/phpunit tests/Repositories/
   ```

2. **Property-Based Tests**: Validate universal correctness properties
   ```bash
   ./vendor/bin/phpunit --group property-test
   ```

3. **Integration Tests**: Test complete workflows
   ```bash
   ./vendor/bin/phpunit tests/Api/
   ```

### Test Coverage

The system includes 32 correctness properties covering:
- Order and courier validation
- Assignment completeness
- Transaction atomicity
- Concurrency control
- API response correctness
- Data integrity

**Coverage Goals**:
- Line coverage: > 80%
- Branch coverage: > 75%
- All 32 properties: 100% pass rate

### Manual Testing

See **[TESTING_GUIDE.md](TESTING_GUIDE.md)** for:
- Manual testing procedures
- Performance testing
- Concurrency testing
- Common test scenarios

---

## Architecture

### System Components

```
┌─────────────────┐
│   REST API      │  ← HTTP Requests (JSON)
│   Controllers   │
└────────┬────────┘
         │
         ↓
┌─────────────────┐
│  Assignment     │  ← Business Logic
│  Engine         │     - Bulk assignment algorithm
└────────┬────────┘     - Transaction management
         │              - Retry logic
         ↓
┌─────────────────┐
│  Repositories   │  ← Data Access Layer
│  (Order,        │     - Query execution
│   Courier,      │     - Data mapping
│   Assignment)   │
└────────┬────────┘
         │
         ↓
┌─────────────────┐
│   MySQL         │  ← Data Persistence
│   Database      │     - InnoDB engine
└─────────────────┘     - ACID transactions
```

### Key Design Principles

1. **Transaction Safety**: All assignment operations use database transactions
2. **Concurrency Control**: Row-level locking (SELECT FOR UPDATE)
3. **Partial Success**: Bulk operations continue after individual failures
4. **Performance**: Indexed queries, batch processing, efficient algorithms
5. **Error Resilience**: Retry logic with exponential backoff

### Technology Stack

- **Backend**: PHP 7.4+ with PDO
- **Database**: MySQL 8.0+ (InnoDB)
- **Testing**: PHPUnit with Eris (property-based testing)
- **Web Server**: Apache (XAMPP)
- **API Format**: RESTful JSON

---

## Project Structure

```
bulk-order-assignment/
├── api/
│   └── index.php                 # API entry point and routing
├── config/
│   └── database.php              # Database configuration
├── database/
│   ├── schema.sql                # Database schema
│   ├── sample_data.sql           # Test data
│   ├── setup.php                 # Database setup script
│   └── test_connection.php       # Connection test
├── src/
│   ├── Api/
│   │   ├── Controllers/          # API controllers
│   │   ├── Router.php            # Request routing
│   │   └── ApiResponse.php       # Response formatting
│   ├── Database/
│   │   └── DatabaseConnection.php # Database connection manager
│   ├── Engine/
│   │   └── AssignmentEngine.php  # Bulk assignment logic
│   ├── Logging/
│   │   └── AssignmentLogger.php  # Logging functionality
│   ├── Models/                   # Data models
│   │   ├── Order.php
│   │   ├── Courier.php
│   │   ├── Assignment.php
│   │   └── AssignmentResult.php
│   └── Repositories/             # Data access layer
│       ├── OrderRepository.php
│       ├── CourierRepository.php
│       └── AssignmentRepository.php
├── tests/
│   ├── Api/                      # API tests
│   ├── Database/                 # Database tests
│   ├── Engine/                   # Engine tests
│   ├── Logging/                  # Logging tests
│   ├── Models/                   # Model tests
│   └── Repositories/             # Repository tests
├── .kiro/specs/                  # Specification documents
│   └── bulk-order-assignment/
│       ├── requirements.md       # Requirements specification
│       ├── design.md             # Design document
│       └── tasks.md              # Implementation tasks
├── docs/                         # Implementation summaries
├── API_DOCUMENTATION.md          # Complete API reference
├── ERROR_CODES.md                # Error reference
├── TESTING_GUIDE.md              # Testing procedures
├── Bulk_Order_Assignment_API.postman_collection.json
├── composer.json                 # PHP dependencies
├── phpunit.xml                   # PHPUnit configuration
└── README.md                     # This file
```

---

## Configuration

### Database Configuration

Edit `config/database.php`:

```php
return [
    'host' => 'localhost',        // Database host
    'database' => 'order_management', // Database name
    'username' => 'root',         // Database user
    'password' => '',             // Database password
    'charset' => 'utf8mb4',       // Character set
    'port' => 3306                // MySQL port (optional)
];
```

### Environment Variables

Create `.env` file for environment-specific settings:

```env
DB_HOST=localhost
DB_DATABASE=order_management
DB_USERNAME=root
DB_PASSWORD=your_password

APP_ENV=development
APP_DEBUG=true
```

### Web Server Configuration

#### Apache (.htaccess)

```apache
RewriteEngine On
RewriteCond %{REQUEST_FILENAME} !-f
RewriteCond %{REQUEST_FILENAME} !-d
RewriteRule ^api/(.*)$ api/index.php [QSA,L]
```

#### Nginx

```nginx
location /api/ {
    try_files $uri $uri/ /api/index.php?$query_string;
}
```

---

## Performance

### Benchmarks

| Operation | Orders | Expected Time |
|-----------|--------|---------------|
| Bulk Assignment | 100 | < 3 seconds |
| Bulk Assignment | 1,000 | < 30 seconds |
| Bulk Assignment | 10,000 | < 5 minutes |
| GET Unassigned | 100 results | < 100ms |
| GET Available Couriers | All | < 50ms |
| GET Assignments | 50 results | < 100ms |

### Optimization Features

- **Database Indexes**: On status, location, date, capacity
- **Batch Processing**: Group orders by location
- **Efficient Queries**: Prepared statements, optimized joins
- **Connection Pooling**: Singleton database connection
- **Pagination**: Limit result set size

### Performance Testing

```bash
# Test 100 orders
time curl -X POST http://localhost/api/assignments/bulk \
  -H "Content-Type: application/json" \
  -d '{"order_ids": [1,2,3,...,100]}'

# Expected: < 3 seconds
```

---

## Troubleshooting

### Common Issues

#### Database Connection Failed

**Symptoms**: HTTP 500, "Database connection failed"

**Solutions**:
1. Check MySQL is running: `systemctl status mysql`
2. Verify credentials in `config/database.php`
3. Test connection: `php database/test_connection.php`

#### No Available Couriers

**Symptoms**: All assignments fail with "No available courier"

**Solutions**:
1. Check courier capacity: `curl http://localhost/api/couriers/available`
2. Verify couriers service the delivery locations
3. Reset courier counts if inconsistent:
   ```sql
   UPDATE couriers c
   SET current_assigned_count = (
     SELECT COUNT(*) FROM order_assignments WHERE agent_id = c.id
   );
   ```

#### Slow Performance

**Symptoms**: API responses take > 2 seconds

**Solutions**:
1. Verify indexes exist: `SHOW INDEX FROM orders;`
2. Check slow query log
3. Optimize tables: `OPTIMIZE TABLE orders, couriers, order_assignments;`
4. Reduce pagination limit

### Debug Mode

Enable detailed error reporting in `api/index.php`:

```php
error_reporting(E_ALL);
ini_set('display_errors', 1);
```

### Logs

Check logs for errors:

```bash
# PHP error log
tail -f /var/log/apache2/error.log

# Application logs (database)
mysql -u root -p order_management -e "
  SELECT * FROM assignment_logs 
  WHERE status = 'FAILED' 
  ORDER BY created_at DESC 
  LIMIT 10;
"
```

### Complete Troubleshooting Guide

See **[ERROR_CODES.md](ERROR_CODES.md)** for:
- Complete error reference
- Troubleshooting flowcharts
- Recovery procedures

---

## Contributing

### Development Workflow

1. **Create Feature Branch**
   ```bash
   git checkout -b feature/your-feature-name
   ```

2. **Make Changes**
   - Follow PSR-12 coding standards
   - Add tests for new functionality
   - Update documentation

3. **Run Tests**
   ```bash
   ./vendor/bin/phpunit
   ```

4. **Submit Pull Request**
   - Ensure all tests pass
   - Include description of changes
   - Reference related issues

### Coding Standards

- Follow PSR-12 PHP coding standards
- Use type hints for parameters and return types
- Write PHPDoc comments for all public methods
- Keep methods focused and single-purpose
- Use meaningful variable and method names

### Testing Requirements

- All new features must include tests
- Maintain > 80% code coverage
- Property-based tests for universal properties
- Unit tests for specific examples and edge cases

---

## License

[Specify your license here]

---

## Support and Documentation

### Documentation Files

- **[API_DOCUMENTATION.md](API_DOCUMENTATION.md)** - Complete API reference
- **[ERROR_CODES.md](ERROR_CODES.md)** - Error codes and troubleshooting
- **[TESTING_GUIDE.md](TESTING_GUIDE.md)** - Testing procedures
- **[.kiro/specs/bulk-order-assignment/requirements.md](.kiro/specs/bulk-order-assignment/requirements.md)** - Requirements specification
- **[.kiro/specs/bulk-order-assignment/design.md](.kiro/specs/bulk-order-assignment/design.md)** - Design document

### Quick Links

- [Installation](#installation)
- [Quick Start](#quick-start)
- [API Documentation](#api-documentation)
- [Testing](#testing)
- [Troubleshooting](#troubleshooting)

### Contact

For questions, issues, or feature requests:
- Review documentation above
- Check troubleshooting guides
- Review test implementations in `/tests`
- Consult design and requirements documents

---

## Changelog

### Version 1.0.0 (2024-01-15)

**Features**:
- Initial release
- Four core API endpoints
- Bulk assignment with partial success support
- Transaction-safe operations
- Automatic retry with exponential backoff
- Comprehensive error handling
- 32 correctness properties with property-based tests
- Complete API documentation

**Performance**:
- Handles 1,000-10,000 orders per day
- < 30 seconds for 1,000 order bulk assignment
- Indexed queries for fast retrieval

**Testing**:
- 150+ unit tests
- 32 property-based tests
- > 80% code coverage
- Integration tests for all endpoints

---

## Acknowledgments

Built with:
- PHP and PDO for robust database access
- MySQL InnoDB for ACID transactions
- PHPUnit for comprehensive testing
- Eris for property-based testing

---

**Ready to get started?** Follow the [Installation](#installation) and [Quick Start](#quick-start) guides above!
