<?php

namespace BulkOrderAssignment\Tests\Repositories;

use BulkOrderAssignment\Database\DatabaseConnection;
use BulkOrderAssignment\Repositories\CourierRepository;
use BulkOrderAssignment\Models\Courier;
use Eris\Generator;
use Eris\TestTrait;
use PHPUnit\Framework\TestCase;
use PDO;

/**
 * Property-based tests for CourierRepository
 * 
 * Uses Eris library for property-based testing with minimum 100 iterations.
 * Tests properties 18, 20, and 21 related to available couriers retrieval.
 * 
 * @group Feature: bulk-order-assignment
 */
class CourierRepositoryPropertyTest extends TestCase
{
    use TestTrait;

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
     * Property 18: Available couriers capacity filter
     * 
     * For any Courier returned by findAvailable(), current_assigned_count 
     * should be less than daily_capacity.
     * 
     * **Validates: Requirements 7.2**
     * 
     * @test
     * @group Property 18: Available couriers capacity filter
     */
    public function test_property_18_available_couriers_capacity_filter(): void
    {
        $this->forAll(
            Generator\choose(1, 5), // Number of available couriers
            Generator\choose(1, 5)  // Number of at-capacity couriers
        )
        ->withMaxSize(100)
        ->then(function ($numAvailable, $numAtCapacity) {
            // Create couriers with available capacity
            $availableCourierIds = [];
            for ($i = 0; $i < $numAvailable; $i++) {
                $dailyCapacity = rand(20, 100);
                $assignedCount = rand(0, $dailyCapacity - 1); // Ensure available capacity
                
                $courierId = $this->createTestCourier([
                    'name' => "Available Courier {$i}",
                    'serviceable_locations' => 'Downtown, Midtown',
                    'daily_capacity' => $dailyCapacity,
                    'current_assigned_count' => $assignedCount
                ]);
                $availableCourierIds[] = $courierId;
            }

            // Create couriers at capacity
            $atCapacityCourierIds = [];
            for ($i = 0; $i < $numAtCapacity; $i++) {
                $dailyCapacity = rand(20, 100);
                
                $courierId = $this->createTestCourier([
                    'name' => "At Capacity Courier {$i}",
                    'serviceable_locations' => 'Downtown, Midtown',
                    'daily_capacity' => $dailyCapacity,
                    'current_assigned_count' => $dailyCapacity // At capacity
                ]);
                $atCapacityCourierIds[] = $courierId;
            }

            // Fetch available couriers
            $couriers = $this->repository->findAvailable();

            // Property: All returned couriers must have current_assigned_count < daily_capacity
            foreach ($couriers as $courier) {
                $this->assertInstanceOf(
                    Courier::class,
                    $courier,
                    "Result should contain Courier objects"
                );
                
                $this->assertLessThan(
                    $courier->daily_capacity,
                    $courier->current_assigned_count,
                    "Courier {$courier->id} has current_assigned_count ({$courier->current_assigned_count}) " .
                    "not less than daily_capacity ({$courier->daily_capacity}). " .
                    "All returned couriers must have available capacity."
                );
            }

            // Property: Available couriers should be in the result
            $returnedCourierIds = array_map(fn($c) => $c->id, $couriers);
            foreach ($availableCourierIds as $availableId) {
                $this->assertContains(
                    $availableId,
                    $returnedCourierIds,
                    "Available courier {$availableId} should be returned by findAvailable()"
                );
            }

            // Property: At-capacity couriers should NOT be in the result
            foreach ($atCapacityCourierIds as $atCapacityId) {
                $this->assertNotContains(
                    $atCapacityId,
                    $returnedCourierIds,
                    "At-capacity courier {$atCapacityId} should not be returned by findAvailable()"
                );
            }

            // Cleanup
            foreach (array_merge($availableCourierIds, $atCapacityCourierIds) as $courierId) {
                $this->pdo->exec("DELETE FROM couriers WHERE id = {$courierId}");
            }
        });
    }

    /**
     * Property 18 (Extended): Capacity filter with edge cases
     * 
     * For any Courier with current_assigned_count = 0 or current_assigned_count = daily_capacity - 1,
     * the capacity filter should work correctly.
     * 
     * **Validates: Requirements 7.2**
     * 
     * @test
     * @group Property 18: Available couriers capacity filter
     */
    public function test_property_18_capacity_filter_edge_cases(): void
    {
        $this->forAll(
            Generator\choose(10, 100) // Daily capacity
        )
        ->withMaxSize(100)
        ->then(function ($dailyCapacity) {
            // Create courier with zero assignments (maximum availability)
            $zeroAssignedId = $this->createTestCourier([
                'name' => 'Zero Assigned',
                'daily_capacity' => $dailyCapacity,
                'current_assigned_count' => 0
            ]);

            // Create courier with one slot remaining
            $oneSlotId = $this->createTestCourier([
                'name' => 'One Slot Remaining',
                'daily_capacity' => $dailyCapacity,
                'current_assigned_count' => $dailyCapacity - 1
            ]);

            // Create courier at capacity
            $atCapacityId = $this->createTestCourier([
                'name' => 'At Capacity',
                'daily_capacity' => $dailyCapacity,
                'current_assigned_count' => $dailyCapacity
            ]);

            // Fetch available couriers
            $couriers = $this->repository->findAvailable();
            $returnedCourierIds = array_map(fn($c) => $c->id, $couriers);

            // Property: Courier with 0 assignments should be available
            $this->assertContains(
                $zeroAssignedId,
                $returnedCourierIds,
                "Courier with 0 assignments should be available"
            );

            // Property: Courier with 1 slot remaining should be available
            $this->assertContains(
                $oneSlotId,
                $returnedCourierIds,
                "Courier with 1 slot remaining should be available"
            );

            // Property: Courier at capacity should NOT be available
            $this->assertNotContains(
                $atCapacityId,
                $returnedCourierIds,
                "Courier at capacity should not be available"
            );

            // Cleanup
            $this->pdo->exec("DELETE FROM couriers WHERE id IN ({$zeroAssignedId}, {$oneSlotId}, {$atCapacityId})");
        });
    }

    /**
     * Property 20: Available couriers location filter
     * 
     * For any call to findAvailable() with location parameter L,
     * all returned Couriers should have L in their serviceable_locations array.
     * 
     * **Validates: Requirements 7.4**
     * 
     * @test
     * @group Property 20: Available couriers location filter
     */
    public function test_property_20_available_couriers_location_filter(): void
    {
        $locations = ['Downtown', 'Midtown', 'Uptown', 'Suburbs'];
        
        $this->forAll(
            Generator\elements($locations), // Target location to filter by
            Generator\choose(1, 4)          // Number of couriers servicing target location
        )
        ->withMaxSize(100)
        ->then(function ($targetLocation, $numServicingTarget) use ($locations) {
            // Create couriers servicing the target location
            $servicingTargetIds = [];
            for ($i = 0; $i < $numServicingTarget; $i++) {
                // Include target location plus some random other locations
                $numLocations = rand(1, 3);
                $courierLocations = [$targetLocation];
                
                // Add random additional locations
                $otherLocations = array_diff($locations, [$targetLocation]);
                $additionalLocations = array_rand(array_flip($otherLocations), min($numLocations, count($otherLocations)));
                if (!is_array($additionalLocations)) {
                    $additionalLocations = [$additionalLocations];
                }
                $courierLocations = array_merge($courierLocations, $additionalLocations);
                
                $courierId = $this->createTestCourier([
                    'name' => "Servicing {$targetLocation} {$i}",
                    'serviceable_locations' => implode(', ', $courierLocations),
                    'daily_capacity' => 50,
                    'current_assigned_count' => rand(0, 40) // Ensure available
                ]);
                $servicingTargetIds[] = $courierId;
            }

            // Create couriers NOT servicing the target location
            $notServicingTargetIds = [];
            $otherLocations = array_diff($locations, [$targetLocation]);
            if (!empty($otherLocations)) {
                for ($i = 0; $i < 2; $i++) {
                    $numLocations = rand(1, count($otherLocations));
                    $courierLocations = (array) array_rand(array_flip($otherLocations), $numLocations);
                    
                    $courierId = $this->createTestCourier([
                        'name' => "Not Servicing {$targetLocation} {$i}",
                        'serviceable_locations' => implode(', ', $courierLocations),
                        'daily_capacity' => 50,
                        'current_assigned_count' => rand(0, 40) // Ensure available
                    ]);
                    $notServicingTargetIds[] = $courierId;
                }
            }

            // Fetch available couriers for target location
            $couriers = $this->repository->findAvailable($targetLocation);

            // Property: All returned couriers must service the target location
            foreach ($couriers as $courier) {
                $this->assertContains(
                    $targetLocation,
                    $courier->serviceable_locations,
                    "Courier {$courier->id} does not service location '{$targetLocation}'. " .
                    "Serviceable locations: " . implode(', ', $courier->serviceable_locations) . ". " .
                    "All returned couriers must service the requested location."
                );
            }

            // Property: Couriers servicing target location should be in the result
            $returnedCourierIds = array_map(fn($c) => $c->id, $couriers);
            foreach ($servicingTargetIds as $servicingId) {
                $this->assertContains(
                    $servicingId,
                    $returnedCourierIds,
                    "Courier {$servicingId} services '{$targetLocation}' and should be returned"
                );
            }

            // Property: Couriers NOT servicing target location should NOT be in the result
            foreach ($notServicingTargetIds as $notServicingId) {
                $this->assertNotContains(
                    $notServicingId,
                    $returnedCourierIds,
                    "Courier {$notServicingId} does not service '{$targetLocation}' and should not be returned"
                );
            }

            // Cleanup
            foreach (array_merge($servicingTargetIds, $notServicingTargetIds) as $courierId) {
                $this->pdo->exec("DELETE FROM couriers WHERE id = {$courierId}");
            }
        });
    }

    /**
     * Property 20 (Extended): Location filter with no location parameter
     * 
     * For any call to findAvailable() without location parameter,
     * all available couriers should be returned regardless of location.
     * 
     * **Validates: Requirements 7.4**
     * 
     * @test
     * @group Property 20: Available couriers location filter
     */
    public function test_property_20_no_location_filter_returns_all_available(): void
    {
        $locations = ['Downtown', 'Midtown', 'Uptown'];
        
        $this->forAll(
            Generator\choose(3, 8) // Number of couriers to create
        )
        ->withMaxSize(100)
        ->then(function ($numCouriers) use ($locations) {
            // Create couriers with various locations
            $createdCourierIds = [];
            for ($i = 0; $i < $numCouriers; $i++) {
                $location = $locations[$i % count($locations)];
                
                $courierId = $this->createTestCourier([
                    'name' => "Courier {$i}",
                    'serviceable_locations' => $location,
                    'daily_capacity' => 50,
                    'current_assigned_count' => rand(0, 40) // Ensure available
                ]);
                $createdCourierIds[] = $courierId;
            }

            // Fetch available couriers without location filter
            $couriers = $this->repository->findAvailable(null);

            // Property: All created available couriers should be in the result
            $returnedCourierIds = array_map(fn($c) => $c->id, $couriers);
            foreach ($createdCourierIds as $courierId) {
                $this->assertContains(
                    $courierId,
                    $returnedCourierIds,
                    "Courier {$courierId} should be returned when no location filter is applied"
                );
            }

            // Cleanup
            foreach ($createdCourierIds as $courierId) {
                $this->pdo->exec("DELETE FROM couriers WHERE id = {$courierId}");
            }
        });
    }

    /**
     * Property 21: Available couriers capacity ordering
     * 
     * For any result set from findAvailable(), the couriers should be 
     * sorted by available capacity (daily_capacity - current_assigned_count) 
     * in descending order.
     * 
     * **Validates: Requirements 7.5**
     * 
     * @test
     * @group Property 21: Available couriers capacity ordering
     */
    public function test_property_21_available_couriers_capacity_ordering(): void
    {
        $this->forAll(
            Generator\choose(5, 10) // Number of couriers to create
        )
        ->withMaxSize(100)
        ->then(function ($numCouriers) {
            // Create couriers with various available capacities
            $createdCourierIds = [];
            $expectedCapacities = [];
            
            for ($i = 0; $i < $numCouriers; $i++) {
                $dailyCapacity = rand(30, 100);
                $assignedCount = rand(0, $dailyCapacity - 1); // Ensure available
                $availableCapacity = $dailyCapacity - $assignedCount;
                
                $courierId = $this->createTestCourier([
                    'name' => "Courier {$i}",
                    'serviceable_locations' => 'Downtown',
                    'daily_capacity' => $dailyCapacity,
                    'current_assigned_count' => $assignedCount
                ]);
                
                $createdCourierIds[] = $courierId;
                $expectedCapacities[$courierId] = $availableCapacity;
            }

            // Fetch available couriers
            $couriers = $this->repository->findAvailable();

            // Filter to only our created couriers
            $ourCouriers = array_filter(
                $couriers,
                fn($c) => in_array($c->id, $createdCourierIds)
            );

            // Property: Couriers should be sorted by available capacity descending
            $previousAvailableCapacity = null;
            foreach ($ourCouriers as $courier) {
                $availableCapacity = $courier->daily_capacity - $courier->current_assigned_count;
                
                if ($previousAvailableCapacity !== null) {
                    $this->assertLessThanOrEqual(
                        $previousAvailableCapacity,
                        $availableCapacity,
                        "Couriers should be sorted by available capacity descending. " .
                        "Courier {$courier->id} (available: {$availableCapacity}) " .
                        "appears after a courier with lower available capacity ({$previousAvailableCapacity})."
                    );
                }
                
                $previousAvailableCapacity = $availableCapacity;
            }

            // Alternative verification: Extract capacities and compare with sorted version
            $actualCapacities = array_values(array_map(
                fn($c) => $c->daily_capacity - $c->current_assigned_count,
                $ourCouriers
            ));
            
            $sortedCapacities = $actualCapacities;
            rsort($sortedCapacities); // Descending order
            
            $this->assertEquals(
                $sortedCapacities,
                $actualCapacities,
                "Couriers should be sorted by available capacity in descending order"
            );

            // Cleanup
            foreach ($createdCourierIds as $courierId) {
                $this->pdo->exec("DELETE FROM couriers WHERE id = {$courierId}");
            }
        });
    }

    /**
     * Property 21 (Extended): Capacity ordering with location filter
     * 
     * For any result set from findAvailable(location), the couriers should be 
     * sorted by available capacity descending, even when location filter is applied.
     * 
     * **Validates: Requirements 7.5**
     * 
     * @test
     * @group Property 21: Available couriers capacity ordering
     */
    public function test_property_21_capacity_ordering_with_location_filter(): void
    {
        $this->forAll(
            Generator\choose(5, 10) // Number of couriers to create
        )
        ->withMaxSize(100)
        ->then(function ($numCouriers) {
            // Create couriers with various available capacities, all servicing Downtown
            $createdCourierIds = [];
            
            for ($i = 0; $i < $numCouriers; $i++) {
                $dailyCapacity = rand(30, 100);
                $assignedCount = rand(0, $dailyCapacity - 1); // Ensure available
                
                $courierId = $this->createTestCourier([
                    'name' => "Downtown Courier {$i}",
                    'serviceable_locations' => 'Downtown, Midtown',
                    'daily_capacity' => $dailyCapacity,
                    'current_assigned_count' => $assignedCount
                ]);
                
                $createdCourierIds[] = $courierId;
            }

            // Fetch available couriers for Downtown
            $couriers = $this->repository->findAvailable('Downtown');

            // Filter to only our created couriers
            $ourCouriers = array_filter(
                $couriers,
                fn($c) => in_array($c->id, $createdCourierIds)
            );

            // Property: Couriers should be sorted by available capacity descending
            $actualCapacities = array_values(array_map(
                fn($c) => $c->daily_capacity - $c->current_assigned_count,
                $ourCouriers
            ));
            
            $sortedCapacities = $actualCapacities;
            rsort($sortedCapacities); // Descending order
            
            $this->assertEquals(
                $sortedCapacities,
                $actualCapacities,
                "Couriers should be sorted by available capacity descending even with location filter"
            );

            // Cleanup
            foreach ($createdCourierIds as $courierId) {
                $this->pdo->exec("DELETE FROM couriers WHERE id = {$courierId}");
            }
        });
    }

    /**
     * Property 4: Courier capacity invariant
     * 
     * For any Courier at any point in time, current_assigned_count should be 
     * less than or equal to daily_capacity and greater than or equal to 0.
     * 
     * This test verifies that:
     * 1. Incrementing assigned count never exceeds daily_capacity
     * 2. Decrementing assigned count never goes below 0
     * 3. The invariant holds after any sequence of operations
     * 
     * **Validates: Requirements 2.5, 12.4**
     * 
     * @test
     * @group Property 4: Courier capacity invariant
     */
    public function test_property_4_courier_capacity_invariant(): void
    {
        $this->forAll(
            Generator\choose(10, 50), // Daily capacity
            Generator\choose(0, 10)   // Number of increment operations
        )
        ->withMaxSize(100)
        ->then(function ($dailyCapacity, $numIncrements) {
            // Create a courier with zero assignments
            $courierId = $this->createTestCourier([
                'name' => 'Capacity Test Courier',
                'serviceable_locations' => 'Downtown',
                'daily_capacity' => $dailyCapacity,
                'current_assigned_count' => 0
            ]);

            // Property 1: Initial state should satisfy invariant
            $courier = $this->repository->findById($courierId);
            $this->assertNotNull($courier, "Courier {$courierId} should exist");
            $this->assertGreaterThanOrEqual(
                0,
                $courier->current_assigned_count,
                "Initial assigned count should be >= 0"
            );
            $this->assertLessThanOrEqual(
                $courier->daily_capacity,
                $courier->current_assigned_count,
                "Initial assigned count should be <= daily_capacity"
            );

            // Perform increment operations up to capacity
            $successfulIncrements = 0;
            for ($i = 0; $i < $numIncrements && $i < $dailyCapacity; $i++) {
                try {
                    $result = $this->repository->incrementAssignedCount($courierId);
                    if ($result) {
                        $successfulIncrements++;
                    }
                } catch (\RuntimeException $e) {
                    // Capacity invariant violation - should not happen before reaching capacity
                    if ($successfulIncrements < $dailyCapacity) {
                        $this->fail(
                            "Increment failed before reaching capacity: " .
                            "successful={$successfulIncrements}, capacity={$dailyCapacity}, error={$e->getMessage()}"
                        );
                    }
                    break;
                }

                // Property 2: After each increment, invariant should hold
                $courier = $this->repository->findById($courierId);
                $this->assertNotNull($courier, "Courier {$courierId} should exist after increment");
                $this->assertGreaterThanOrEqual(
                    0,
                    $courier->current_assigned_count,
                    "Assigned count should be >= 0 after increment {$i}"
                );
                $this->assertLessThanOrEqual(
                    $courier->daily_capacity,
                    $courier->current_assigned_count,
                    "Assigned count should be <= daily_capacity after increment {$i}"
                );
            }

            // Property 3: Cannot increment beyond capacity
            if ($successfulIncrements >= $dailyCapacity) {
                $exceptionThrown = false;
                try {
                    $this->repository->incrementAssignedCount($courierId);
                } catch (\RuntimeException $e) {
                    $exceptionThrown = true;
                    $this->assertStringContainsString(
                        'Capacity invariant violation',
                        $e->getMessage(),
                        "Exception should indicate capacity invariant violation"
                    );
                }
                $this->assertTrue(
                    $exceptionThrown,
                    "Incrementing beyond capacity should throw RuntimeException"
                );

                // Verify count didn't change
                $courier = $this->repository->findById($courierId);
                $this->assertEquals(
                    $dailyCapacity,
                    $courier->current_assigned_count,
                    "Count should remain at capacity after failed increment"
                );
            }

            // Property 4: Decrement operations maintain invariant
            if ($successfulIncrements > 0) {
                // Decrement once
                $result = $this->repository->decrementAssignedCount($courierId);
                $this->assertTrue($result, "Decrement should succeed when count > 0");

                $courier = $this->repository->findById($courierId);
                $this->assertGreaterThanOrEqual(
                    0,
                    $courier->current_assigned_count,
                    "Assigned count should be >= 0 after decrement"
                );
                $this->assertLessThanOrEqual(
                    $courier->daily_capacity,
                    $courier->current_assigned_count,
                    "Assigned count should be <= daily_capacity after decrement"
                );
            }

            // Property 5: Cannot decrement below zero
            // Decrement to zero
            $courier = $this->repository->findById($courierId);
            while ($courier->current_assigned_count > 0) {
                $this->repository->decrementAssignedCount($courierId);
                $courier = $this->repository->findById($courierId);
            }

            // Try to decrement when at zero
            $exceptionThrown = false;
            try {
                $this->repository->decrementAssignedCount($courierId);
            } catch (\RuntimeException $e) {
                $exceptionThrown = true;
                $this->assertStringContainsString(
                    'Capacity invariant violation',
                    $e->getMessage(),
                    "Exception should indicate capacity invariant violation"
                );
            }
            $this->assertTrue(
                $exceptionThrown,
                "Decrementing below zero should throw RuntimeException"
            );

            // Property 6: Final state should satisfy invariant
            $courier = $this->repository->findById($courierId);
            $this->assertEquals(
                0,
                $courier->current_assigned_count,
                "Count should be 0 after failed decrement"
            );
            $this->assertGreaterThanOrEqual(
                0,
                $courier->current_assigned_count,
                "Final assigned count should be >= 0"
            );
            $this->assertLessThanOrEqual(
                $courier->daily_capacity,
                $courier->current_assigned_count,
                "Final assigned count should be <= daily_capacity"
            );

            // Cleanup
            $this->pdo->exec("DELETE FROM couriers WHERE id = {$courierId}");
        });
    }

    /**
     * Property: Empty result set when no available couriers exist
     * 
     * For any call to findAvailable() when all couriers are at capacity,
     * the result should be an empty array.
     * 
     * @test
     * @group Property: Empty result handling
     */
    public function test_property_empty_result_when_no_available_couriers(): void
    {
        $this->forAll(
            Generator\choose(1, 5) // Number of at-capacity couriers to create
        )
        ->withMaxSize(100)
        ->then(function ($numAtCapacity) {
            // First, set all existing couriers to capacity
            $this->pdo->exec("UPDATE couriers SET current_assigned_count = daily_capacity WHERE id < 90000");
            
            // Create only at-capacity couriers
            $createdCourierIds = [];
            for ($i = 0; $i < $numAtCapacity; $i++) {
                $dailyCapacity = rand(20, 100);
                
                $courierId = $this->createTestCourier([
                    'name' => "At Capacity {$i}",
                    'serviceable_locations' => 'Downtown',
                    'daily_capacity' => $dailyCapacity,
                    'current_assigned_count' => $dailyCapacity // At capacity
                ]);
                $createdCourierIds[] = $courierId;
            }

            // Fetch available couriers
            $couriers = $this->repository->findAvailable();

            // Property: Should return empty array
            $this->assertIsArray($couriers, "Result should be an array");
            $this->assertEmpty(
                $couriers,
                "When all couriers are at capacity, findAvailable() should return empty array"
            );

            // Cleanup
            foreach ($createdCourierIds as $courierId) {
                $this->pdo->exec("DELETE FROM couriers WHERE id = {$courierId}");
            }
            
            // Restore original courier states (optional, but good practice)
            $this->pdo->exec("UPDATE couriers SET current_assigned_count = 0 WHERE id < 90000");
        });
    }

    /**
     * Property: Combined filters work correctly
     * 
     * For any call to findAvailable(location), both capacity and location 
     * filters should be applied simultaneously.
     * 
     * @test
     * @group Property: Combined filters
     */
    public function test_property_combined_capacity_and_location_filters(): void
    {
        $this->forAll(
            Generator\choose(2, 5) // Number of couriers per category
        )
        ->withMaxSize(100)
        ->then(function ($numPerCategory) {
            $targetLocation = 'Downtown';
            
            // Category 1: Available + Services Downtown (should be returned)
            $availableDowntownIds = [];
            for ($i = 0; $i < $numPerCategory; $i++) {
                $courierId = $this->createTestCourier([
                    'name' => "Available Downtown {$i}",
                    'serviceable_locations' => 'Downtown, Midtown',
                    'daily_capacity' => 50,
                    'current_assigned_count' => rand(0, 40)
                ]);
                $availableDowntownIds[] = $courierId;
            }

            // Category 2: At capacity + Services Downtown (should NOT be returned)
            $atCapacityDowntownIds = [];
            for ($i = 0; $i < $numPerCategory; $i++) {
                $courierId = $this->createTestCourier([
                    'name' => "At Capacity Downtown {$i}",
                    'serviceable_locations' => 'Downtown, Midtown',
                    'daily_capacity' => 50,
                    'current_assigned_count' => 50
                ]);
                $atCapacityDowntownIds[] = $courierId;
            }

            // Category 3: Available + Does NOT service Downtown (should NOT be returned)
            $availableUptownIds = [];
            for ($i = 0; $i < $numPerCategory; $i++) {
                $courierId = $this->createTestCourier([
                    'name' => "Available Uptown {$i}",
                    'serviceable_locations' => 'Uptown, Suburbs',
                    'daily_capacity' => 50,
                    'current_assigned_count' => rand(0, 40)
                ]);
                $availableUptownIds[] = $courierId;
            }

            // Fetch available couriers for Downtown
            $couriers = $this->repository->findAvailable($targetLocation);
            $returnedCourierIds = array_map(fn($c) => $c->id, $couriers);

            // Property: Only available Downtown couriers should be returned
            foreach ($availableDowntownIds as $courierId) {
                $this->assertContains(
                    $courierId,
                    $returnedCourierIds,
                    "Available Downtown courier {$courierId} should be returned"
                );
            }

            // Property: At-capacity Downtown couriers should NOT be returned
            foreach ($atCapacityDowntownIds as $courierId) {
                $this->assertNotContains(
                    $courierId,
                    $returnedCourierIds,
                    "At-capacity Downtown courier {$courierId} should not be returned"
                );
            }

            // Property: Available non-Downtown couriers should NOT be returned
            foreach ($availableUptownIds as $courierId) {
                $this->assertNotContains(
                    $courierId,
                    $returnedCourierIds,
                    "Available Uptown courier {$courierId} should not be returned"
                );
            }

            // Cleanup
            $allIds = array_merge($availableDowntownIds, $atCapacityDowntownIds, $availableUptownIds);
            foreach ($allIds as $courierId) {
                $this->pdo->exec("DELETE FROM couriers WHERE id = {$courierId}");
            }
        });
    }
}
