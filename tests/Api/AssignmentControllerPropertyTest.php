<?php

namespace BulkOrderAssignment\Tests\Api;

use BulkOrderAssignment\Database\DatabaseConnection;
use BulkOrderAssignment\Engine\AssignmentEngine;
use BulkOrderAssignment\Repositories\OrderRepository;
use BulkOrderAssignment\Repositories\CourierRepository;
use BulkOrderAssignment\Repositories\AssignmentRepository;
use BulkOrderAssignment\Logging\AssignmentLogger;
use Eris\Generator;
use Eris\TestTrait;
use PHPUnit\Framework\TestCase;
use PDO;

/**
 * Property-based tests for Assignment API Response Format
 * 
 * Uses Eris library for property-based testing with minimum 100 iterations.
 * Tests property 12 related to partial success reporting in bulk assignment response.
 * 
 * @group Feature: bulk-order-assignment
 */
class AssignmentControllerPropertyTest extends TestCase
{
    use TestTrait;

    private DatabaseConnection $db;
    private AssignmentEngine $engine;
    private OrderRepository $orderRepo;
    private CourierRepository $courierRepo;
    private AssignmentRepository $assignmentRepo;
    private AssignmentLogger $logger;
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
        
        // Create logger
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
        $this->pdo->exec("DELETE FROM assignment_logs WHERE order_id >= 90000 OR courier_id >= 90000");
        $this->pdo->exec("DELETE FROM order_assignments WHERE order_id >= 90000 OR agent_id >= 90000");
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
            'serviceable_locations' => 'Downtown,Midtown',
            'daily_capacity' => 50,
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
     * Property 12: Partial success reporting
     * 
     * For any bulk assignment with partial success, the response should contain
     * both successful assignment details and failure details with reasons.
     * 
     * **Validates: Requirements 11.2, 11.3, 8.6**
     * 
     * @test
     * @group Property 12: Partial success reporting
     */
    public function test_property_12_partial_success_reporting(): void
    {
        $this->forAll(
            Generator\choose(2, 5), // Number of orders that can be assigned
            Generator\choose(2, 5)  // Number of orders that will fail
        )
        ->withMaxSize(100)
        ->then(function ($numSuccess, $numFail) {
            // Create courier for Downtown location with limited capacity
            $courierId = $this->createTestCourier([
                'name' => 'Downtown Courier',
                'serviceable_locations' => 'Downtown',
                'daily_capacity' => $numSuccess,
                'current_assigned_count' => 0
            ]);

            // Create orders that will succeed (Downtown location)
            $successOrderIds = [];
            for ($i = 0; $i < $numSuccess; $i++) {
                $orderId = $this->createTestOrder([
                    'status' => 'NEW',
                    'delivery_location' => 'Downtown',
                    'order_value' => 100.00 + $i
                ]);
                $successOrderIds[] = $orderId;
            }

            // Create orders that will fail (UnservicedLocation - no courier)
            $failOrderIds = [];
            for ($i = 0; $i < $numFail; $i++) {
                $orderId = $this->createTestOrder([
                    'status' => 'NEW',
                    'delivery_location' => 'UnservicedLocation' . $i, // Unique location with no courier
                    'order_value' => 200.00 + $i
                ]);
                $failOrderIds[] = $orderId;
            }

            // Combine all order IDs
            $allOrderIds = array_merge($successOrderIds, $failOrderIds);

            // Call bulk assign
            $result = $this->engine->bulkAssign($allOrderIds);

            // Convert to array format (simulates what API controller does)
            $responseData = $result->toArray();

            // Property: Response should have 'summary' object with required fields
            $this->assertArrayHasKey('summary', $responseData);
            $this->assertArrayHasKey('total_requested', $responseData['summary']);
            $this->assertArrayHasKey('successfully_assigned', $responseData['summary']);
            $this->assertArrayHasKey('failed', $responseData['summary']);

            // Property: Total requested should equal number of order IDs
            $this->assertEquals(
                count($allOrderIds),
                $responseData['summary']['total_requested']
            );

            // Property: Successfully assigned + failed should equal total requested
            $this->assertEquals(
                $responseData['summary']['total_requested'],
                $responseData['summary']['successfully_assigned'] + $responseData['summary']['failed']
            );

            // Property: Response should have 'assignments' and 'failures' arrays
            $this->assertArrayHasKey('assignments', $responseData);
            $this->assertArrayHasKey('failures', $responseData);
            $this->assertIsArray($responseData['assignments']);
            $this->assertIsArray($responseData['failures']);

            // Property: Array counts should match summary counts
            $this->assertCount(
                $responseData['summary']['successfully_assigned'],
                $responseData['assignments']
            );
            $this->assertCount(
                $responseData['summary']['failed'],
                $responseData['failures']
            );

            // Property: Each successful assignment should have required fields
            foreach ($responseData['assignments'] as $assignment) {
                $this->assertArrayHasKey('order_id', $assignment);
                $this->assertArrayHasKey('courier_id', $assignment);
                $this->assertArrayHasKey('courier_name', $assignment);
                $this->assertArrayHasKey('status', $assignment);
                $this->assertEquals('assigned', $assignment['status']);
            }

            // Property: Each failure should have order_id and reason
            foreach ($responseData['failures'] as $failure) {
                $this->assertArrayHasKey('order_id', $failure);
                $this->assertArrayHasKey('reason', $failure);
                $this->assertIsString($failure['reason']);
                $this->assertNotEmpty($failure['reason']);
            }

            // Property: No order should appear in both assignments and failures
            $assignedOrderIds = array_map(fn($a) => $a['order_id'], $responseData['assignments']);
            $failedOrderIds = array_map(fn($f) => $f['order_id'], $responseData['failures']);
            $overlap = array_intersect($assignedOrderIds, $failedOrderIds);
            $this->assertEmpty($overlap);

            // Cleanup
            foreach ($allOrderIds as $orderId) {
                $this->pdo->exec("DELETE FROM order_assignments WHERE order_id = {$orderId}");
                $this->pdo->exec("DELETE FROM orders WHERE order_id = {$orderId}");
            }
            $this->pdo->exec("DELETE FROM couriers WHERE id = {$courierId}");
        });
    }

    /**
     * Property 12 (Extended): All success scenario
     * 
     * When all orders are successfully assigned, failures array should be empty
     * and all orders should be in assignments array.
     * 
     * **Validates: Requirements 11.2, 11.3, 8.6**
     * 
     * @test
     * @group Property 12: Partial success reporting
     */
    public function test_property_12_all_success_scenario(): void
    {
        $this->forAll(
            Generator\choose(2, 8) // Number of orders to assign
        )
        ->withMaxSize(100)
        ->then(function ($numOrders) {
            // Create courier with enough capacity
            $courierId = $this->createTestCourier([
                'name' => 'Large Capacity Courier',
                'serviceable_locations' => 'Downtown',
                'daily_capacity' => $numOrders + 10,
                'current_assigned_count' => 0
            ]);

            // Create orders that will all succeed
            $orderIds = [];
            for ($i = 0; $i < $numOrders; $i++) {
                $orderId = $this->createTestOrder([
                    'status' => 'NEW',
                    'delivery_location' => 'Downtown',
                    'order_value' => 100.00 + $i
                ]);
                $orderIds[] = $orderId;
            }

            // Call bulk assign
            $result = $this->engine->bulkAssign($orderIds);
            $responseData = $result->toArray();

            // Property: All orders should be successfully assigned
            $this->assertEquals(
                $numOrders,
                $responseData['summary']['successfully_assigned'],
                "All orders should be successfully assigned"
            );

            // Property: Failed count should be 0
            $this->assertEquals(
                0,
                $responseData['summary']['failed'],
                "Failed count should be 0 when all orders succeed"
            );

            // Property: Failures array should be empty
            $this->assertEmpty(
                $responseData['failures'],
                "Failures array should be empty when all orders succeed"
            );

            // Property: Assignments array should contain all orders
            $this->assertCount(
                $numOrders,
                $responseData['assignments'],
                "Assignments array should contain all orders"
            );

            // Cleanup
            foreach ($orderIds as $orderId) {
                $this->pdo->exec("DELETE FROM order_assignments WHERE order_id = {$orderId}");
                $this->pdo->exec("DELETE FROM orders WHERE order_id = {$orderId}");
            }
            $this->pdo->exec("DELETE FROM couriers WHERE id = {$courierId}");
        });
    }

    /**
     * Property 12 (Extended): All failure scenario
     * 
     * When all orders fail to assign, assignments array should be empty
     * and all orders should be in failures array.
     * 
     * **Validates: Requirements 11.2, 11.3, 8.6**
     * 
     * @test
     * @group Property 12: Partial success reporting
     */
    public function test_property_12_all_failure_scenario(): void
    {
        $this->forAll(
            Generator\choose(2, 8) // Number of orders that will fail
        )
        ->withMaxSize(100)
        ->then(function ($numOrders) {
            // Don't create any couriers - all orders will fail

            // Create orders that will all fail (no courier available)
            $orderIds = [];
            for ($i = 0; $i < $numOrders; $i++) {
                $orderId = $this->createTestOrder([
                    'status' => 'NEW',
                    'delivery_location' => 'RemoteLocation',
                    'order_value' => 100.00 + $i
                ]);
                $orderIds[] = $orderId;
            }

            // Call bulk assign
            $result = $this->engine->bulkAssign($orderIds);
            $responseData = $result->toArray();

            // Property: Successfully assigned count should be 0
            $this->assertEquals(
                0,
                $responseData['summary']['successfully_assigned'],
                "Successfully assigned count should be 0 when all orders fail"
            );

            // Property: All orders should have failed
            $this->assertEquals(
                $numOrders,
                $responseData['summary']['failed'],
                "All orders should have failed"
            );

            // Property: Assignments array should be empty
            $this->assertEmpty(
                $responseData['assignments'],
                "Assignments array should be empty when all orders fail"
            );

            // Property: Failures array should contain all orders
            $this->assertCount(
                $numOrders,
                $responseData['failures'],
                "Failures array should contain all orders"
            );

            // Property: Each failure should have a reason
            foreach ($responseData['failures'] as $failure) {
                $this->assertNotEmpty(
                    $failure['reason'],
                    "Each failure should have a non-empty reason"
                );
            }

            // Cleanup
            foreach ($orderIds as $orderId) {
                $this->pdo->exec("DELETE FROM orders WHERE order_id = {$orderId}");
            }
        });
    }
}

