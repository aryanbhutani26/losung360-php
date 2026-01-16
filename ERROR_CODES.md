# Error Codes and Messages Reference

## Overview

This document provides a comprehensive reference for all error codes, messages, and troubleshooting steps in the Bulk Order Assignment System.

---

## HTTP Status Codes

| Status Code | Meaning | When Used |
|------------|---------|-----------|
| 200 | OK | Request successful, including partial success scenarios |
| 400 | Bad Request | Invalid input parameters or request body |
| 404 | Not Found | Requested resource does not exist |
| 500 | Internal Server Error | Server-side error (database, system error) |

---

## Error Response Format

All errors follow this standard format:

```json
{
  "success": false,
  "error": "ErrorType",
  "message": "Human-readable error description",
  "details": [
    {
      "field": "field_name",
      "message": "Specific error message"
    }
  ]
}
```

---

## Validation Errors (HTTP 400)

### VE001: Missing Required Field

**Error Type**: `ValidationError`

**Message**: `Missing required field: {field_name}`

**Example**:
```json
{
  "success": false,
  "error": "ValidationError",
  "message": "Missing required field: order_ids",
  "details": [
    {
      "field": "order_ids",
      "message": "order_ids field is required"
    }
  ]
}
```

**Cause**: Required field not provided in request body

**Solution**: Include the required field in your request

---

### VE002: Empty Array

**Error Type**: `ValidationError`

**Message**: `{field_name} must be a non-empty array`

**Example**:
```json
{
  "success": false,
  "error": "ValidationError",
  "message": "order_ids must be a non-empty array",
  "details": [
    {
      "field": "order_ids",
      "message": "Array cannot be empty"
    }
  ]
}
```

**Cause**: Array field provided but contains no elements

**Solution**: Provide at least one element in the array

---

### VE003: Invalid Data Type

**Error Type**: `ValidationError`

**Message**: `Invalid data type for {field_name}`

**Example**:
```json
{
  "success": false,
  "error": "ValidationError",
  "message": "Invalid data type for order_ids",
  "details": [
    {
      "field": "order_ids",
      "message": "Expected array of integers"
    }
  ]
}
```

**Cause**: Field value is not the expected data type

**Solution**: Ensure field matches expected type (e.g., integer, string, array)

---

### VE004: Invalid Pagination Parameter

**Error Type**: `ValidationError`

**Message**: `Invalid pagination parameters`

**Example**:
```json
{
  "success": false,
  "error": "ValidationError",
  "message": "Invalid pagination parameters",
  "details": [
    {
      "field": "page",
      "message": "Page must be a positive integer"
    },
    {
      "field": "limit",
      "message": "Limit must be between 1 and 1000"
    }
  ]
}
```

**Cause**: Page or limit parameter is invalid (negative, zero, or exceeds maximum)

**Solution**: 
- Use positive integers for page (minimum: 1)
- Use limit between 1 and 1000

---

### VE005: Invalid Order Value

**Error Type**: `ValidationError`

**Message**: `Order value must be positive`

**Example**:
```json
{
  "success": false,
  "error": "ValidationError",
  "message": "Invalid order data",
  "details": [
    {
      "field": "order_value",
      "message": "Order value must be positive"
    }
  ]
}
```

**Cause**: Order value is zero or negative

**Solution**: Provide a positive order value (> 0)

---

### VE006: Empty Delivery Location

**Error Type**: `ValidationError`

**Message**: `Delivery location is required`

**Example**:
```json
{
  "success": false,
  "error": "ValidationError",
  "message": "Invalid order data",
  "details": [
    {
      "field": "delivery_location",
      "message": "Delivery location cannot be empty"
    }
  ]
}
```

**Cause**: Delivery location is null or empty string

**Solution**: Provide a valid delivery location

---

### VE007: Invalid Courier Capacity

**Error Type**: `ValidationError`

**Message**: `Daily capacity must be positive`

**Example**:
```json
{
  "success": false,
  "error": "ValidationError",
  "message": "Invalid courier data",
  "details": [
    {
      "field": "daily_capacity",
      "message": "Daily capacity must be a positive integer"
    }
  ]
}
```

**Cause**: Courier daily_capacity is zero or negative

**Solution**: Provide a positive daily capacity (> 0)

---

### VE008: Empty Serviceable Locations

**Error Type**: `ValidationError`

**Message**: `At least one serviceable location required`

**Example**:
```json
{
  "success": false,
  "error": "ValidationError",
  "message": "Invalid courier data",
  "details": [
    {
      "field": "serviceable_locations",
      "message": "Serviceable locations cannot be empty"
    }
  ]
}
```

**Cause**: Courier has no serviceable locations

**Solution**: Provide at least one serviceable location

---

### VE009: Invalid Date Format

**Error Type**: `ValidationError`

**Message**: `Invalid date format`

**Example**:
```json
{
  "success": false,
  "error": "ValidationError",
  "message": "Invalid date format",
  "details": [
    {
      "field": "date",
      "message": "Date must be in YYYY-MM-DD format"
    }
  ]
}
```

**Cause**: Date parameter not in correct format

**Solution**: Use YYYY-MM-DD format (e.g., 2024-01-15)

---

## Business Logic Errors (HTTP 200 with failures)

These are not HTTP errors but business logic failures reported in the response.

### BL001: No Available Courier

**Reported In**: Bulk assignment failures array

**Message**: `No available courier for location: {location}`

**Example**:
```json
{
  "success": true,
  "summary": {
    "total_requested": 1,
    "successfully_assigned": 0,
    "failed": 1
  },
  "assignments": [],
  "failures": [
    {
      "order_id": 123,
      "reason": "No available courier for location: Uptown"
    }
  ]
}
```

**Cause**: 
- No couriers service the delivery location
- All couriers for that location are at capacity

**Solution**:
- Add couriers for the location
- Increase courier capacity
- Wait for existing assignments to complete

---

### BL002: Order Already Assigned

**Reported In**: Bulk assignment failures array

**Message**: `Order already assigned`

**Example**:
```json
{
  "success": true,
  "summary": {
    "total_requested": 1,
    "successfully_assigned": 0,
    "failed": 1
  },
  "assignments": [],
  "failures": [
    {
      "order_id": 123,
      "reason": "Order already assigned"
    }
  ]
}
```

**Cause**: Order has already been assigned to a courier

**Solution**: 
- Check assignment history for the order
- Use only NEW or UNASSIGNED orders for bulk assignment

---

### BL003: Order Not Found

**Reported In**: Bulk assignment failures array

**Message**: `Order not found: {order_id}`

**Example**:
```json
{
  "success": true,
  "summary": {
    "total_requested": 1,
    "successfully_assigned": 0,
    "failed": 1
  },
  "assignments": [],
  "failures": [
    {
      "order_id": 99999,
      "reason": "Order not found: 99999"
    }
  ]
}
```

**Cause**: Order ID does not exist in database

**Solution**: Verify order ID exists before attempting assignment

---

### BL004: Order Not Assignable

**Reported In**: Bulk assignment failures array

**Message**: `Order status is not assignable: {status}`

**Example**:
```json
{
  "success": true,
  "summary": {
    "total_requested": 1,
    "successfully_assigned": 0,
    "failed": 1
  },
  "assignments": [],
  "failures": [
    {
      "order_id": 123,
      "reason": "Order status is not assignable: ASSIGNED"
    }
  ]
}
```

**Cause**: Order status is not NEW or UNASSIGNED

**Solution**: Only assign orders with status NEW or UNASSIGNED

---

### BL005: Courier Capacity Exceeded

**Reported In**: Bulk assignment failures array

**Message**: `Courier capacity exceeded during assignment`

**Example**:
```json
{
  "success": true,
  "summary": {
    "total_requested": 1,
    "successfully_assigned": 0,
    "failed": 1
  },
  "assignments": [],
  "failures": [
    {
      "order_id": 123,
      "reason": "Courier capacity exceeded during assignment"
    }
  ]
}
```

**Cause**: Courier reached capacity between selection and assignment (race condition)

**Solution**: System will automatically retry or select next available courier

---

## Database Errors (HTTP 500)

### DB001: Connection Failed

**Error Type**: `DatabaseError`

**Message**: `Database connection failed`

**Example**:
```json
{
  "success": false,
  "error": "DatabaseError",
  "message": "Database connection failed"
}
```

**Cause**: 
- MySQL server is not running
- Invalid database credentials
- Network connectivity issue

**Solution**:
1. Check MySQL service status: `systemctl status mysql`
2. Verify credentials in `config/database.php`
3. Test connection: `php database/test_connection.php`
4. Check firewall settings

---

### DB002: Query Execution Failed

**Error Type**: `DatabaseError`

**Message**: `Database query failed: {error_details}`

**Example**:
```json
{
  "success": false,
  "error": "DatabaseError",
  "message": "Database query failed: Table 'orders' doesn't exist"
}
```

**Cause**: 
- Database schema not set up
- Table or column missing
- SQL syntax error

**Solution**:
1. Run database setup: `php database/setup.php`
2. Verify schema: `mysql -u root -p order_management -e "SHOW TABLES;"`
3. Check error logs for details

---

### DB003: Transaction Failed

**Error Type**: `DatabaseError`

**Message**: `Transaction failed: {error_details}`

**Example**:
```json
{
  "success": false,
  "error": "DatabaseError",
  "message": "Transaction failed: Deadlock detected"
}
```

**Cause**: 
- Database deadlock
- Transaction timeout
- Lock wait timeout

**Solution**:
- System will automatically retry (up to 3 times)
- If persistent, check for long-running transactions
- Review transaction isolation level

---

### DB004: Constraint Violation

**Error Type**: `DatabaseError`

**Message**: `Database constraint violation: {constraint_name}`

**Example**:
```json
{
  "success": false,
  "error": "DatabaseError",
  "message": "Database constraint violation: Duplicate entry for order_id"
}
```

**Cause**: 
- Unique constraint violation
- Foreign key constraint violation
- Check constraint violation

**Solution**:
- For duplicate assignments: Order already assigned
- For foreign key: Referenced record doesn't exist
- For check constraint: Data violates business rule

---

### DB005: Lock Timeout

**Error Type**: `DatabaseError`

**Message**: `Lock wait timeout exceeded`

**Example**:
```json
{
  "success": false,
  "error": "DatabaseError",
  "message": "Lock wait timeout exceeded"
}
```

**Cause**: 
- Another transaction holds lock too long
- High concurrency causing lock contention

**Solution**:
- System will automatically retry
- If persistent, reduce concurrent operations
- Check for long-running transactions

---

## System Errors (HTTP 500)

### SYS001: Internal Server Error

**Error Type**: `InternalError`

**Message**: `An unexpected error occurred`

**Example**:
```json
{
  "success": false,
  "error": "InternalError",
  "message": "An unexpected error occurred"
}
```

**Cause**: 
- Unhandled exception
- System resource exhaustion
- Configuration error

**Solution**:
1. Check PHP error logs
2. Check system resources (memory, disk)
3. Review application logs
4. Contact system administrator

---

### SYS002: Configuration Error

**Error Type**: `ConfigurationError`

**Message**: `System configuration error: {details}`

**Example**:
```json
{
  "success": false,
  "error": "ConfigurationError",
  "message": "System configuration error: Missing database configuration"
}
```

**Cause**: 
- Missing configuration file
- Invalid configuration values
- Environment variables not set

**Solution**:
1. Verify `config/database.php` exists
2. Check all required configuration values
3. Review environment setup

---

## Retry and Recovery

### Automatic Retry

The system automatically retries certain operations:

| Error Type | Retry Count | Backoff Strategy |
|-----------|-------------|------------------|
| Database connection | 3 | Exponential (100ms, 200ms, 400ms) |
| Transaction conflict | 3 | Exponential (100ms, 200ms, 400ms) |
| Lock timeout | 3 | Exponential (100ms, 200ms, 400ms) |

### Manual Recovery

For persistent errors:

1. **Database Connection Issues**:
   ```bash
   # Restart MySQL
   sudo systemctl restart mysql
   
   # Test connection
   php database/test_connection.php
   ```

2. **Transaction Deadlocks**:
   ```sql
   -- Check for blocking transactions
   SELECT * FROM information_schema.innodb_locks;
   
   -- Kill blocking transaction if needed
   KILL <thread_id>;
   ```

3. **Capacity Issues**:
   ```sql
   -- Reset courier counts (if data is inconsistent)
   UPDATE couriers c
   SET current_assigned_count = (
     SELECT COUNT(*) FROM order_assignments WHERE agent_id = c.id
   );
   ```

---

## Logging

All errors are logged to `assignment_logs` table:

```sql
-- View recent errors
SELECT * FROM assignment_logs 
WHERE status = 'FAILED' 
ORDER BY created_at DESC 
LIMIT 10;

-- View errors for specific order
SELECT * FROM assignment_logs 
WHERE order_id = 123 
ORDER BY created_at DESC;

-- View retry attempts
SELECT * FROM assignment_logs 
WHERE operation = 'RETRY' 
ORDER BY created_at DESC;
```

---

## Troubleshooting Flowchart

```
Error Occurred
    |
    ├─ HTTP 400?
    |   └─ Check request format and validation
    |
    ├─ HTTP 404?
    |   └─ Verify resource exists
    |
    ├─ HTTP 500?
    |   ├─ Database error?
    |   |   ├─ Connection failed? → Check MySQL service
    |   |   ├─ Query failed? → Check schema
    |   |   └─ Transaction failed? → Check logs, will auto-retry
    |   |
    |   └─ System error?
    |       └─ Check error logs and system resources
    |
    └─ HTTP 200 with failures?
        └─ Business logic issue (no courier, already assigned, etc.)
```

---

## Quick Reference

### Most Common Errors

1. **Empty order_ids array** → VE002
2. **No available courier** → BL001
3. **Order already assigned** → BL002
4. **Database connection failed** → DB001
5. **Invalid pagination** → VE004

### Quick Fixes

| Error | Quick Fix |
|-------|-----------|
| VE002 | Provide non-empty order_ids array |
| BL001 | Add couriers or increase capacity |
| BL002 | Use only NEW/UNASSIGNED orders |
| DB001 | Start MySQL service |
| VE004 | Use page >= 1, limit 1-1000 |

---

## Support

For unresolved errors:
1. Check error logs: `tail -f /var/log/apache2/error.log`
2. Check application logs: `SELECT * FROM assignment_logs WHERE status='FAILED'`
3. Review API documentation: `API_DOCUMENTATION.md`
4. Review testing guide: `TESTING_GUIDE.md`
