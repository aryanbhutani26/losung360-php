<?php

namespace BulkOrderAssignment\Tests\Repositories;

use BulkOrderAssignment\Database\DatabaseConnection;
use BulkOrderAssignment\Repositories\OrderRepository;
use BulkOrderAssignment\Models\Order;
use PHPUnit\Framework\TestCase;
use PDO;

/**
 * Unit tests for OrderRepository
 * 
 * Tests the data access methods for Order entities.
 */
class OrderRepositoryTest extends TestCase
{
    private DatabaseConnection $db;
    private OrderRepository $repository;
    private PDO $pdo;

    protected function setUp(): void
    {
        // Load database configuration
        $config = require __DIR__ . '/../../config/database.php';
        
        // Get database connection
        DatabaseConnection::resetInstance();
        $this->db = DatabaseConnection::getInstance($config);
        $this->pdo = $this->db->getConnection();
        
        // Create repository
        $this->repository = new OrderRepository($this->db);
        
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
        $this->pdo->exec("DELETE FROM order_assignments WHERE order_id >= 90000");
        $this->pdo->exec("DELETE FROM orders WHERE order_id >= 90000");
    }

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

    public function testFindUnassignedReturnsNewOrders(): void
    {
        // Create test orders
        $this->createTestOrder(['status' => 'NEW']);
        $this->createTestOrder(['status' => 'NEW']);
        $this->createTestOrder(['status' => 'ASSIGNED']); // Should not be returned

        $result = $this->repository->findUnassigned(1, 100);

        $this->assertIsArray($result);
        $this->assertArrayHasKey('data', $result);
        $this->assertArrayHasKey('total', $result);
        $this->assertGreaterThanOrEqual(2, count($result['data']));

        // Verify all returned orders have NEW or UNASSIGNED status
        foreach ($result['data'] as $order) {
            $this->assertInstanceOf(Order::class, $order);
            $this->assertContains($order->status, ['NEW', 'UNASSIGNED']);
        }
    }

    public function testFindUnassignedReturnsUnassignedOrders(): void
    {
        // Create test orders
        $this->createTestOrder(['status' => 'UNASSIGNED']);
        $this->createTestOrder(['status' => 'UNASSIGNED']);

        $result = $this->repository->findUnassigned(1, 100);

        $this->assertGreaterThanOrEqual(2, count($result['data']));

        // Verify all returned orders have NEW or UNASSIGNED status
        foreach ($result['data'] as $order) {
            $this->assertContains($order->status, ['NEW', 'UNASSIGNED']);
        }
    }

    public function testFindUnassignedExcludesAssignedOrders(): void
    {
        // Create test orders
        $newOrderId = $this->createTestOrder(['status' => 'NEW']);
        $assignedOrderId = $this->createTestOrder(['status' => 'ASSIGNED']);

        $result = $this->repository->findUnassigned(1, 100);

        // Check that NEW order is included
        $foundNew = false;
        $foundAssigned = false;

        foreach ($result['data'] as $order) {
            if ($order->order_id === $newOrderId) {
                $foundNew = true;
            }
            if ($order->order_id === $assignedOrderId) {
                $foundAssigned = true;
            }
        }

        $this->assertTrue($foundNew, 'NEW order should be included');
        $this->assertFalse($foundAssigned, 'ASSIGNED order should be excluded');
    }

    public function testFindUnassignedPaginationLimit(): void
    {
        // Create multiple test orders
        for ($i = 0; $i < 5; $i++) {
            $this->createTestOrder(['status' => 'NEW']);
        }

        $result = $this->repository->findUnassigned(1, 3);

        $this->assertLessThanOrEqual(3, count($result['data']));
        $this->assertGreaterThanOrEqual(5, $result['total']);
    }

    public function testFindUnassignedPaginationOffset(): void
    {
        // Create test orders with unique timestamps to ensure ordering
        $timestamp = time();
        $orderId1 = $this->createTestOrder([
            'status' => 'NEW',
            'order_date' => date('Y-m-d H:i:s', $timestamp)
        ]);
        $orderId2 = $this->createTestOrder([
            'status' => 'NEW',
            'order_date' => date('Y-m-d H:i:s', $timestamp + 1)
        ]);
        $orderId3 = $this->createTestOrder([
            'status' => 'NEW',
            'order_date' => date('Y-m-d H:i:s', $timestamp + 2)
        ]);

        // Get all unassigned orders to find where our test orders are
        $allOrders = $this->repository->findUnassigned(1, 1000);
        $allOrderIds = array_map(fn($o) => $o->order_id, $allOrders['data']);
        
        // Find the position of our first test order
        $position = array_search($orderId1, $allOrderIds);
        $this->assertNotFalse($position, 'Test order should be found');
        
        // Calculate which page our orders are on
        $pageSize = 2;
        $page = floor($position / $pageSize) + 1;
        
        // Get the page containing our first order
        $result = $this->repository->findUnassigned($page, $pageSize);
        $resultIds = array_map(fn($o) => $o->order_id, $result['data']);
        
        // Verify pagination is working by checking we get at most pageSize results
        $this->assertLessThanOrEqual($pageSize, count($result['data']));
        
        // Get next page
        $nextPage = $this->repository->findUnassigned($page + 1, $pageSize);
        $nextPageIds = array_map(fn($o) => $o->order_id, $nextPage['data']);
        
        // Verify no overlap between consecutive pages
        if (!empty($nextPageIds)) {
            $this->assertEmpty(
                array_intersect($resultIds, $nextPageIds),
                'Consecutive pages should not have overlapping orders'
            );
        }
    }

    public function testFindUnassignedOrdersByDateAscending(): void
    {
        // Create test orders with specific dates
        $this->createTestOrder([
            'status' => 'NEW',
            'order_date' => '2024-01-03 10:00:00'
        ]);
        $this->createTestOrder([
            'status' => 'NEW',
            'order_date' => '2024-01-01 10:00:00'
        ]);
        $this->createTestOrder([
            'status' => 'NEW',
            'order_date' => '2024-01-02 10:00:00'
        ]);

        $result = $this->repository->findUnassigned(1, 100);

        // Verify orders are sorted by date ascending
        $dates = array_map(fn($o) => $o->order_date->getTimestamp(), $result['data']);
        $sortedDates = $dates;
        sort($sortedDates);

        $this->assertEquals($sortedDates, $dates, 'Orders should be sorted by order_date ascending');
    }

    public function testFindByIdReturnsOrder(): void
    {
        $orderId = $this->createTestOrder([
            'delivery_location' => 'TestLocation',
            'order_value' => 150.50,
            'status' => 'NEW'
        ]);

        $order = $this->repository->findById($orderId);

        $this->assertInstanceOf(Order::class, $order);
        $this->assertEquals($orderId, $order->order_id);
        $this->assertEquals('TestLocation', $order->delivery_location);
        $this->assertEquals(150.50, $order->order_value);
        $this->assertEquals('NEW', $order->status);
    }

    public function testFindByIdReturnsNullForNonexistentOrder(): void
    {
        $order = $this->repository->findById(999999);

        $this->assertNull($order);
    }

    public function testFindByIdsReturnsMultipleOrders(): void
    {
        $orderId1 = $this->createTestOrder(['delivery_location' => 'Location1']);
        $orderId2 = $this->createTestOrder(['delivery_location' => 'Location2']);
        $orderId3 = $this->createTestOrder(['delivery_location' => 'Location3']);

        $orders = $this->repository->findByIds([$orderId1, $orderId2, $orderId3]);

        $this->assertCount(3, $orders);
        
        $orderIds = array_map(fn($o) => $o->order_id, $orders);
        $this->assertContains($orderId1, $orderIds);
        $this->assertContains($orderId2, $orderIds);
        $this->assertContains($orderId3, $orderIds);
    }

    public function testFindByIdsReturnsEmptyArrayForEmptyInput(): void
    {
        $orders = $this->repository->findByIds([]);

        $this->assertIsArray($orders);
        $this->assertEmpty($orders);
    }

    public function testFindByIdsIgnoresNonexistentIds(): void
    {
        $orderId1 = $this->createTestOrder(['delivery_location' => 'Location1']);

        $orders = $this->repository->findByIds([$orderId1, 999999, 999998]);

        $this->assertCount(1, $orders);
        $this->assertEquals($orderId1, $orders[0]->order_id);
    }

    public function testUpdateStatusChangesOrderStatus(): void
    {
        $orderId = $this->createTestOrder(['status' => 'NEW']);

        $result = $this->repository->updateStatus($orderId, 'ASSIGNED');

        $this->assertTrue($result);

        // Verify status was updated
        $order = $this->repository->findById($orderId);
        $this->assertEquals('ASSIGNED', $order->status);
    }

    public function testUpdateStatusUpdatesTimestamp(): void
    {
        $orderId = $this->createTestOrder(['status' => 'NEW']);

        // Get initial timestamp
        $orderBefore = $this->repository->findById($orderId);
        $timestampBefore = $orderBefore->updated_at;

        // Wait a moment to ensure timestamp difference
        sleep(1);

        // Update status
        $this->repository->updateStatus($orderId, 'ASSIGNED');

        // Get updated timestamp
        $orderAfter = $this->repository->findById($orderId);
        $timestampAfter = $orderAfter->updated_at;

        $this->assertGreaterThan(
            $timestampBefore->getTimestamp(),
            $timestampAfter->getTimestamp(),
            'updated_at timestamp should be updated'
        );
    }

    public function testUpdateStatusReturnsFalseForNonexistentOrder(): void
    {
        $result = $this->repository->updateStatus(999999, 'ASSIGNED');

        $this->assertFalse($result);
    }

    public function testUpdateStatusThrowsExceptionForInvalidStatus(): void
    {
        $orderId = $this->createTestOrder(['status' => 'NEW']);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid status');

        $this->repository->updateStatus($orderId, 'INVALID_STATUS');
    }

    public function testUpdateStatusAcceptsAllValidStatuses(): void
    {
        $orderId = $this->createTestOrder(['status' => 'NEW']);

        // Test NEW
        $result = $this->repository->updateStatus($orderId, 'NEW');
        $this->assertTrue($result);
        $this->assertEquals('NEW', $this->repository->findById($orderId)->status);

        // Test ASSIGNED
        $result = $this->repository->updateStatus($orderId, 'ASSIGNED');
        $this->assertTrue($result);
        $this->assertEquals('ASSIGNED', $this->repository->findById($orderId)->status);

        // Test UNASSIGNED
        $result = $this->repository->updateStatus($orderId, 'UNASSIGNED');
        $this->assertTrue($result);
        $this->assertEquals('UNASSIGNED', $this->repository->findById($orderId)->status);
    }
}
