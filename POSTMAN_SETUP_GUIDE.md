# Postman Setup Guide - API Testing

## ✅ API is Now Working!

The API has been fixed and is now accessible at:
```
http://localhost/Asssignment/api
```

---

## 📋 Quick Setup Steps

### 1. Import Postman Collection
1. Open Postman
2. Click "Import" button (top left)
3. Select file: `Bulk_Order_Assignment_API.postman_collection.json`
4. Click "Import"

### 2. Verify Base URL
The collection should automatically have the base URL set to:
```
http://localhost/Asssignment
```

To verify:
1. Click on the collection name
2. Go to "Variables" tab
3. Check that `base_url` = `http://localhost/Asssignment`

### 3. Test the APIs

#### Test 1: Get Unassigned Orders
```
GET {{base_url}}/api/orders/unassigned?limit=5
```

**Expected Response:**
```json
{
  "success": true,
  "data": [
    {
      "order_id": 1,
      "order_date": "2024-01-15 08:00:00",
      "delivery_location": "Downtown",
      "order_value": "150.50",
      "status": "NEW"
    }
  ],
  "pagination": {
    "page": 1,
    "limit": 5,
    "total": 20
  }
}
```

#### Test 2: Get Available Couriers
```
GET {{base_url}}/api/couriers/available?location=Downtown
```

**Expected Response:**
```json
{
  "success": true,
  "data": [
    {
      "id": 10,
      "name": "Henry Moore",
      "serviceable_locations": ["Downtown", "Midtown", "Uptown", "Suburbs"],
      "daily_capacity": 100,
      "current_assigned_count": 50,
      "available_capacity": 50
    }
  ]
}
```

#### Test 3: Bulk Assign Orders
```
POST {{base_url}}/api/assignments/bulk
Content-Type: application/json

{
  "order_ids": [1, 2, 3, 4, 5]
}
```

**Expected Response:**
```json
{
  "success": true,
  "summary": {
    "total_requested": 5,
    "successfully_assigned": 5,
    "failed": 0
  },
  "assignments": [
    {
      "order_id": 1,
      "courier_id": 10,
      "courier_name": "Henry Moore",
      "status": "assigned"
    }
  ],
  "failures": []
}
```

#### Test 4: Get Assignment History
```
GET {{base_url}}/api/assignments?page=1&limit=10
```

**Expected Response:**
```json
{
  "success": true,
  "data": [
    {
      "assignment_id": 1,
      "order_id": 21,
      "agent_id": 1,
      "agent_name": "John Doe",
      "assignment_date": "2024-01-14 08:05:00",
      "order_value": "150.00",
      "delivery_location": "Downtown"
    }
  ],
  "pagination": {
    "page": 1,
    "limit": 10,
    "total": 15
  }
}
```

---

## 🔧 Troubleshooting

### Issue: 404 Not Found
**Solution:** Make sure Apache is running and the URL is correct:
- URL should be: `http://localhost/Asssignment/api/...`
- NOT: `http://localhost/api/...`

### Issue: 500 Internal Server Error
**Solution:** Check that:
1. Database is running (MySQL in XAMPP)
2. Test data is loaded: `php database/load_test_data.php`
3. Database credentials are correct in `config/database.php`

### Issue: Empty Response
**Solution:** Load test data:
```bash
C:\xampp\php\php.exe database/load_test_data.php
```

### Issue: Connection Refused
**Solution:** Make sure Apache is running in XAMPP Control Panel

---

## 📊 Test Data Summary

After loading test data, you should have:
- **20 NEW orders** (ready for assignment)
- **15 ASSIGNED orders** (already assigned)
- **5 UNASSIGNED orders** (failed previous attempts)
- **10 couriers** with varying capacities
- **15 existing assignments**

---

## 🎯 Recommended Testing Workflow

### Workflow 1: Complete Assignment Process
1. **GET** `/api/orders/unassigned` - See available orders
2. **GET** `/api/couriers/available` - Check courier availability
3. **POST** `/api/assignments/bulk` - Assign orders (use order IDs from step 1)
4. **GET** `/api/assignments` - Verify assignments were created
5. **GET** `/api/orders/unassigned` - Confirm orders were removed

### Workflow 2: Location-Specific Assignment
1. **GET** `/api/orders/unassigned` - Get all unassigned orders
2. **GET** `/api/couriers/available?location=Downtown` - Check Downtown couriers
3. **POST** `/api/assignments/bulk` - Assign Downtown orders
4. **GET** `/api/assignments?courier_id=X` - View assignments for specific courier

### Workflow 3: Error Testing
1. **POST** `/api/assignments/bulk` with `{"order_ids": []}` - Should return 400
2. **POST** `/api/assignments/bulk` with `{"order_ids": [99999]}` - Should handle gracefully
3. **GET** `/api/orders/unassigned?page=-1` - Should return 400

---

## ✅ API Status: WORKING

All endpoints are now functional and ready for testing!

**Base URL:** `http://localhost/Asssignment/api`

**Available Endpoints:**
- ✅ GET `/api/orders/unassigned`
- ✅ GET `/api/couriers/available`
- ✅ POST `/api/assignments/bulk`
- ✅ GET `/api/assignments`

Happy Testing! 🚀

