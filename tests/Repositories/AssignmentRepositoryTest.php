<?php

namespace BulkOrderAssignment\Tests\Repositories;

use BulkOrderAssignment\Database\DatabaseConnection;
use BulkOrderAssignment\Repositories\AssignmentRepository;
use BulkOrderAssignment\Models\Assignment;
use PHPUnit\Framework\TestCase;
use PDO;

/**
 * Unit tests for AssignmentRepository
 * 
 * Tests the data access methods for Assignment entities.
 */
class AssignmentRepositoryTest extends TestCase
{
    private DatabaseConnection $db;
    private AssignmentRepository $repository;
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
        $this->repository = new AssignmentRepository($this->db);
        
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
        $this->pdo->exec("DELETE FROM couriers WHERE id >= 90000");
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

    public function testCreateAssignmentSuccess(): void
    {
        $orderId = $this->createTestOrder();
        $courierId = $this->createTestCourier();

        $assignmentId = $this->repository->create($orderId, $courierId);

        $this->assertIsInt($assignmentId);
        $this->assertGreaterThan(0, $assignmentId);

        // Verify assignment was created
        $this->assertTrue($this->repository->existsForOrder($orderId));
    }

    public function testCreateAssignmentThrowsExceptionForDuplicateOrder(): void
    {
        $orderId = $this->createTestOrder();
        $courierId = $this->createTestCourier();

        // Create first assignment
        $this->repository->create($orderId, $courierId);

        // Attempt to create duplicate assignment
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage("Assignment already exists for order_id: $orderId");

        $this->repository->create($orderId, $courierId);
    }

    public function testExistsForOrderReturnsTrueWhenAssignmentExists(): void
    {
        $orderId = $this->createTestOrder();
        $courierId = $this->createTestCourier();

        $this->repository->create($orderId, $courierId);

        $this->assertTrue($this->repository->existsForOrder($orderId));
    }

    public function testExistsForOrderReturnsFalseWhenNoAssignment(): void
    {
        $orderId = $this->createTestOrder();

        $this->assertFalse($this->repository->existsForOrder($orderId));
    }

    public function testFindByFiltersReturnsAllAssignments(): void
    {
        $orderId1 = $this->createTestOrder();
        $orderId2 = $this->createTestOrder();
        $courierId = $this->createTestCourier();

        $this->repository->create($orderId1, $courierId);
        $this->repository->create($orderId2, $courierId);

        $result = $this->repository->findByFilters([], 1, 100);

        $this->assertIsArray($result);
        $this->assertArrayHasKey('data', $result);
        $this->assertArrayHasKey('total', $result);
        $this->assertGreaterThanOrEqual(2, count($result['data']));

        foreach ($result['data'] as $assignment) {
            $this->assertInstanceOf(Assignment::class, $assignment);
        }
    }

    public function testFindByFiltersWithDateFilter(): void
    {
        $orderId = $this->createTestOrder();
        $courierId = $this->createTestCourier();

        $this->repository->create($orderId, $courierId);

        $today = date('Y-m-d');
        $result = $this->repository->findByFilters(['date' => $today], 1, 100);

        $this->assertGreaterThanOrEqual(1, count($result['data']));

        foreach ($result['data'] as $assignment) {
            $assignmentDate = $assignment->assignment_date->format('Y-m-d');
            $this->assertEquals($today, $assignmentDate);
        }
    }

    public function testFindByFiltersWithOrderIdFilter(): void
    {
        $orderId1 = $this->createTestOrder();
        $orderId2 = $this->createTestOrder();
        $courierId = $this->createTestCourier();

        $this->repository->create($orderId1, $courierId);
        $this->repository->create($orderId2, $courierId);

        $result = $this->repository->findByFilters(['order_id' => $orderId1], 1, 100);

        $this->assertCount(1, $result['data']);
        $this->assertEquals($orderId1, $result['data'][0]->order_id);
    }

    public function testFindByFiltersWithCourierIdFilter(): void
    {
        $orderId1 = $this->createTestOrder();
        $orderId2 = $this->createTestOrder();
        $courierId1 = $this->createTestCourier(['name' => 'Courier 1']);
        $courierId2 = $this->createTestCourier(['name' => 'Courier 2']);

        $this->repository->create($orderId1, $courierId1);
        $this->repository->create($orderId2, $courierId2);

        $result = $this->repository->findByFilters(['courier_id' => $courierId1], 1, 100);

        $this->assertGreaterThanOrEqual(1, count($result['data']));

        foreach ($result['data'] as $assignment) {
            $this->assertEquals($courierId1, $assignment->agent_id);
        }
    }

    public function testFindByFiltersWithMultipleFilters(): void
    {
        $orderId = $this->createTestOrder();
        $courierId = $this->createTestCourier();

        $this->repository->create($orderId, $courierId);

        $today = date('Y-m-d');
        $result = $this->repository->findByFilters([
            'date' => $today,
            'order_id' => $orderId,
            'courier_id' => $courierId
        ], 1, 100);

        $this->assertCount(1, $result['data']);
        $this->assertEquals($orderId, $result['data'][0]->order_id);
        $this->assertEquals($courierId, $result['data'][0]->agent_id);
    }

    public function testFindByFiltersPagination(): void
    {
        $courierId = $this->createTestCourier();

        // Create multiple assignments
        for ($i = 0; $i < 5; $i++) {
            $orderId = $this->createTestOrder();
            $this->repository->create($orderId, $courierId);
        }

        $result = $this->repository->findByFilters([], 1, 3);

        $this->assertLessThanOrEqual(3, count($result['data']));
        $this->assertGreaterThanOrEqual(5, $result['total']);
    }

    public function testFindByFiltersIncludesJoinedData(): void
    {
        $orderId = $this->createTestOrder([
            'delivery_location' => 'TestLocation',
            'order_value' => 150.50
        ]);
        $courierId = $this->createTestCourier(['name' => 'Test Courier Name']);

        $this->repository->create($orderId, $courierId);

        $result = $this->repository->findByFilters(['order_id' => $orderId], 1, 100);

        $this->assertCount(1, $result['data']);
        
        $assignment = $result['data'][0];
        $this->assertEquals('Test Courier Name', $assignment->agent_name);
        $this->assertEquals('TestLocation', $assignment->delivery_location);
        $this->assertEquals(150.50, $assignment->order_value);
    }

    public function testFindByFiltersReturnsEmptyForNoMatches(): void
    {
        $result = $this->repository->findByFilters(['order_id' => 999999], 1, 100);

        $this->assertCount(0, $result['data']);
        $this->assertEquals(0, $result['total']);
    }

    public function testFindByFiltersOrdersByDateDescending(): void
    {
        $courierId = $this->createTestCourier();

        // Create assignments with slight delays to ensure different timestamps
        $orderId1 = $this->createTestOrder();
        $this->repository->create($orderId1, $courierId);
        
        usleep(100000); // 0.1 second delay
        
        $orderId2 = $this->createTestOrder();
        $this->repository->create($orderId2, $courierId);

        $result = $this->repository->findByFilters([], 1, 100);

        // Verify assignments are sorted by date descending (newest first)
        $this->assertGreaterThanOrEqual(2, count($result['data']));
        
        $dates = array_map(fn($a) => $a->assignment_date->getTimestamp(), $result['data']);
        $sortedDates = $dates;
        rsort($sortedDates);

        $this->assertEquals($sortedDates, $dates, 'Assignments should be sorted by assignment_date descending');
    }
}
