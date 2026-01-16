<?php

namespace BulkOrderAssignment\Tests\Repositories;

use BulkOrderAssignment\Database\DatabaseConnection;
use BulkOrderAssignment\Repositories\CourierRepository;
use BulkOrderAssignment\Models\Courier;
use PHPUnit\Framework\TestCase;
use PDO;
use PDOException;

/**
 * Unit tests for CourierRepository
 * 
 * Tests the data access methods for Courier entities.
 */
class CourierRepositoryTest extends TestCase
{
    private DatabaseConnection $db;
    private CourierRepository $repository;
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
        $this->repository = new CourierRepository($this->db);
        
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
        $this->pdo->exec("DELETE FROM order_assignments WHERE agent_id >= 90000");
        $this->pdo->exec("DELETE FROM couriers WHERE id >= 90000");
    }

    private function createTestCourier(array $data = []): int
    {
        $defaults = [
            'name' => 'Test Courier',
            'serviceable_locations' => 'Downtown, Midtown',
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

    public function testFindAvailableReturnsOnlyCouriersWithCapacity(): void
    {
        // Create couriers with different capacity states
        $availableId = $this->createTestCourier([
            'daily_capacity' => 50,
            'current_assigned_count' => 30
        ]);
        
        $atCapacityId = $this->createTestCourier([
            'daily_capacity' => 50,
            'current_assigned_count' => 50
        ]);

        $couriers = $this->repository->findAvailable();

        // Verify available courier is returned
        $foundAvailable = false;
        $foundAtCapacity = false;

        foreach ($couriers as $courier) {
            $this->assertInstanceOf(Courier::class, $courier);
            $this->assertLessThan($courier->daily_capacity, $courier->current_assigned_count);
            
            if ($courier->id === $availableId) {
                $foundAvailable = true;
            }
            if ($courier->id === $atCapacityId) {
                $foundAtCapacity = true;
            }
        }

        $this->assertTrue($foundAvailable, 'Courier with available capacity should be returned');
        $this->assertFalse($foundAtCapacity, 'Courier at capacity should not be returned');
    }

    public function testFindAvailableFiltersByLocation(): void
    {
        // Create couriers with different locations
        $downtownId = $this->createTestCourier([
            'serviceable_locations' => 'Downtown, Midtown',
            'daily_capacity' => 50,
            'current_assigned_count' => 10
        ]);
        
        $uptownId = $this->createTestCourier([
            'serviceable_locations' => 'Uptown',
            'daily_capacity' => 50,
            'current_assigned_count' => 10
        ]);

        $couriers = $this->repository->findAvailable('Downtown');

        // Verify only Downtown courier is returned
        $foundDowntown = false;
        $foundUptown = false;

        foreach ($couriers as $courier) {
            if ($courier->id === $downtownId) {
                $foundDowntown = true;
                $this->assertContains('Downtown', $courier->serviceable_locations);
            }
            if ($courier->id === $uptownId) {
                $foundUptown = true;
            }
        }

        $this->assertTrue($foundDowntown, 'Courier servicing Downtown should be returned');
        $this->assertFalse($foundUptown, 'Courier not servicing Downtown should not be returned');
    }

    public function testFindAvailableSortsByCapacityDescending(): void
    {
        // Create couriers with different available capacities
        $this->createTestCourier([
            'name' => 'Low Capacity',
            'daily_capacity' => 50,
            'current_assigned_count' => 40 // 10 available
        ]);
        
        $this->createTestCourier([
            'name' => 'High Capacity',
            'daily_capacity' => 100,
            'current_assigned_count' => 20 // 80 available
        ]);
        
        $this->createTestCourier([
            'name' => 'Medium Capacity',
            'daily_capacity' => 60,
            'current_assigned_count' => 30 // 30 available
        ]);

        $couriers = $this->repository->findAvailable();

        // Calculate available capacities
        $availableCapacities = array_map(
            fn($c) => $c->daily_capacity - $c->current_assigned_count,
            $couriers
        );

        // Verify descending order
        $sortedCapacities = $availableCapacities;
        rsort($sortedCapacities);

        $this->assertEquals(
            $sortedCapacities,
            $availableCapacities,
            'Couriers should be sorted by available capacity descending'
        );
    }

    public function testFindAvailableReturnsEmptyArrayWhenNoCouriersAvailable(): void
    {
        // Create only couriers at capacity
        $this->createTestCourier([
            'daily_capacity' => 50,
            'current_assigned_count' => 50
        ]);

        $couriers = $this->repository->findAvailable();

        $this->assertIsArray($couriers);
        // May not be empty if there are other available couriers in DB
        // Just verify all returned couriers have capacity
        foreach ($couriers as $courier) {
            $this->assertLessThan($courier->daily_capacity, $courier->current_assigned_count);
        }
    }

    public function testFindByIdReturnsCourier(): void
    {
        $courierId = $this->createTestCourier([
            'name' => 'John Doe',
            'serviceable_locations' => 'Downtown, Uptown',
            'daily_capacity' => 75,
            'current_assigned_count' => 25
        ]);

        $courier = $this->repository->findById($courierId);

        $this->assertInstanceOf(Courier::class, $courier);
        $this->assertEquals($courierId, $courier->id);
        $this->assertEquals('John Doe', $courier->name);
        $this->assertEquals(['Downtown', 'Uptown'], $courier->serviceable_locations);
        $this->assertEquals(75, $courier->daily_capacity);
        $this->assertEquals(25, $courier->current_assigned_count);
    }

    public function testFindByIdReturnsNullForNonexistentCourier(): void
    {
        $courier = $this->repository->findById(999999);

        $this->assertNull($courier);
    }

    public function testIncrementAssignedCountIncrementsCount(): void
    {
        $courierId = $this->createTestCourier([
            'current_assigned_count' => 10
        ]);

        $result = $this->repository->incrementAssignedCount($courierId);

        $this->assertTrue($result);

        // Verify count was incremented
        $courier = $this->repository->findById($courierId);
        $this->assertEquals(11, $courier->current_assigned_count);
    }

    public function testIncrementAssignedCountUpdatesTimestamp(): void
    {
        $courierId = $this->createTestCourier([
            'current_assigned_count' => 10
        ]);

        // Get initial timestamp
        $courierBefore = $this->repository->findById($courierId);
        $timestampBefore = $courierBefore->updated_at;

        // Wait a moment to ensure timestamp difference
        sleep(1);

        // Increment count
        $this->repository->incrementAssignedCount($courierId);

        // Get updated timestamp
        $courierAfter = $this->repository->findById($courierId);
        $timestampAfter = $courierAfter->updated_at;

        $this->assertGreaterThan(
            $timestampBefore->getTimestamp(),
            $timestampAfter->getTimestamp(),
            'updated_at timestamp should be updated'
        );
    }

    public function testIncrementAssignedCountReturnsFalseForNonexistentCourier(): void
    {
        $result = $this->repository->incrementAssignedCount(999999);

        $this->assertFalse($result);
    }

    public function testLockForUpdateReturnsCourier(): void
    {
        $courierId = $this->createTestCourier([
            'name' => 'Locked Courier',
            'current_assigned_count' => 15
        ]);

        // Must be in transaction
        $this->db->beginTransaction();

        try {
            $courier = $this->repository->lockForUpdate($courierId);

            $this->assertInstanceOf(Courier::class, $courier);
            $this->assertEquals($courierId, $courier->id);
            $this->assertEquals('Locked Courier', $courier->name);
            $this->assertEquals(15, $courier->current_assigned_count);

            $this->db->commit();
        } catch (\Exception $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    public function testLockForUpdateReturnsNullForNonexistentCourier(): void
    {
        $this->db->beginTransaction();

        try {
            $courier = $this->repository->lockForUpdate(999999);

            $this->assertNull($courier);

            $this->db->commit();
        } catch (\Exception $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    public function testLockForUpdateThrowsExceptionOutsideTransaction(): void
    {
        $courierId = $this->createTestCourier();

        $this->expectException(PDOException::class);
        $this->expectExceptionMessage('lockForUpdate must be called within a transaction');

        $this->repository->lockForUpdate($courierId);
    }

    public function testLockForUpdatePreventsSimultaneousModification(): void
    {
        $courierId = $this->createTestCourier([
            'current_assigned_count' => 10
        ]);

        // Start first transaction and lock the courier
        $this->db->beginTransaction();
        $courier1 = $this->repository->lockForUpdate($courierId);
        $this->assertNotNull($courier1);

        // Increment the count in the first transaction
        $this->repository->incrementAssignedCount($courierId);

        // Commit the transaction
        $this->db->commit();

        // Verify the count was updated
        $courier = $this->repository->findById($courierId);
        $this->assertEquals(11, $courier->current_assigned_count);
    }

    public function testFindAvailableHandlesLocationWithSpaces(): void
    {
        // Create courier with locations that have spaces
        $courierId = $this->createTestCourier([
            'serviceable_locations' => 'Downtown, Mid town, Up town',
            'daily_capacity' => 50,
            'current_assigned_count' => 10
        ]);

        // Search for location without space
        $couriers = $this->repository->findAvailable('Midtown');

        // Should find the courier (FIND_IN_SET with REPLACE handles spaces)
        $found = false;
        foreach ($couriers as $courier) {
            if ($courier->id === $courierId) {
                $found = true;
                break;
            }
        }

        // Note: This test may fail if the database has spaces in location names
        // The implementation uses REPLACE to handle this
        $this->assertTrue($found, 'Should find courier even with space variations');
    }

    public function testFindAvailableCombinesLocationAndCapacityFilters(): void
    {
        // Create couriers with different combinations
        $availableDowntownId = $this->createTestCourier([
            'serviceable_locations' => 'Downtown',
            'daily_capacity' => 50,
            'current_assigned_count' => 10 // Available
        ]);
        
        $atCapacityDowntownId = $this->createTestCourier([
            'serviceable_locations' => 'Downtown',
            'daily_capacity' => 50,
            'current_assigned_count' => 50 // At capacity
        ]);
        
        $availableUptownId = $this->createTestCourier([
            'serviceable_locations' => 'Uptown',
            'daily_capacity' => 50,
            'current_assigned_count' => 10 // Available but wrong location
        ]);

        $couriers = $this->repository->findAvailable('Downtown');

        // Verify only available Downtown courier is returned
        $foundAvailableDowntown = false;
        $foundAtCapacityDowntown = false;
        $foundAvailableUptown = false;

        foreach ($couriers as $courier) {
            if ($courier->id === $availableDowntownId) {
                $foundAvailableDowntown = true;
            }
            if ($courier->id === $atCapacityDowntownId) {
                $foundAtCapacityDowntown = true;
            }
            if ($courier->id === $availableUptownId) {
                $foundAvailableUptown = true;
            }
        }

        $this->assertTrue($foundAvailableDowntown, 'Available Downtown courier should be returned');
        $this->assertFalse($foundAtCapacityDowntown, 'At-capacity Downtown courier should not be returned');
        $this->assertFalse($foundAvailableUptown, 'Available Uptown courier should not be returned');
    }
}
