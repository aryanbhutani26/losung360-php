# Bulk Order Assignment System - API Documentation

## Overview

The Bulk Order Assignment System provides REST APIs for managing orders, couriers, and bulk assignment operations. All endpoints return JSON responses and use standard HTTP status codes.

**Base URL**: `http://localhost/api`

**Content-Type**: `application/json`

---

## Table of Contents

1. [Authentication](#authentication)
2. [Error Handling](#error-handling)
3. [Endpoints](#endpoints)
   - [GET /api/orders/unassigned](#get-apiordersunassigned)
   - [GET /api/couriers/available](#get-apicouriersavailable)
   - [POST /api/assignments/bulk](#post-apiassignmentsbulk)
   - [GET /api/assignments](#get-apiassignments)
4. [Data Models](#data-models)
5. [Testing Guide](#testing-guide)

---

## Authentication

Currently, the API does not require authentication. For production deployment, consider implementing:
- API key authentication
- OAuth 2.0
- JWT tokens

---

## Error Handling

### Standard Error Response Format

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

### HTTP Status Codes

| Status Code | Description |
|------------|-------------|
| 200 | Success - Request completed successfully |
| 400 | Bad Request - Invalid input parameters |
| 404 | Not Found - Resource not found |
| 500 | Internal Server Error - Server-side error occurred |

### Common Error Types

| Error Type | Description | HTTP Status |
|-----------|-------------|-------------|
| ValidationError | Invalid input data | 400 |
| DatabaseError | Database operation failed | 500 |
| NotFoundError | Requested resource not found | 404 |
| ConcurrencyError | Transaction conflict occurred | 500 |

---

## Endpoints

### GET /api/orders/unassigned

Retrieve orders that are awaiting assignment (status: NEW or UNASSIGNED).

#### Request

```http
GET /api/orders/unassigned?page=1&limit=100
```

#### Query Parameters

| Parameter | Type | Required | Default | Description |
|-----------|------|----------|---------|-------------|
| page | integer | No | 1 | Page number (minimum: 1) |
| limit | integer | No | 100 | Results per page (minimum: 1, maximum: 1000) |

#### Success Response (200 OK)

```json
{
  "success": true,
  "data": [
    {
      "order_id": 123,
      "order_date": "2024-01-15 10:30:00",
      "delivery_location": "Downtown",
      "order_value": 150.50,
      "status": "NEW"
    },
    {
      "order_id": 124,
      "order_date": "2024-01-15 11:00:00",
      "delivery_location": "Midtown",
      "order_value": 89.99,
      "status": "UNASSIGNED"
    }
  ],
  "pagination": {
    "page": 1,
    "limit": 100,
    "total": 450
  }
}
```

#### Error Response (400 Bad Request)

```json
{
  "success": false,
  "error": "ValidationError",
  "message": "Invalid pagination parameters",
  "details": [
    {
      "field": "page",
      "message": "Page must be a positive integer"
    }
  ]
}
```

#### Example Usage

```bash
# Get first page with default limit
curl -X GET "http://localhost/api/orders/unassigned"

# Get second page with 50 results
curl -X GET "http://localhost/api/orders/unassigned?page=2&limit=50"
```

---

### GET /api/couriers/available

Retrieve couriers with available capacity (current_assigned_count < daily_capacity).

#### Request

```http
GET /api/couriers/available?location=Downtown
```

#### Query Parameters

| Parameter | Type | Required | Default | Description |
|-----------|------|----------|---------|-------------|
| location | string | No | null | Filter by serviceable location |

#### Success Response (200 OK)

```json
{
  "success": true,
  "data": [
    {
      "id": 5,
      "name": "John Doe",
      "serviceable_locations": ["Downtown", "Midtown"],
      "daily_capacity": 50,
      "current_assigned_count": 30,
      "available_capacity": 20
    },
    {
      "id": 7,
      "name": "Jane Smith",
      "serviceable_locations": ["Downtown", "Uptown"],
      "daily_capacity": 40,
      "current_assigned_count": 25,
      "available_capacity": 15
    }
  ]
}
```

#### Notes

- Results are sorted by available_capacity in descending order
- If location parameter is provided, only couriers servicing that location are returned
- available_capacity is calculated as: daily_capacity - current_assigned_count

#### Example Usage

```bash
# Get all available couriers
curl -X GET "http://localhost/api/couriers/available"

# Get couriers available for Downtown
curl -X GET "http://localhost/api/couriers/available?location=Downtown"
```

---

### POST /api/assignments/bulk

Assign multiple orders to couriers in a single operation.

#### Request

```http
POST /api/assignments/bulk
Content-Type: application/json
```

```json
{
  "order_ids": [123, 124, 125, 126]
}
```

#### Request Body

| Field | Type | Required | Description |
|-------|------|----------|-------------|
| order_ids | array[integer] | Yes | Array of order IDs to assign |

#### Success Response (200 OK)

```json
{
  "success": true,
  "summary": {
    "total_requested": 4,
    "successfully_assigned": 3,
    "failed": 1
  },
  "assignments": [
    {
      "order_id": 123,
      "courier_id": 5,
      "courier_name": "John Doe",
      "status": "assigned"
    },
    {
      "order_id": 124,
      "courier_id": 5,
      "courier_name": "John Doe",
      "status": "assigned"
    },
    {
      "order_id": 125,
      "courier_id": 7,
      "courier_name": "Jane Smith",
      "status": "assigned"
    }
  ],
  "failures": [
    {
      "order_id": 126,
      "reason": "No available courier for location: Uptown"
    }
  ]
}
```

#### Error Response (400 Bad Request)

```json
{
  "success": false,
  "error": "ValidationError",
  "message": "Invalid request body",
  "details": [
    {
      "field": "order_ids",
      "message": "order_ids must be a non-empty array"
    }
  ]
}
```

#### Error Response (500 Internal Server Error)

```json
{
  "success": false,
  "error": "DatabaseError",
  "message": "Database connection failed"
}
```

#### Assignment Logic

1. Orders are grouped by delivery_location
2. For each location, available couriers are fetched and sorted by capacity
3. Orders are assigned to couriers with the most available capacity
4. If a courier reaches capacity, the next courier is used
5. If no couriers are available for a location, the order is marked UNASSIGNED
6. Partial success is supported - some orders may succeed while others fail

#### Example Usage

```bash
# Assign multiple orders
curl -X POST "http://localhost/api/assignments/bulk" \
  -H "Content-Type: application/json" \
  -d '{"order_ids": [123, 124, 125]}'

# Assign single order
curl -X POST "http://localhost/api/assignments/bulk" \
  -H "Content-Type: application/json" \
  -d '{"order_ids": [123]}'
```

---

### GET /api/assignments

View assignment history with optional filtering.

#### Request

```http
GET /api/assignments?date=2024-01-15&courier_id=5&page=1&limit=50
```

#### Query Parameters

| Parameter | Type | Required | Default | Description |
|-----------|------|----------|---------|-------------|
| date | string | No | null | Filter by assignment date (YYYY-MM-DD) |
| order_id | integer | No | null | Filter by specific order ID |
| courier_id | integer | No | null | Filter by specific courier ID |
| page | integer | No | 1 | Page number (minimum: 1) |
| limit | integer | No | 50 | Results per page (minimum: 1, maximum: 1000) |

#### Success Response (200 OK)

```json
{
  "success": true,
  "data": [
    {
      "assignment_id": 1001,
      "order_id": 123,
      "agent_id": 5,
      "agent_name": "John Doe",
      "assignment_date": "2024-01-15 14:30:00",
      "order_value": 150.50,
      "delivery_location": "Downtown"
    },
    {
      "assignment_id": 1002,
      "order_id": 124,
      "agent_id": 5,
      "agent_name": "John Doe",
      "assignment_date": "2024-01-15 14:30:05",
      "order_value": 89.99,
      "delivery_location": "Midtown"
    }
  ],
  "pagination": {
    "page": 1,
    "limit": 50,
    "total": 120
  }
}
```

#### Example Usage

```bash
# Get all assignments
curl -X GET "http://localhost/api/assignments"

# Get assignments for specific date
curl -X GET "http://localhost/api/assignments?date=2024-01-15"

# Get assignments for specific courier
curl -X GET "http://localhost/api/assignments?courier_id=5"

# Get assignments for specific order
curl -X GET "http://localhost/api/assignments?order_id=123"

# Combine filters with pagination
curl -X GET "http://localhost/api/assignments?date=2024-01-15&courier_id=5&page=2&limit=25"
```

---

## Data Models

### Order

| Field | Type | Description |
|-------|------|-------------|
| order_id | integer | Unique order identifier (auto-increment) |
| order_date | datetime | Order creation timestamp |
| delivery_location | string | Delivery destination (max 100 chars) |
| order_value | decimal | Order value in currency (2 decimal places) |
| status | enum | Order status: NEW, ASSIGNED, UNASSIGNED |
| updated_at | timestamp | Last update timestamp |

**Validation Rules**:
- order_value must be positive (> 0)
- delivery_location cannot be empty
- status must be one of: NEW, ASSIGNED, UNASSIGNED

### Courier

| Field | Type | Description |
|-------|------|-------------|
| id | integer | Unique courier identifier (auto-increment) |
| name | string | Courier name (max 100 chars) |
| serviceable_locations | array[string] | List of locations courier can service |
| daily_capacity | integer | Maximum orders per day |
| current_assigned_count | integer | Current number of assigned orders |
| available_capacity | integer | Calculated: daily_capacity - current_assigned_count |
| updated_at | timestamp | Last update timestamp |

**Validation Rules**:
- daily_capacity must be positive (> 0)
- serviceable_locations must contain at least one location
- current_assigned_count must be >= 0
- current_assigned_count must be <= daily_capacity

### Assignment

| Field | Type | Description |
|-------|------|-------------|
| assignment_id | integer | Unique assignment identifier (auto-increment) |
| order_id | integer | Foreign key to orders table (unique) |
| agent_id | integer | Foreign key to couriers table |
| assignment_date | datetime | Assignment timestamp |

**Additional Fields** (from joins):
- agent_name: Courier name
- delivery_location: Order delivery location
- order_value: Order value

**Constraints**:
- order_id must be unique (one assignment per order)
- order_id must reference existing order
- agent_id must reference existing courier

---

## Testing Guide

### Manual Testing with cURL

#### 1. Test Unassigned Orders Endpoint

```bash
# Basic request
curl -X GET "http://localhost/api/orders/unassigned"

# With pagination
curl -X GET "http://localhost/api/orders/unassigned?page=1&limit=10"

# Test invalid pagination
curl -X GET "http://localhost/api/orders/unassigned?page=-1"
```

#### 2. Test Available Couriers Endpoint

```bash
# All available couriers
curl -X GET "http://localhost/api/couriers/available"

# Filter by location
curl -X GET "http://localhost/api/couriers/available?location=Downtown"
```

#### 3. Test Bulk Assignment Endpoint

```bash
# Successful assignment
curl -X POST "http://localhost/api/assignments/bulk" \
  -H "Content-Type: application/json" \
  -d '{"order_ids": [1, 2, 3]}'

# Test with invalid data
curl -X POST "http://localhost/api/assignments/bulk" \
  -H "Content-Type: application/json" \
  -d '{"order_ids": []}'

# Test with non-existent orders
curl -X POST "http://localhost/api/assignments/bulk" \
  -H "Content-Type: application/json" \
  -d '{"order_ids": [99999]}'
```

#### 4. Test Assignment History Endpoint

```bash
# All assignments
curl -X GET "http://localhost/api/assignments"

# Filter by date
curl -X GET "http://localhost/api/assignments?date=2024-01-15"

# Filter by courier
curl -X GET "http://localhost/api/assignments?courier_id=5"

# Filter by order
curl -X GET "http://localhost/api/assignments?order_id=123"
```

### Testing Workflow

1. **Setup Test Data**:
   ```bash
   # Run database setup script
   php database/setup.php
   ```

2. **Verify Unassigned Orders**:
   ```bash
   curl -X GET "http://localhost/api/orders/unassigned"
   ```

3. **Check Available Couriers**:
   ```bash
   curl -X GET "http://localhost/api/couriers/available"
   ```

4. **Perform Bulk Assignment**:
   ```bash
   curl -X POST "http://localhost/api/assignments/bulk" \
     -H "Content-Type: application/json" \
     -d '{"order_ids": [1, 2, 3, 4, 5]}'
   ```

5. **Verify Assignment Results**:
   ```bash
   curl -X GET "http://localhost/api/assignments"
   ```

6. **Check Updated Order Status**:
   ```bash
   curl -X GET "http://localhost/api/orders/unassigned"
   ```

### Expected Behaviors

#### Successful Assignment
- Order status changes from NEW to ASSIGNED
- Assignment record is created
- Courier current_assigned_count increases
- Response includes assignment details

#### Failed Assignment
- Order status changes to UNASSIGNED
- No assignment record is created
- Courier count remains unchanged
- Response includes failure reason

#### Partial Success
- Some orders are assigned successfully
- Some orders fail with reasons
- Response includes both successes and failures
- Successful assignments persist even if others fail

### Performance Testing

```bash
# Test with 100 orders
curl -X POST "http://localhost/api/assignments/bulk" \
  -H "Content-Type: application/json" \
  -d '{"order_ids": [1,2,3,...,100]}'

# Measure response time (should be < 3 seconds for 100 orders)
time curl -X POST "http://localhost/api/assignments/bulk" \
  -H "Content-Type: application/json" \
  -d '{"order_ids": [1,2,3,...,100]}'
```

### Concurrent Testing

```bash
# Run multiple assignments simultaneously
for i in {1..5}; do
  curl -X POST "http://localhost/api/assignments/bulk" \
    -H "Content-Type: application/json" \
    -d "{\"order_ids\": [$((i*10)), $((i*10+1)), $((i*10+2))]}" &
done
wait

# Verify no duplicate assignments
curl -X GET "http://localhost/api/assignments"
```

---

## Common Use Cases

### Use Case 1: Daily Order Processing

```bash
# 1. Get all unassigned orders
ORDERS=$(curl -s "http://localhost/api/orders/unassigned" | jq -r '.data[].order_id')

# 2. Convert to JSON array
ORDER_IDS=$(echo $ORDERS | jq -s '.')

# 3. Assign all orders
curl -X POST "http://localhost/api/assignments/bulk" \
  -H "Content-Type: application/json" \
  -d "{\"order_ids\": $ORDER_IDS}"
```

### Use Case 2: Location-Specific Assignment

```bash
# 1. Get unassigned orders for Downtown
DOWNTOWN_ORDERS=$(curl -s "http://localhost/api/orders/unassigned" | \
  jq -r '.data[] | select(.delivery_location=="Downtown") | .order_id')

# 2. Check available couriers for Downtown
curl -X GET "http://localhost/api/couriers/available?location=Downtown"

# 3. Assign Downtown orders
curl -X POST "http://localhost/api/assignments/bulk" \
  -H "Content-Type: application/json" \
  -d "{\"order_ids\": [$(echo $DOWNTOWN_ORDERS | tr '\n' ',')]}"
```

### Use Case 3: Assignment Verification

```bash
# 1. Perform assignment
RESULT=$(curl -s -X POST "http://localhost/api/assignments/bulk" \
  -H "Content-Type: application/json" \
  -d '{"order_ids": [1, 2, 3]}')

# 2. Check for failures
FAILURES=$(echo $RESULT | jq '.failures')

# 3. If failures exist, investigate
if [ "$FAILURES" != "[]" ]; then
  echo "Some assignments failed:"
  echo $FAILURES | jq '.'
fi
```

---

## Troubleshooting

### Issue: "Database connection failed"

**Solution**:
1. Check MySQL service is running
2. Verify database credentials in `config/database.php`
3. Ensure database `order_management` exists
4. Check database user has proper permissions

### Issue: "No available courier for location"

**Solution**:
1. Verify couriers exist for the delivery location
2. Check courier capacity: `curl "http://localhost/api/couriers/available?location=YourLocation"`
3. Ensure couriers have available capacity (current_assigned_count < daily_capacity)

### Issue: "Duplicate assignment" error

**Solution**:
- This is expected behavior - orders can only be assigned once
- Check if order is already assigned: `curl "http://localhost/api/assignments?order_id=123"`
- Use only NEW or UNASSIGNED orders for bulk assignment

### Issue: Slow response times

**Solution**:
1. Check database indexes are created
2. Reduce pagination limit
3. Use location filters to reduce result set
4. Monitor database query performance

---

## Rate Limits and Performance

### Recommended Limits

- **Bulk Assignment**: Maximum 1000 orders per request
- **Pagination**: Maximum 1000 results per page
- **Concurrent Requests**: Maximum 10 simultaneous bulk assignments

### Performance Expectations

| Operation | Expected Time |
|-----------|---------------|
| GET unassigned orders (100 results) | < 100ms |
| GET available couriers | < 50ms |
| POST bulk assignment (100 orders) | < 3 seconds |
| POST bulk assignment (1000 orders) | < 30 seconds |
| GET assignments (50 results) | < 100ms |

---

## Support and Contact

For issues, questions, or feature requests:
- Check the troubleshooting section above
- Review the test suite in `/tests` directory
- Consult the design document at `.kiro/specs/bulk-order-assignment/design.md`

---

## Changelog

### Version 1.0.0 (2024-01-15)
- Initial API release
- Four core endpoints implemented
- Bulk assignment with partial success support
- Comprehensive error handling
