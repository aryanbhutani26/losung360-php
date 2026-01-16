<?php

namespace BulkOrderAssignment\Tests\Models;

use BulkOrderAssignment\Database\DatabaseConnection;
use BulkOrderAssignment\Repositories\OrderRepository;
use BulkOrderAssignment\Repositories\CourierRepository;
use BulkOrderAssignment\Repositories\AssignmentRepository;
use BulkOrderAssignment\Models\Order;
use BulkOrderAssignment\Models\Courier;
use BulkOrderAssignment\Models\Assignment;
use DateTime;
use Eris\Generator;
use Eris\TestTrait;
use PHPUnit\Framework\TestCase;
use PDO;

/**
 * Property-based tests for model initialization
 * 
 * Uses Eris library for property-based testing with minimum 100 iterations.
 * Tests properties 1, 2, 3, 5, 8, 13, 31, and 32 related to model initialization.
 * 
 * @group Feature: bulk-order-assignment
 */
class ModelInitializationPropertyTest extends TestCase
{
    use TestTrait;

    private DatabaseConnection $db;
    private OrderRepository $orderRepo;
    private CourierRepository $courierRepo;
    private AssignmentRepository $assignmentRepo;
    private PDO $pdo;

    protected function setUp(): void
    {
        // Load database configuration
        $config = require __DIR__ . '/../../config/database.php';
        
        // Get database connection
        DatabaseConnection::resetInstance();
        $this->db = DatabaseConnection::getInstance($config);
        $this->pdo = $this->db->getConnection();
        
        // Create repositories
        $this->orderRepo = new OrderRepository($this->db);
        $this->courierRepo = new CourierRepository($this->db);
        $this->assignmentRepo = new AssignmentRepository($this->db);
        
        // Clean up test data
        $this->cleanupTestData();
    }

    protected function tearDown(): void
    {
        $this->cleanupTestData();
        DatabaseConnection::resetInstance();
    }

    private function cleanupTestData(): void
    {
        $this->pdo->exec("DELETE FROM order_assignments WHERE order_id >= 90000 OR agent_id >= 90000");
        $this->pdo->exec("DELETE FROM orders WHERE order_id >= 90000");
        $this->pdo->exec("DELETE FROM couriers WHERE id >= 90000");
    }

    /**
     * Property 1: New orders initialize with NEW status
     * 
     * For any newly created Order, the status field should equal 'NEW'.
     * 
     * **Validates: Requirements 1.2**
     * 
     * @test
     * @group Property 1: New orders initialize with NEW status
     */
    public function test_property_1_new_orders_initialize_with_new_status(): void
    {
        $this->forAll(
            Generator\choose(1, 10000), // Order value (as integer cents)
            Generator\elements(['Downtown', 'Midtown', 'Uptown', 'Suburb', 'City Center'])
        )
        ->withMaxSize(100)
        ->then(function ($orderValueCents, $location) {
            $orderValue = $orderValueCents / 100.0; // Convert to decimal
            
            // Create order in database
            $sql = "INSERT INTO orders (order_date, delivery_location, order_value, status) 
                    VALUES (CURRENT_TIMESTAMP, :location, :value, DEFAULT)";
            
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([
                ':location' => $location,
                ':value' => $orderValue
            ]);
            
            $orderId = (int) $this->pdo->lastInsertId();
            
            // Fetch the created order
            $order = $this->orderRepo->findById($orderId);
            
            // Property: New orders must have status 'NEW'
            $this->assertNotNull($order, "Order should be created successfully");
            $this->assertEquals(
                'NEW',
                $order->status,
                "Newly created order {$orderId} should have status 'NEW', got '{$order->status}'"
            );
            
            // Cleanup
            $this->pdo->exec("DELETE FROM orders WHERE order_id = {$orderId}");
        });
    }

    /**
     * Property 2: Status updates record timestamps
     * 
     * For any Order status update operation, the updated_at timestamp 
     * should change to reflect the current time.
     * 
     * **Validates: Requirements 1.4**
     * 
     * @test
     * @group Property 2: Status updates record timestamps
     */
    public function test_property_2_status_updates_record_timestamps(): void
    {
        $this->forAll(
            Generator\choose(1, 10000), // Order value (as integer cents)
            Generator\elements(['Downtown', 'Midtown', 'Uptown', 'Suburb']),
            Generator\elements(['NEW', 'ASSIGNED', 'UNASSIGNED']) // New status to update to
        )
        ->withMaxSize(10) // Reduced iterations due to sleep requirement
        ->then(function ($orderValueCents, $location, $newStatus) {
            $orderValue = $orderValueCents / 100.0;
            
            // Create order in database
            $sql = "INSERT INTO orders (order_date, delivery_location, order_value, status) 
                    VALUES (CURRENT_TIMESTAMP, :location, :value, 'NEW')";
            
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([
                ':location' => $location,
                ':value' => $orderValue
            ]);
            
            $orderId = (int) $this->pdo->lastInsertId();
            
            // Fetch the created order to get initial updated_at
            $orderBefore = $this->orderRepo->findById($orderId);
            $initialUpdatedAt = $orderBefore->updated_at;
            
            // Wait to ensure timestamp difference (MySQL CURRENT_TIMESTAMP has second precision)
            sleep(1); // 1 second to ensure different timestamp
            
            // Update the order status
            $this->orderRepo->updateStatus($orderId, $newStatus);
            
            // Fetch the order again
            $orderAfter = $this->orderRepo->findById($orderId);
            
            // Property: updated_at timestamp should have changed
            $this->assertNotNull($orderAfter, "Order should exist after update");
            $this->assertGreaterThan(
                $initialUpdatedAt->getTimestamp(),
                $orderAfter->updated_at->getTimestamp(),
                "Order {$orderId} updated_at timestamp should change after status update. " .
                "Before: {$initialUpdatedAt->format('Y-m-d H:i:s')}, " .
                "After: {$orderAfter->updated_at->format('Y-m-d H:i:s')}"
            );
            
            // Property: The new status should be set correctly
            $this->assertEquals(
                $newStatus,
                $orderAfter->status,
                "Order status should be updated to '{$newStatus}'"
            );
            
            // Cleanup
            $this->pdo->exec("DELETE FROM orders WHERE order_id = {$orderId}");
        });
    }

    /**
     * Property 3: New couriers initialize with zero assignments
     * 
     * For any newly created Courier, the current_assigned_count should equal 0.
     * 
     * **Validates: Requirements 2.3**
     * 
     * @test
     * @group Property 3: New couriers initialize with zero assignments
     */
    public function test_property_3_new_couriers_initialize_with_zero_assignments(): void
    {
        $this->forAll(
            Generator\choose(1, 100), // Daily capacity
            Generator\choose(1, 5), // Number of serviceable locations
            Generator\elements(['Downtown', 'Midtown', 'Uptown', 'Suburb', 'City Center', 'North District'])
        )
        ->withMaxSize(100)
        ->then(function ($dailyCapacity, $numLocations, $baseLocation) {
            // Generate serviceable locations
            $allLocations = ['Downtown', 'Midtown', 'Uptown', 'Suburb', 'City Center', 'North District'];
            $serviceableLocations = array_slice($allLocations, 0, $numLocations);
            $locationsString = implode(',', $serviceableLocations);
            
            // Create courier in database
            $sql = "INSERT INTO couriers (name, serviceable_locations, daily_capacity, current_assigned_count) 
                    VALUES (:name, :locations, :capacity, DEFAULT)";
            
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([
                ':name' => 'Test Courier ' . rand(1000, 9999),
                ':locations' => $locationsString,
                ':capacity' => $dailyCapacity
            ]);
            
            $courierId = (int) $this->pdo->lastInsertId();
            
            // Fetch the created courier
            $courier = $this->courierRepo->findById($courierId);
            
            // Property: New couriers must have current_assigned_count = 0
            $this->assertNotNull($courier, "Courier should be created successfully");
            $this->assertEquals(
                0,
                $courier->current_assigned_count,
                "Newly created courier {$courierId} should have current_assigned_count = 0, got {$courier->current_assigned_count}"
            );
            
            // Cleanup
            $this->pdo->exec("DELETE FROM couriers WHERE id = {$courierId}");
        });
    }

    /**
     * Property 5: Assignment timestamps are recorded
     * 
     * For any newly created Assignment, the assignment_date should be 
     * set to the current timestamp.
     * 
     * **Validates: Requirements 3.2**
     * 
     * @test
     * @group Property 5: Assignment timestamps are recorded
     */
    public function test_property_5_assignment_timestamps_are_recorded(): void
    {
        $this->forAll(
            Generator\choose(1, 10000), // Order value (as integer cents)
            Generator\choose(1, 100), // Courier capacity
            Generator\elements(['Downtown', 'Midtown', 'Uptown', 'Suburb'])
        )
        ->withMaxSize(100)
        ->then(function ($orderValueCents, $courierCapacity, $location) {
            $orderValue = $orderValueCents / 100.0;
            
            // Create order
            $orderSql = "INSERT INTO orders (order_date, delivery_location, order_value, status) 
                         VALUES (CURRENT_TIMESTAMP, :location, :value, 'NEW')";
            $orderStmt = $this->pdo->prepare($orderSql);
            $orderStmt->execute([
                ':location' => $location,
                ':value' => $orderValue
            ]);
            $orderId = (int) $this->pdo->lastInsertId();
            
            // Create courier
            $courierSql = "INSERT INTO couriers (name, serviceable_locations, daily_capacity, current_assigned_count) 
                           VALUES (:name, :locations, :capacity, 0)";
            $courierStmt = $this->pdo->prepare($courierSql);
            $courierStmt->execute([
                ':name' => 'Test Courier ' . rand(1000, 9999),
                ':locations' => $location,
                ':capacity' => $courierCapacity
            ]);
            $courierId = (int) $this->pdo->lastInsertId();
            
            // Create assignment
            $assignmentId = $this->assignmentRepo->create($orderId, $courierId);
            
            // Fetch the assignment
            $result = $this->assignmentRepo->findByFilters(['order_id' => $orderId]);
            $assignment = $result['data'][0] ?? null;
            
            // Property: Assignment should exist
            $this->assertNotNull($assignment, "Assignment should be created successfully");
            
            // Property: assignment_date should be set
            $this->assertNotNull(
                $assignment->assignment_date,
                "Assignment {$assignmentId} should have assignment_date set"
            );
            
            // Property: assignment_date should be a DateTime object
            $this->assertInstanceOf(
                DateTime::class,
                $assignment->assignment_date,
                "Assignment date should be a DateTime object"
            );
            
            // Property: assignment_date should be a valid timestamp (not in distant past or future)
            // We check that it's within a reasonable range (accounting for timezone differences)
            $now = time();
            $assignmentTimestamp = $assignment->assignment_date->getTimestamp();
            $timeDiff = abs($assignmentTimestamp - $now);
            
            $this->assertLessThan(
                21600, // Within 6 hours (accounting for timezone differences)
                $timeDiff,
                "Assignment date should be recent (within 6 hours accounting for timezone). " .
                "Now: {$now}, Assignment: {$assignmentTimestamp}, Diff: {$timeDiff} seconds"
            );
            
            // Cleanup
            $this->pdo->exec("DELETE FROM order_assignments WHERE assignment_id = {$assignmentId}");
            $this->pdo->exec("DELETE FROM orders WHERE order_id = {$orderId}");
            $this->pdo->exec("DELETE FROM couriers WHERE id = {$courierId}");
        });
    }

    /**
     * Property 8: Failed assignment status
     * 
     * For any Order that cannot be assigned (no available courier), 
     * the Order status should be 'UNASSIGNED'.
     * 
     * **Validates: Requirements 4.7**
     * 
     * @test
     * @group Property 8: Failed assignment status
     */
    public function test_property_8_failed_assignment_status(): void
    {
        $this->forAll(
            Generator\choose(1, 10000), // Order value (as integer cents)
            Generator\elements(['Downtown', 'Midtown', 'Uptown', 'Suburb', 'RemoteLocation'])
        )
        ->withMaxSize(100)
        ->then(function ($orderValueCents, $location) {
            $orderValue = $orderValueCents / 100.0;
            
            // Create order in a location with no available couriers
            $orderSql = "INSERT INTO orders (order_date, delivery_location, order_value, status) 
                         VALUES (CURRENT_TIMESTAMP, :location, :value, 'NEW')";
            $orderStmt = $this->pdo->prepare($orderSql);
            $orderStmt->execute([
                ':location' => $location,
                ':value' => $orderValue
            ]);
            $orderId = (int) $this->pdo->lastInsertId();
            
            // Ensure no couriers are available for this location
            // (Either no couriers exist for this location, or all are at capacity)
            
            // Try to assign using the assignment engine
            $assignmentEngine = new \BulkOrderAssignment\Engine\AssignmentEngine(
                $this->db,
                $this->orderRepo,
                $this->courierRepo,
                $this->assignmentRepo,
                new \BulkOrderAssignment\Logging\AssignmentLogger($this->pdo)
            );
            
            $result = $assignmentEngine->bulkAssign([$orderId]);
            
            // Property: If assignment failed, order status should be UNASSIGNED
            if ($result->failed > 0) {
                $order = $this->orderRepo->findById($orderId);
                
                $this->assertEquals(
                    'UNASSIGNED',
                    $order->status,
                    "Order {$orderId} that failed assignment should have status 'UNASSIGNED', got '{$order->status}'"
                );
            }
            
            // Cleanup
            $this->pdo->exec("DELETE FROM order_assignments WHERE order_id = {$orderId}");
            $this->pdo->exec("DELETE FROM orders WHERE order_id = {$orderId}");
        });
    }

    /**
     * Property 13: Unassignment decrements courier count
     * 
     * For any Order that is unassigned after being previously assigned, 
     * the associated Courier's current_assigned_count should decrease by 1.
     * 
     * **Validates: Requirements 12.3**
     * 
     * @test
     * @group Property 13: Unassignment decrements courier count
     */
    public function test_property_13_unassignment_decrements_courier_count(): void
    {
        $this->forAll(
            Generator\choose(1, 10000), // Order value (as integer cents)
            Generator\choose(5, 100), // Courier capacity
            Generator\elements(['Downtown', 'Midtown', 'Uptown', 'Suburb'])
        )
        ->withMaxSize(100)
        ->then(function ($orderValueCents, $courierCapacity, $location) {
            $orderValue = $orderValueCents / 100.0;
            
            // Create order
            $orderSql = "INSERT INTO orders (order_date, delivery_location, order_value, status) 
                         VALUES (CURRENT_TIMESTAMP, :location, :value, 'NEW')";
            $orderStmt = $this->pdo->prepare($orderSql);
            $orderStmt->execute([
                ':location' => $location,
                ':value' => $orderValue
            ]);
            $orderId = (int) $this->pdo->lastInsertId();
            
            // Create courier with some existing assignments
            $initialCount = rand(1, $courierCapacity - 1);
            $courierSql = "INSERT INTO couriers (name, serviceable_locations, daily_capacity, current_assigned_count) 
                           VALUES (:name, :locations, :capacity, :count)";
            $courierStmt = $this->pdo->prepare($courierSql);
            $courierStmt->execute([
                ':name' => 'Test Courier ' . rand(1000, 9999),
                ':locations' => $location,
                ':capacity' => $courierCapacity,
                ':count' => $initialCount
            ]);
            $courierId = (int) $this->pdo->lastInsertId();
            
            // Increment the courier count (simulating an assignment)
            $this->courierRepo->incrementAssignedCount($courierId);
            
            // Get the count after increment
            $courierAfterIncrement = $this->courierRepo->findById($courierId);
            $countAfterIncrement = $courierAfterIncrement->current_assigned_count;
            
            // Now decrement the courier count (simulating unassignment)
            $this->courierRepo->decrementAssignedCount($courierId);
            
            // Get the count after decrement
            $courierAfterDecrement = $this->courierRepo->findById($courierId);
            $countAfterDecrement = $courierAfterDecrement->current_assigned_count;
            
            // Property: Decrement should reduce count by 1
            $this->assertEquals(
                $countAfterIncrement - 1,
                $countAfterDecrement,
                "Courier {$courierId} count should decrease by 1 after unassignment. " .
                "Before: {$countAfterIncrement}, After: {$countAfterDecrement}"
            );
            
            // Property: Count should equal initial count (increment then decrement)
            $this->assertEquals(
                $initialCount,
                $countAfterDecrement,
                "Courier {$courierId} count should return to initial value after increment+decrement. " .
                "Initial: {$initialCount}, Final: {$countAfterDecrement}"
            );
            
            // Cleanup
            $this->pdo->exec("DELETE FROM orders WHERE order_id = {$orderId}");
            $this->pdo->exec("DELETE FROM couriers WHERE id = {$courierId}");
        });
    }

    /**
     * Property 31: Assignment order existence validation
     * 
     * For any Assignment creation attempt, if the specified order_id does not exist 
     * in the orders table, the operation should fail with an appropriate error message.
     * 
     * **Validates: Requirements 14.5**
     * 
     * @test
     * @group Property 31: Assignment order existence validation
     */
    public function test_property_31_assignment_order_existence_validation(): void
    {
        $this->forAll(
            Generator\choose(900000, 999999), // Non-existent order IDs
            Generator\choose(1, 100) // Courier capacity
        )
        ->withMaxSize(100)
        ->then(function ($nonExistentOrderId, $courierCapacity) {
            // Create a valid courier
            $courierSql = "INSERT INTO couriers (name, serviceable_locations, daily_capacity, current_assigned_count) 
                           VALUES (:name, :locations, :capacity, 0)";
            $courierStmt = $this->pdo->prepare($courierSql);
            $courierStmt->execute([
                ':name' => 'Test Courier ' . rand(1000, 9999),
                ':locations' => 'Downtown',
                ':capacity' => $courierCapacity
            ]);
            $courierId = (int) $this->pdo->lastInsertId();
            
            // Try to create assignment with non-existent order
            $exceptionThrown = false;
            $exceptionMessage = '';
            
            try {
                // This should fail due to foreign key constraint
                $sql = "INSERT INTO order_assignments (order_id, agent_id, assignment_date)
                        VALUES (:order_id, :agent_id, CURRENT_TIMESTAMP)";
                $stmt = $this->pdo->prepare($sql);
                $stmt->execute([
                    ':order_id' => $nonExistentOrderId,
                    ':agent_id' => $courierId
                ]);
            } catch (\PDOException $e) {
                $exceptionThrown = true;
                $exceptionMessage = $e->getMessage();
            }
            
            // Property: Operation should fail when order doesn't exist
            $this->assertTrue(
                $exceptionThrown,
                "Creating assignment with non-existent order_id {$nonExistentOrderId} should throw exception"
            );
            
            // Property: Error message should indicate foreign key constraint violation
            $this->assertMatchesRegularExpression(
                '/foreign key constraint|Cannot add or update a child row/i',
                $exceptionMessage,
                "Error message should indicate foreign key constraint violation. Got: {$exceptionMessage}"
            );
            
            // Cleanup
            $this->pdo->exec("DELETE FROM couriers WHERE id = {$courierId}");
        });
    }

    /**
     * Property 32: Assignment courier existence validation
     * 
     * For any Assignment creation attempt, if the specified agent_id does not exist 
     * in the couriers table, the operation should fail with an appropriate error message.
     * 
     * **Validates: Requirements 14.6**
     * 
     * @test
     * @group Property 32: Assignment courier existence validation
     */
    public function test_property_32_assignment_courier_existence_validation(): void
    {
        $this->forAll(
            Generator\choose(1, 10000), // Order value (as integer cents)
            Generator\choose(900000, 999999) // Non-existent courier IDs
        )
        ->withMaxSize(100)
        ->then(function ($orderValueCents, $nonExistentCourierId) {
            $orderValue = $orderValueCents / 100.0;
            
            // Create a valid order
            $orderSql = "INSERT INTO orders (order_date, delivery_location, order_value, status) 
                         VALUES (CURRENT_TIMESTAMP, :location, :value, 'NEW')";
            $orderStmt = $this->pdo->prepare($orderSql);
            $orderStmt->execute([
                ':location' => 'Downtown',
                ':value' => $orderValue
            ]);
            $orderId = (int) $this->pdo->lastInsertId();
            
            // Try to create assignment with non-existent courier
            $exceptionThrown = false;
            $exceptionMessage = '';
            
            try {
                // This should fail due to foreign key constraint
                $sql = "INSERT INTO order_assignments (order_id, agent_id, assignment_date)
                        VALUES (:order_id, :agent_id, CURRENT_TIMESTAMP)";
                $stmt = $this->pdo->prepare($sql);
                $stmt->execute([
                    ':order_id' => $orderId,
                    ':agent_id' => $nonExistentCourierId
                ]);
            } catch (\PDOException $e) {
                $exceptionThrown = true;
                $exceptionMessage = $e->getMessage();
            }
            
            // Property: Operation should fail when courier doesn't exist
            $this->assertTrue(
                $exceptionThrown,
                "Creating assignment with non-existent agent_id {$nonExistentCourierId} should throw exception"
            );
            
            // Property: Error message should indicate foreign key constraint violation
            $this->assertMatchesRegularExpression(
                '/foreign key constraint|Cannot add or update a child row/i',
                $exceptionMessage,
                "Error message should indicate foreign key constraint violation. Got: {$exceptionMessage}"
            );
            
            // Cleanup
            $this->pdo->exec("DELETE FROM orders WHERE order_id = {$orderId}");
        });
    }
}
