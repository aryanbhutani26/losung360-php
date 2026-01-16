<?php

namespace BulkOrderAssignment\Tests\Engine;

use BulkOrderAssignment\Database\DatabaseConnection;
use BulkOrderAssignment\Engine\AssignmentEngine;
use BulkOrderAssignment\Repositories\OrderRepository;
use BulkOrderAssignment\Repositories\CourierRepository;
use BulkOrderAssignment\Repositories\AssignmentRepository;
use BulkOrderAssignment\Logging\AssignmentLogger;
use PHPUnit\Framework\TestCase;
use PDO;

/**
 * Unit tests for AssignmentEngine edge cases
 * 
 * Tests specific edge case scenarios with predictable inputs.
 * 
 * @group Feature: bulk-order-assignment
 */
class AssignmentEngineTest extends TestCase
{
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
     * Test: No available couriers scenario
     * 
     * When no couriers are available for a location, all orders should be 
     * marked as UNASSIGNED and included in the failures list.
     * 
     * Requirements: 12.1, 4.7
     * 
     * @test
     */
    public function test_no_available_couriers_scenario(): void
    {
        // Create orders for a location with no couriers
        $orderId1 = $this->createTestOrder([
            'delivery_location' => 'RemoteIsland',
            'status' => 'NEW'
        ]);
        $orderId2 = $this->createTestOrder([
            'delivery_location' => 'RemoteIsland',
            'status' => 'NEW'
        ]);

        // Perform bulk assignment (no couriers available)
        $result = $this->engine->bulkAssign([$orderId1, $orderId2]);

        // Assert: No assignments should succeed
        $this->assertEquals(0, $result->successfully_assigned);
        $this->assertEquals(2, $result->failed);

        // Assert: Orders should be marked as UNASSIGNED
        $order1 = $this->orderRepo->findById($orderId1);
        $order2 = $this->orderRepo->findById($orderId2);
        $this->assertEquals('UNASSIGNED', $order1->status);
        $this->assertEquals('UNASSIGNED', $order2->status);

        // Assert: Failures should include reason
        $this->assertCount(2, $result->failures);
        foreach ($result->failures as $failure) {
            $this->assertArrayHasKey('order_id', $failure);
            $this->assertArrayHasKey('reason', $failure);
            $this->assertStringContainsString('No available courier', $failure['reason']);
        }

        // Cleanup
        $this->pdo->exec("DELETE FROM assignment_logs WHERE order_id IN ({$orderId1}, {$orderId2})");
        $this->pdo->exec("DELETE FROM orders WHERE order_id IN ({$orderId1}, {$orderId2})");
    }

    /**
     * Test: All couriers at capacity
     * 
     * When all couriers are at capacity, orders should be marked as UNASSIGNED.
     * 
     * Requirements: 12.1
     * 
     * @test
     */
    public function test_all_couriers_at_capacity(): void
    {
        // Create orders
        $orderId1 = $this->createTestOrder([
            'delivery_location' => 'Downtown',
            'status' => 'NEW'
        ]);
        $orderId2 = $this->createTestOrder([
            'delivery_location' => 'Downtown',
            'status' => 'NEW'
        ]);

        // Create courier at full capacity
        $courierId = $this->createTestCourier([
            'serviceable_locations' => 'Downtown',
            'daily_capacity' => 5,
            'current_assigned_count' => 5 // At capacity
        ]);

        // Perform bulk assignment
        $result = $this->engine->bulkAssign([$orderId1, $orderId2]);

        // Assert: No assignments should succeed
        $this->assertEquals(0, $result->successfully_assigned);
        $this->assertEquals(2, $result->failed);

        // Assert: Orders should be marked as UNASSIGNED
        $order1 = $this->orderRepo->findById($orderId1);
        $order2 = $this->orderRepo->findById($orderId2);
        $this->assertEquals('UNASSIGNED', $order1->status);
        $this->assertEquals('UNASSIGNED', $order2->status);

        // Cleanup
        $this->pdo->exec("DELETE FROM assignment_logs WHERE order_id IN ({$orderId1}, {$orderId2})");
        $this->pdo->exec("DELETE FROM orders WHERE order_id IN ({$orderId1}, {$orderId2})");
        $this->pdo->exec("DELETE FROM couriers WHERE id = {$courierId}");
    }

    /**
     * Test: Empty order list
     * 
     * When an empty order list is provided, the result should indicate 
     * zero orders processed.
     * 
     * Requirements: 12.1
     * 
     * @test
     */
    public function test_empty_order_list(): void
    {
        // Perform bulk assignment with empty list
        $result = $this->engine->bulkAssign([]);

        // Assert: All counts should be zero
        $this->assertEquals(0, $result->total_requested);
        $this->assertEquals(0, $result->successfully_assigned);
        $this->assertEquals(0, $result->failed);
        $this->assertEmpty($result->assignments);
        $this->assertEmpty($result->failures);
    }

    /**
     * Test: Invalid order IDs
     * 
     * When invalid (non-existent) order IDs are provided, they should be 
     * included in the failures list with appropriate reason.
     * 
     * Requirements: 12.1
     * 
     * @test
     */
    public function test_invalid_order_ids(): void
    {
        // Use non-existent order IDs
        $invalidOrderId1 = 999991;
        $invalidOrderId2 = 999992;

        // Perform bulk assignment
        $result = $this->engine->bulkAssign([$invalidOrderId1, $invalidOrderId2]);

        // Assert: No assignments should succeed
        $this->assertEquals(0, $result->successfully_assigned);
        $this->assertEquals(2, $result->failed);

        // Assert: Failures should include "Order not found" reason
        $this->assertCount(2, $result->failures);
        foreach ($result->failures as $failure) {
            $this->assertArrayHasKey('order_id', $failure);
            $this->assertArrayHasKey('reason', $failure);
            $this->assertEquals('Order not found', $failure['reason']);
        }
    }

    /**
     * Test: Mixed valid and invalid order IDs
     * 
     * When a mix of valid and invalid order IDs is provided, valid orders 
     * should be processed and invalid ones should be in failures.
     * 
     * Requirements: 12.1
     * 
     * @test
     */
    public function test_mixed_valid_and_invalid_order_ids(): void
    {
        // Create a valid order
        $validOrderId = $this->createTestOrder([
            'delivery_location' => 'Downtown',
            'status' => 'NEW'
        ]);

        // Create a courier
        $courierId = $this->createTestCourier([
            'serviceable_locations' => 'Downtown',
            'daily_capacity' => 10,
            'current_assigned_count' => 0
        ]);

        // Use one valid and one invalid order ID
        $invalidOrderId = 999993;

        // Perform bulk assignment
        $result = $this->engine->bulkAssign([$validOrderId, $invalidOrderId]);

        // Assert: One assignment should succeed, one should fail
        $this->assertEquals(1, $result->successfully_assigned);
        $this->assertEquals(1, $result->failed);

        // Assert: Valid order should be assigned
        $order = $this->orderRepo->findById($validOrderId);
        $this->assertEquals('ASSIGNED', $order->status);

        // Assert: Invalid order should be in failures
        $this->assertCount(1, $result->failures);
        $this->assertEquals($invalidOrderId, $result->failures[0]['order_id']);
        $this->assertEquals('Order not found', $result->failures[0]['reason']);

        // Cleanup
        $this->pdo->exec("DELETE FROM assignment_logs WHERE order_id = {$validOrderId}");
        $this->pdo->exec("DELETE FROM order_assignments WHERE order_id = {$validOrderId}");
        $this->pdo->exec("DELETE FROM orders WHERE order_id = {$validOrderId}");
        $this->pdo->exec("DELETE FROM couriers WHERE id = {$courierId}");
    }

    /**
     * Test: Orders with ASSIGNED status should not be reassigned
     * 
     * When an order with ASSIGNED status is included in the bulk assignment,
     * it should be skipped and included in failures.
     * 
     * Requirements: 4.7
     * 
     * @test
     */
    public function test_already_assigned_orders_not_reassigned(): void
    {
        // Create an order with ASSIGNED status
        $orderId = $this->createTestOrder([
            'delivery_location' => 'Downtown',
            'status' => 'ASSIGNED'
        ]);

        // Create a courier
        $courierId = $this->createTestCourier([
            'serviceable_locations' => 'Downtown',
            'daily_capacity' => 10,
            'current_assigned_count' => 0
        ]);

        // Perform bulk assignment
        $result = $this->engine->bulkAssign([$orderId]);

        // Assert: No assignments should succeed
        $this->assertEquals(0, $result->successfully_assigned);
        $this->assertEquals(1, $result->failed);

        // Assert: Order status should remain ASSIGNED
        $order = $this->orderRepo->findById($orderId);
        $this->assertEquals('ASSIGNED', $order->status);

        // Assert: Failure reason should indicate order is not assignable
        $this->assertCount(1, $result->failures);
        $this->assertStringContainsString('not assignable', $result->failures[0]['reason']);

        // Cleanup
        $this->pdo->exec("DELETE FROM orders WHERE order_id = {$orderId}");
        $this->pdo->exec("DELETE FROM couriers WHERE id = {$courierId}");
    }
}
