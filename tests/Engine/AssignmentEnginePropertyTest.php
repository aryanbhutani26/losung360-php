<?php

namespace BulkOrderAssignment\Tests\Engine;

use BulkOrderAssignment\Database\DatabaseConnection;
use BulkOrderAssignment\Engine\AssignmentEngine;
use BulkOrderAssignment\Repositories\OrderRepository;
use BulkOrderAssignment\Repositories\CourierRepository;
use BulkOrderAssignment\Repositories\AssignmentRepository;
use BulkOrderAssignment\Logging\AssignmentLogger;
use DateTime;
use Eris\Generator;
use Eris\TestTrait;
use PHPUnit\Framework\TestCase;
use PDO;

/**
 * Property-based tests for AssignmentEngine
 * 
 * Uses Eris library for property-based testing with minimum 100 iterations.
 * Tests properties related to assignment engine core logic.
 * 
 * @group Feature: bulk-order-assignment
 */
class AssignmentEnginePropertyTest extends TestCase
{
    use TestTrait;

    private DatabaseConnection $db;
    private PDO $pdo;
    private OrderRepository $orderRepo;
    private CourierRepository $courierRepo;
    private AssignmentRepository $assignmentRepo;
    private AssignmentLogger $logger;
    private AssignmentEngine $engine;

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
        $this->logger = new AssignmentLogger($this->pdo);
        
        // Create assignment engine
        $this->engine = new AssignmentEngine(
            $this->db,
            $this->orderRepo,
            $this->courierRepo,
            $this->assignmentRepo,
            $this->logger
        );
        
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
        $this->pdo->exec("DELETE FROM assignment_logs WHERE order_id >= 90000 OR order_id IS NULL");
        $this->pdo->exec("DELETE FROM order_assignments WHERE order_id >= 90000");
        $this->pdo->exec("DELETE FROM orders WHERE order_id >= 90000");
        $this->pdo->exec("DELETE FROM couriers WHERE id >= 90000");
    }

    /**
     * Create a test order in the database
     * 
     * @param array $data Order data
     * @return int The created order ID
     */
    private function createTestOrder(array $data = []): int
    {
        $defaults = [
            'order_date' => date('Y-m-d H:i:s'),
            'delivery_location' => 'Downtown',
            'order_value' => 100.00,
            'status' => 'NEW'
        ];

        $data = array_merge($defaults, $data);

        $sql = "INSERT INTO orders (order_date, delivery_location, order_value, status) 
                VALUES (:order_date, :delivery_location, :order_value, :status)";
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($data);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Create a test courier in the database
     * 
     * @param array $data Courier data
     * @return int The created courier ID
     */
    private function createTestCourier(array $data = []): int
    {
        $defaults = [
            'name' => 'Test Courier',
            'serviceable_locations' => 'Downtown',
            'daily_capacity' => 10,
            'current_assigned_count' => 0
        ];

        $data = array_merge($defaults, $data);

        $sql = "INSERT INTO couriers (name, serviceable_locations, daily_capacity, current_assigned_count) 
                VALUES (:name, :serviceable_locations, :daily_capacity, :current_assigned_count)";
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($data);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Property 7: Successful assignment completeness
     * 
     * For any successfully assigned Order, all of the following must be true:
     * - Order status equals 'ASSIGNED'
     * - An Assignment record exists with the order_id
     * - The assigned Courier's current_assigned_count has increased by 1
     * - The Courier services the Order's delivery_location
     * 
     * **Validates: Requirements 4.2, 4.3, 4.4, 4.5, 4.6**
     * 
     * @test
     * @group Property 7: Successful assignment completeness
     */
    public function test_property_7_successful_assignment_completeness(): void
    {
        $this->forAll(
            Generator\elements(['Downtown', 'Midtown', 'Uptown']), // Order location
            Generator\choose(1, 20), // Courier initial capacity usage
            Generator\choose(25, 50)  // Courier daily capacity
        )
        ->withMaxSize(100)
        ->then(function ($location, $initialCount, $dailyCapacity) {
            // Ensure courier has available capacity
            if ($initialCount >= $dailyCapacity) {
                $initialCount = $dailyCapacity - 1;
            }

            // Create a test order
            $orderId = $this->createTestOrder([
                'delivery_location' => $location,
                'order_value' => 150.00,
                'status' => 'NEW',
                'order_date' => date('Y-m-d H:i:s')
            ]);

            // Create a courier that services this location
            $courierId = $this->createTestCourier([
                'name' => 'Test Courier ' . rand(1000, 9999),
                'serviceable_locations' => $location,
                'daily_capacity' => $dailyCapacity,
                'current_assigned_count' => $initialCount
            ]);

            // Record initial state
            $initialCourier = $this->courierRepo->findById($courierId);
            $initialAssignedCount = $initialCourier->current_assigned_count;

            // Perform bulk assignment
            $result = $this->engine->bulkAssign([$orderId]);

            // Property: Assignment should succeed
            $this->assertEquals(
                1,
                $result->successfully_assigned,
                "Assignment should succeed for order {$orderId} with available courier {$courierId}"
            );

            // Property 1: Order status should be 'ASSIGNED'
            $updatedOrder = $this->orderRepo->findById($orderId);
            $this->assertNotNull($updatedOrder, "Order {$orderId} should exist");
            $this->assertEquals(
                'ASSIGNED',
                $updatedOrder->status,
                "Order {$orderId} status should be 'ASSIGNED' after successful assignment"
            );

            // Property 2: Assignment record should exist
            $assignmentExists = $this->assignmentRepo->existsForOrder($orderId);
            $this->assertTrue(
                $assignmentExists,
                "Assignment record should exist for order {$orderId}"
            );

            // Property 3: Courier's current_assigned_count should increase by 1
            $updatedCourier = $this->courierRepo->findById($courierId);
            $this->assertNotNull($updatedCourier, "Courier {$courierId} should exist");
            $this->assertEquals(
                $initialAssignedCount + 1,
                $updatedCourier->current_assigned_count,
                "Courier {$courierId} assigned count should increase by 1 " .
                "(was {$initialAssignedCount}, now {$updatedCourier->current_assigned_count})"
            );

            // Property 4: Courier should service the order's location
            $this->assertTrue(
                $updatedCourier->servicesLocation($location),
                "Courier {$courierId} should service location '{$location}'"
            );

            // Cleanup
            $this->pdo->exec("DELETE FROM assignment_logs WHERE order_id = {$orderId}");
            $this->pdo->exec("DELETE FROM order_assignments WHERE order_id = {$orderId}");
            $this->pdo->exec("DELETE FROM orders WHERE order_id = {$orderId}");
            $this->pdo->exec("DELETE FROM couriers WHERE id = {$courierId}");
        });
    }

    /**
     * Property 10: Bulk processing completeness
     * 
     * For any bulk assignment request with N order IDs, the response should 
     * account for all N orders (sum of successful + failed counts equals N).
     * 
     * **Validates: Requirements 4.1, 8.3, 8.4, 8.5**
     * 
     * @test
     * @group Property 10: Bulk processing completeness
     */
    public function test_property_10_bulk_processing_completeness(): void
    {
        $this->forAll(
            Generator\choose(1, 15) // Number of orders to create
        )
        ->withMaxSize(100)
        ->then(function ($numOrders) {
            $orderIds = [];
            $courierIds = [];

            // Create orders with various locations
            $locations = ['Downtown', 'Midtown', 'Uptown'];
            for ($i = 0; $i < $numOrders; $i++) {
                $location = $locations[$i % count($locations)];
                $orderId = $this->createTestOrder([
                    'delivery_location' => $location,
                    'order_value' => 100.00 + $i,
                    'status' => 'NEW',
                    'order_date' => date('Y-m-d H:i:s', time() + $i)
                ]);
                $orderIds[] = $orderId;
            }

            // Create couriers for each location with sufficient capacity
            foreach ($locations as $location) {
                $courierId = $this->createTestCourier([
                    'name' => 'Courier for ' . $location,
                    'serviceable_locations' => $location,
                    'daily_capacity' => 100,
                    'current_assigned_count' => 0
                ]);
                $courierIds[] = $courierId;
            }

            // Perform bulk assignment
            $result = $this->engine->bulkAssign($orderIds);

            // Property: Total requested should equal number of order IDs
            $this->assertEquals(
                $numOrders,
                $result->total_requested,
                "total_requested should equal the number of order IDs provided ({$numOrders})"
            );

            // Property: Sum of successful + failed should equal total requested
            $totalProcessed = $result->successfully_assigned + $result->failed;
            $this->assertEquals(
                $result->total_requested,
                $totalProcessed,
                "Sum of successfully_assigned ({$result->successfully_assigned}) + " .
                "failed ({$result->failed}) should equal total_requested ({$result->total_requested})"
            );

            // Property: All orders should be accounted for
            $this->assertEquals(
                $numOrders,
                $totalProcessed,
                "All {$numOrders} orders should be accounted for in the result"
            );

            // Property: Number of assignment objects should equal successfully_assigned count
            $this->assertCount(
                $result->successfully_assigned,
                $result->assignments,
                "Number of assignment objects should match successfully_assigned count"
            );

            // Property: Number of failure objects should equal failed count
            $this->assertCount(
                $result->failed,
                $result->failures,
                "Number of failure objects should match failed count"
            );

            // Cleanup
            foreach ($orderIds as $orderId) {
                $this->pdo->exec("DELETE FROM assignment_logs WHERE order_id = {$orderId}");
                $this->pdo->exec("DELETE FROM order_assignments WHERE order_id = {$orderId}");
                $this->pdo->exec("DELETE FROM orders WHERE order_id = {$orderId}");
            }
            foreach ($courierIds as $courierId) {
                $this->pdo->exec("DELETE FROM couriers WHERE id = {$courierId}");
            }
        });
    }

    /**
     * Property 11: Partial success isolation
     * 
     * For any bulk assignment operation where some assignments fail, 
     * the successfully assigned Orders should remain ASSIGNED and their 
     * Assignment records should persist.
     * 
     * **Validates: Requirements 11.1, 11.4**
     * 
     * @test
     * @group Property 11: Partial success isolation
     */
    public function test_property_11_partial_success_isolation(): void
    {
        $this->forAll(
            Generator\choose(3, 10), // Number of orders with couriers
            Generator\choose(2, 8)   // Number of orders without couriers
        )
        ->withMaxSize(100)
        ->then(function ($numWithCouriers, $numWithoutCouriers) {
            $orderIdsWithCouriers = [];
            $orderIdsWithoutCouriers = [];
            $courierIds = [];

            // Create orders that WILL be assigned (have available couriers)
            for ($i = 0; $i < $numWithCouriers; $i++) {
                $orderId = $this->createTestOrder([
                    'delivery_location' => 'Downtown',
                    'order_value' => 100.00 + $i,
                    'status' => 'NEW',
                    'order_date' => date('Y-m-d H:i:s', time() + $i)
                ]);
                $orderIdsWithCouriers[] = $orderId;
            }

            // Create orders that will NOT be assigned (no couriers for location)
            for ($i = 0; $i < $numWithoutCouriers; $i++) {
                $orderId = $this->createTestOrder([
                    'delivery_location' => 'RemoteIsland', // No courier services this location
                    'order_value' => 200.00 + $i,
                    'status' => 'NEW',
                    'order_date' => date('Y-m-d H:i:s', time() + $numWithCouriers + $i)
                ]);
                $orderIdsWithoutCouriers[] = $orderId;
            }

            // Create courier only for Downtown (not for RemoteIsland)
            $courierId = $this->createTestCourier([
                'name' => 'Downtown Courier',
                'serviceable_locations' => 'Downtown',
                'daily_capacity' => 100,
                'current_assigned_count' => 0
            ]);
            $courierIds[] = $courierId;

            // Combine all order IDs
            $allOrderIds = array_merge($orderIdsWithCouriers, $orderIdsWithoutCouriers);

            // Perform bulk assignment
            $result = $this->engine->bulkAssign($allOrderIds);

            // Property: Some assignments should succeed
            $this->assertGreaterThan(
                0,
                $result->successfully_assigned,
                "Some assignments should succeed (orders with available couriers)"
            );

            // Property: Some assignments should fail
            $this->assertGreaterThan(
                0,
                $result->failed,
                "Some assignments should fail (orders without available couriers)"
            );

            // Property: Successfully assigned orders should have ASSIGNED status
            foreach ($orderIdsWithCouriers as $orderId) {
                $order = $this->orderRepo->findById($orderId);
                $this->assertNotNull($order, "Order {$orderId} should exist");
                $this->assertEquals(
                    'ASSIGNED',
                    $order->status,
                    "Order {$orderId} should have ASSIGNED status (partial success isolation)"
                );
            }

            // Property: Successfully assigned orders should have assignment records
            foreach ($orderIdsWithCouriers as $orderId) {
                $assignmentExists = $this->assignmentRepo->existsForOrder($orderId);
                $this->assertTrue(
                    $assignmentExists,
                    "Assignment record should exist for order {$orderId} (partial success isolation)"
                );
            }

            // Property: Failed orders should have UNASSIGNED status
            foreach ($orderIdsWithoutCouriers as $orderId) {
                $order = $this->orderRepo->findById($orderId);
                $this->assertNotNull($order, "Order {$orderId} should exist");
                $this->assertEquals(
                    'UNASSIGNED',
                    $order->status,
                    "Order {$orderId} should have UNASSIGNED status (no courier available)"
                );
            }

            // Property: Failed orders should NOT have assignment records
            foreach ($orderIdsWithoutCouriers as $orderId) {
                $assignmentExists = $this->assignmentRepo->existsForOrder($orderId);
                $this->assertFalse(
                    $assignmentExists,
                    "Assignment record should NOT exist for order {$orderId} (assignment failed)"
                );
            }

            // Cleanup
            foreach ($allOrderIds as $orderId) {
                $this->pdo->exec("DELETE FROM assignment_logs WHERE order_id = {$orderId}");
                $this->pdo->exec("DELETE FROM order_assignments WHERE order_id = {$orderId}");
                $this->pdo->exec("DELETE FROM orders WHERE order_id = {$orderId}");
            }
            foreach ($courierIds as $courierId) {
                $this->pdo->exec("DELETE FROM couriers WHERE id = {$courierId}");
            }
        });
    }

    /**
     * Property 6: No duplicate assignments under concurrency
     * 
     * For any Order, even when multiple concurrent bulk assignment operations 
     * are executed, at most one Assignment record should exist for that order_id.
     * 
     * This test simulates concurrent assignment attempts by trying to assign 
     * the same order multiple times and verifying that only one assignment 
     * is created.
     * 
     * **Validates: Requirements 3.4, 5.1**
     * 
     * @test
     * @group Property 6: No duplicate assignments under concurrency
     */
    public function test_property_6_no_duplicate_assignments_under_concurrency(): void
    {
        $this->forAll(
            Generator\choose(2, 5) // Number of concurrent assignment attempts
        )
        ->withMaxSize(100)
        ->then(function ($numAttempts) {
            // Create a test order
            $orderId = $this->createTestOrder([
                'delivery_location' => 'Downtown',
                'order_value' => 150.00,
                'status' => 'NEW',
                'order_date' => date('Y-m-d H:i:s')
            ]);

            // Create multiple couriers that service this location
            $courierIds = [];
            for ($i = 0; $i < $numAttempts; $i++) {
                $courierId = $this->createTestCourier([
                    'name' => 'Concurrent Courier ' . ($i + 1),
                    'serviceable_locations' => 'Downtown',
                    'daily_capacity' => 50,
                    'current_assigned_count' => 0
                ]);
                $courierIds[] = $courierId;
            }

            // Attempt to assign the same order multiple times
            // This simulates concurrent assignment operations
            $results = [];
            for ($i = 0; $i < $numAttempts; $i++) {
                $result = $this->engine->bulkAssign([$orderId]);
                $results[] = $result;
            }

            // Property 1: At most one assignment should succeed
            $totalSuccessful = array_sum(array_map(fn($r) => $r->successfully_assigned, $results));
            $this->assertLessThanOrEqual(
                1,
                $totalSuccessful,
                "At most one assignment should succeed for order {$orderId} " .
                "across {$numAttempts} concurrent attempts (got {$totalSuccessful} successful)"
            );

            // Property 2: Exactly one assignment record should exist
            $assignmentCount = 0;
            $assignmentFilters = $this->assignmentRepo->findByFilters(['order_id' => $orderId], 1, 100);
            $assignmentCount = count($assignmentFilters['data']);
            
            $this->assertLessThanOrEqual(
                1,
                $assignmentCount,
                "At most one assignment record should exist for order {$orderId} " .
                "(found {$assignmentCount} records)"
            );

            // Property 3: If assignment exists, order status should be ASSIGNED
            if ($assignmentCount === 1) {
                $order = $this->orderRepo->findById($orderId);
                $this->assertNotNull($order, "Order {$orderId} should exist");
                $this->assertEquals(
                    'ASSIGNED',
                    $order->status,
                    "Order {$orderId} should have ASSIGNED status when assignment exists"
                );
            }

            // Property 4: If no assignment exists, order status should be NEW or UNASSIGNED
            if ($assignmentCount === 0) {
                $order = $this->orderRepo->findById($orderId);
                $this->assertNotNull($order, "Order {$orderId} should exist");
                $this->assertContains(
                    $order->status,
                    ['NEW', 'UNASSIGNED'],
                    "Order {$orderId} should have NEW or UNASSIGNED status when no assignment exists"
                );
            }

            // Cleanup
            $this->pdo->exec("DELETE FROM assignment_logs WHERE order_id = {$orderId}");
            $this->pdo->exec("DELETE FROM order_assignments WHERE order_id = {$orderId}");
            $this->pdo->exec("DELETE FROM orders WHERE order_id = {$orderId}");
            foreach ($courierIds as $courierId) {
                $this->pdo->exec("DELETE FROM couriers WHERE id = {$courierId}");
            }
        });
    }

    /**
     * Property 9: Transaction atomicity
     * 
     * For any assignment operation that fails mid-transaction, no partial 
     * changes should persist in the database (no Assignment record, no status 
     * change, no courier count change).
     * 
     * This test verifies atomicity by attempting to assign multiple orders 
     * when the courier has limited capacity, ensuring that failed assignments 
     * don't leave partial changes.
     * 
     * **Validates: Requirements 5.3**
     * 
     * @test
     * @group Property 9: Transaction atomicity
     */
    public function test_property_9_transaction_atomicity(): void
    {
        $this->forAll(
            Generator\choose(2, 5) // Number of orders (more than courier capacity)
        )
        ->withMaxSize(100)
        ->then(function ($numOrders) {
            $orderIds = [];

            // Create orders
            for ($i = 0; $i < $numOrders; $i++) {
                $orderId = $this->createTestOrder([
                    'delivery_location' => 'Downtown',
                    'order_value' => 100.00 + $i,
                    'status' => 'NEW',
                    'order_date' => date('Y-m-d H:i:s', time() + $i)
                ]);
                $orderIds[] = $orderId;
            }

            // Create a courier with capacity for only 1 order
            $courierId = $this->createTestCourier([
                'name' => 'Limited Capacity Courier',
                'serviceable_locations' => 'Downtown',
                'daily_capacity' => 1, // Can only handle 1 order
                'current_assigned_count' => 0
            ]);

            // Record initial state
            $initialCourier = $this->courierRepo->findById($courierId);
            $initialAssignedCount = $initialCourier->current_assigned_count;

            // Attempt bulk assignment (only first order should succeed)
            $result = $this->engine->bulkAssign($orderIds);

            // Property: Only 1 assignment should succeed (courier capacity is 1)
            $this->assertEquals(
                1,
                $result->successfully_assigned,
                "Only 1 assignment should succeed when courier has capacity for 1"
            );

            // Property: Remaining assignments should fail
            $this->assertEquals(
                $numOrders - 1,
                $result->failed,
                "Remaining " . ($numOrders - 1) . " assignments should fail"
            );

            // Property: Exactly 1 assignment record should exist
            $assignmentCount = 0;
            foreach ($orderIds as $orderId) {
                if ($this->assignmentRepo->existsForOrder($orderId)) {
                    $assignmentCount++;
                }
            }
            $this->assertEquals(
                1,
                $assignmentCount,
                "Exactly 1 assignment record should exist (transaction atomicity)"
            );

            // Property: Exactly 1 order should have ASSIGNED status
            $assignedCount = 0;
            $unassignedCount = 0;
            foreach ($orderIds as $orderId) {
                $order = $this->orderRepo->findById($orderId);
                $this->assertNotNull($order, "Order {$orderId} should exist");
                if ($order->status === 'ASSIGNED') {
                    $assignedCount++;
                } elseif ($order->status === 'UNASSIGNED') {
                    $unassignedCount++;
                }
            }
            $this->assertEquals(
                1,
                $assignedCount,
                "Exactly 1 order should have ASSIGNED status"
            );
            $this->assertEquals(
                $numOrders - 1,
                $unassignedCount,
                "Remaining orders should have UNASSIGNED status"
            );

            // Property: Courier assigned count should increase by exactly 1
            $finalCourier = $this->courierRepo->findById($courierId);
            $this->assertEquals(
                $initialAssignedCount + 1,
                $finalCourier->current_assigned_count,
                "Courier assigned count should increase by exactly 1 " .
                "(was {$initialAssignedCount}, now {$finalCourier->current_assigned_count})"
            );

            // Cleanup
            foreach ($orderIds as $orderId) {
                $this->pdo->exec("DELETE FROM assignment_logs WHERE order_id = {$orderId}");
                $this->pdo->exec("DELETE FROM order_assignments WHERE order_id = {$orderId}");
                $this->pdo->exec("DELETE FROM orders WHERE order_id = {$orderId}");
            }
            $this->pdo->exec("DELETE FROM couriers WHERE id = {$courierId}");
        });
    }
}
