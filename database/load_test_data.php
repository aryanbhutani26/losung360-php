<?php
/**
 * Load Test Data Script
 * 
 * This script loads comprehensive test data for final integration testing
 * Usage: php database/load_test_data.php
 */

// Load database configuration
$config = require __DIR__ . '/../config/database.php';

try {
    // Connect to database
    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        $config['host'],
        $config['port'],
        $config['database'],
        $config['charset']
    );
    
    $pdo = new PDO($dsn, $config['username'], $config['password'], $config['options']);
    
    echo "Connected to database successfully.\n";
    echo "Loading test data...\n\n";
    
    // Read and execute test data SQL
    $testDataSQL = file_get_contents(__DIR__ . '/test_data.sql');
    
    // Remove comments and split by semicolons
    $lines = explode("\n", $testDataSQL);
    $cleanSQL = '';
    foreach ($lines as $line) {
        $line = trim($line);
        // Skip empty lines and comment lines
        if (empty($line) || strpos($line, '--') === 0) {
            continue;
        }
        $cleanSQL .= $line . "\n";
    }
    
    // Split by semicolons and execute each statement
    $statements = array_filter(
        array_map('trim', explode(';', $cleanSQL)),
        function($stmt) {
            return !empty($stmt);
        }
    );
    
    foreach ($statements as $statement) {
        if (!empty($statement)) {
            try {
                $pdo->exec($statement);
            } catch (PDOException $e) {
                echo "Warning: " . $e->getMessage() . "\n";
            }
        }
    }
    
    echo "Test data loaded successfully!\n\n";
    
    // Display summary
    echo "=== Test Data Summary ===\n";
    
    $courierCount = $pdo->query("SELECT COUNT(*) FROM couriers")->fetchColumn();
    echo "Couriers: $courierCount\n";
    
    $ordersByStatus = $pdo->query("
        SELECT status, COUNT(*) as count 
        FROM orders 
        GROUP BY status
    ")->fetchAll(PDO::FETCH_ASSOC);
    
    echo "Orders:\n";
    $totalOrders = 0;
    foreach ($ordersByStatus as $row) {
        echo "  - {$row['status']}: {$row['count']}\n";
        $totalOrders += $row['count'];
    }
    echo "  - Total: $totalOrders\n";
    
    $assignmentCount = $pdo->query("SELECT COUNT(*) FROM order_assignments")->fetchColumn();
    echo "Assignments: $assignmentCount\n";
    
    $logCount = $pdo->query("SELECT COUNT(*) FROM assignment_logs")->fetchColumn();
    echo "Logs: $logCount\n";
    
    echo "\n=== Courier Availability ===\n";
    $availableCouriers = $pdo->query("
        SELECT 
            name,
            serviceable_locations,
            daily_capacity,
            current_assigned_count,
            (daily_capacity - current_assigned_count) as available_capacity
        FROM couriers
        ORDER BY available_capacity DESC
    ")->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($availableCouriers as $courier) {
        $status = $courier['available_capacity'] > 0 ? 'Available' : 'At Capacity';
        echo sprintf(
            "%-20s | Locations: %-30s | Capacity: %3d/%3d | %s\n",
            $courier['name'],
            $courier['serviceable_locations'],
            $courier['current_assigned_count'],
            $courier['daily_capacity'],
            $status
        );
    }
    
    echo "\n=== Orders by Location ===\n";
    $ordersByLocation = $pdo->query("
        SELECT 
            delivery_location,
            status,
            COUNT(*) as count
        FROM orders
        GROUP BY delivery_location, status
        ORDER BY delivery_location, status
    ")->fetchAll(PDO::FETCH_ASSOC);
    
    $locationSummary = [];
    foreach ($ordersByLocation as $row) {
        $location = $row['delivery_location'];
        if (!isset($locationSummary[$location])) {
            $locationSummary[$location] = ['NEW' => 0, 'ASSIGNED' => 0, 'UNASSIGNED' => 0];
        }
        $locationSummary[$location][$row['status']] = $row['count'];
    }
    
    foreach ($locationSummary as $location => $counts) {
        $total = array_sum($counts);
        echo sprintf(
            "%-15s | NEW: %2d | ASSIGNED: %2d | UNASSIGNED: %2d | Total: %2d\n",
            $location,
            $counts['NEW'],
            $counts['ASSIGNED'],
            $counts['UNASSIGNED'],
            $total
        );
    }
    
    echo "\nTest data is ready for integration testing!\n";
    
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage() . "\n";
    exit(1);
}
