<?php

namespace BulkOrderAssignment\Tests\Api;

use BulkOrderAssignment\Database\DatabaseConnection;
use BulkOrderAssignment\Repositories\CourierRepository;
use Eris\Generator;
use Eris\TestTrait;
use PHPUnit\Framework\TestCase;
use PDO;

/**
 * Property-based tests for Courier API Response Format
 * 
 * Uses Eris library for property-based testing with minimum 100 iterations.
 * Tests property 19 related to available couriers API response completeness.
 * 
 * @group Feature: bulk-order-assignment
 */
class CourierControllerPropertyTest extends TestCase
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
     * Format couriers for API response (simulates what CourierController does)
     * 
     * @param array $couriers Array of Courier objects
     * @return array Formatted couriers for API response
     */
    private function formatCouriersForApi(array $couriers): array
    {
        return array_map(function($courier) {
            return [
                'id' => $courier->id,
                'name' => $courier->name,
                'serviceable_locations' => $courier->serviceable_locations,
                'daily_capacity' => $courier->daily_capacity,
                'current_assigned_count' => $courier->current_assigned_count,
                'available_capacity' => $courier->getAvailableCapacity()
            ];
        }, $couriers);
    }

    /**
     * Property 19: Available couriers response completeness
     * 
     * For any Courier returned by GET /api/couriers/available, the response should include
     * id, name, serviceable_locations, daily_capacity, and current_assigned_count fields.
     * 
     * **Validates: Requirements 7.3**
     * 
     * @test
     * @group Property 19: Available couriers response completeness
     */
    public function test_property_19_available_couriers_response_completeness(): void
    {
        $this->forAll(
            Generator\choose(1, 8), // Number of couriers to create
            Generator\choose(20, 100), // Daily capacity
            Generator\choose(0, 15) // Current assigned count
        )
        ->withMaxSize(100)
        ->then(function ($numCouriers, $capacity, $assigned) {
            // Ensure assigned doesn't exceed capacity
            $assigned = min($assigned, $capacity - 1);
            
            // Create test couriers
            $createdCourierIds = [];
            $locations = ['Downtown', 'Midtown', 'Uptown'];
            
            for ($i = 0; $i < $numCouriers; $i++) {
                $courierLocations = [];
                // Randomly assign 1-3 locations
                $numLocations = ($i % 3) + 1;
                for ($j = 0; $j < $numLocations; $j++) {
                    $courierLocations[] = $locations[($i + $j) % count($locations)];
                }
                
                $courierId = $this->createTestCourier([
                    'name' => "Courier {$i}",
                    'serviceable_locations' => implode(',', array_unique($courierLocations)),
                    'daily_capacity' => $capacity + $i,
                    'current_assigned_count' => $assigned + ($i % 5)
                ]);
                $createdCourierIds[] = $courierId;
            }

            // Fetch available couriers from repository
            $couriers = $this->repository->findAvailable();
            
            // Format couriers for API response
            $formattedCouriers = $this->formatCouriersForApi($couriers);

            // Filter to only our created couriers
            $ourCouriers = array_filter(
                $formattedCouriers,
                fn($c) => in_array($c['id'], $createdCourierIds)
            );

            // Property: Each courier in response must have all required fields
            $requiredFields = ['id', 'name', 'serviceable_locations', 'daily_capacity', 'current_assigned_count'];
            
            foreach ($ourCouriers as $courier) {
                foreach ($requiredFields as $field) {
                    $this->assertArrayHasKey(
                        $field,
                        $courier,
                        "Courier in API response must include '{$field}' field. " .
                        "Courier data: " . json_encode($courier)
                    );
                }

                // Property: id should be an integer
                $this->assertIsInt(
                    $courier['id'],
                    "id should be an integer"
                );

                // Property: name should be a non-empty string
                $this->assertIsString(
                    $courier['name'],
                    "name should be a string"
                );
                $this->assertNotEmpty(
                    $courier['name'],
                    "name should not be empty"
                );

                // Property: serviceable_locations should be an array
                $this->assertIsArray(
                    $courier['serviceable_locations'],
                    "serviceable_locations should be an array"
                );
                $this->assertNotEmpty(
                    $courier['serviceable_locations'],
                    "serviceable_locations should not be empty"
                );

                // Property: daily_capacity should be a positive integer
                $this->assertIsInt(
                    $courier['daily_capacity'],
                    "daily_capacity should be an integer"
                );
                $this->assertGreaterThan(
                    0,
                    $courier['daily_capacity'],
                    "daily_capacity should be positive"
                );

                // Property: current_assigned_count should be a non-negative integer
                $this->assertIsInt(
                    $courier['current_assigned_count'],
                    "current_assigned_count should be an integer"
                );
                $this->assertGreaterThanOrEqual(
                    0,
                    $courier['current_assigned_count'],
                    "current_assigned_count should be non-negative"
                );

                // Property: available_capacity should be present and correct
                $this->assertArrayHasKey(
                    'available_capacity',
                    $courier,
                    "Courier response should include 'available_capacity' field"
                );
                $this->assertEquals(
                    $courier['daily_capacity'] - $courier['current_assigned_count'],
                    $courier['available_capacity'],
                    "available_capacity should equal daily_capacity - current_assigned_count"
                );
            }

            // Property: All created couriers should be in the response (they all have available capacity)
            $returnedCourierIds = array_map(fn($c) => $c['id'], $formattedCouriers);
            foreach ($createdCourierIds as $courierId) {
                $this->assertContains(
                    $courierId,
                    $returnedCourierIds,
                    "Created courier {$courierId} should be in API response"
                );
            }

            // Cleanup
            foreach ($createdCourierIds as $courierId) {
                $this->pdo->exec("DELETE FROM couriers WHERE id = {$courierId}");
            }
        });
    }

    /**
     * Property 19 (Extended): Response field types are consistent
     * 
     * For any Courier returned by the API, field types should be consistent
     * and match the expected types.
     * 
     * **Validates: Requirements 7.3**
     * 
     * @test
     * @group Property 19: Available couriers response completeness
     */
    public function test_property_19_response_field_types_consistent(): void
    {
        $this->forAll(
            Generator\choose(3, 10), // Number of couriers to create
            Generator\choose(30, 80) // Daily capacity range
        )
        ->withMaxSize(100)
        ->then(function ($numCouriers, $baseCapacity) {
            // Create test couriers with various data
            $createdCourierIds = [];
            $locations = ['Downtown', 'Midtown', 'Uptown', 'Suburb', 'Industrial'];
            
            for ($i = 0; $i < $numCouriers; $i++) {
                // Create varied location combinations
                $numLocs = ($i % 4) + 1;
                $courierLocs = array_slice($locations, $i % count($locations), $numLocs);
                
                $courierId = $this->createTestCourier([
                    'name' => "Test Courier " . chr(65 + $i),
                    'serviceable_locations' => implode(',', $courierLocs),
                    'daily_capacity' => $baseCapacity + ($i * 5),
                    'current_assigned_count' => ($i * 3) % ($baseCapacity + ($i * 5))
                ]);
                $createdCourierIds[] = $courierId;
            }

            // Fetch available couriers from repository
            $couriers = $this->repository->findAvailable();
            
            // Format couriers for API response
            $formattedCouriers = $this->formatCouriersForApi($couriers);

            // Filter to only our created couriers
            $ourCouriers = array_filter(
                $formattedCouriers,
                fn($c) => in_array($c['id'], $createdCourierIds)
            );

            // Property: All couriers should have consistent field types
            $firstCourier = reset($ourCouriers);
            if ($firstCourier !== false) {
                $expectedTypes = [
                    'id' => 'integer',
                    'name' => 'string',
                    'serviceable_locations' => 'array',
                    'daily_capacity' => 'integer',
                    'current_assigned_count' => 'integer',
                    'available_capacity' => 'integer'
                ];

                foreach ($ourCouriers as $courier) {
                    foreach ($expectedTypes as $field => $expectedType) {
                        $actualType = gettype($courier[$field]);
                        $this->assertEquals(
                            $expectedType,
                            $actualType,
                            "Field '{$field}' should be of type {$expectedType}, got {$actualType}"
                        );
                    }
                }
            }

            // Cleanup
            foreach ($createdCourierIds as $courierId) {
                $this->pdo->exec("DELETE FROM couriers WHERE id = {$courierId}");
            }
        });
    }

    /**
     * Property 19 (Extended): Empty response when no available couriers
     * 
     * For any call to the API when no couriers have available capacity,
     * the response should have an empty data array.
     * 
     * **Validates: Requirements 7.3**
     * 
     * @test
     * @group Property 19: Available couriers response completeness
     */
    public function test_property_19_empty_response_when_no_available_couriers(): void
    {
        $this->forAll(
            Generator\choose(1, 5), // Number of at-capacity couriers to create
            Generator\choose(20, 50) // Capacity value
        )
        ->withMaxSize(100)
        ->then(function ($numCouriers, $capacity) {
            // Create couriers at full capacity
            $createdCourierIds = [];
            for ($i = 0; $i < $numCouriers; $i++) {
                $courierId = $this->createTestCourier([
                    'name' => "Full Courier {$i}",
                    'serviceable_locations' => 'Downtown',
                    'daily_capacity' => $capacity,
                    'current_assigned_count' => $capacity // At capacity
                ]);
                $createdCourierIds[] = $courierId;
            }

            // Fetch available couriers from repository
            $couriers = $this->repository->findAvailable();
            
            // Format couriers for API response
            $formattedCouriers = $this->formatCouriersForApi($couriers);

            // Filter to only our created couriers
            $ourCouriers = array_filter(
                $formattedCouriers,
                fn($c) => in_array($c['id'], $createdCourierIds)
            );

            // Property: No couriers at capacity should be in the response
            $this->assertEmpty(
                $ourCouriers,
                "Couriers at full capacity should not be in available couriers response"
            );

            // Cleanup
            foreach ($createdCourierIds as $courierId) {
                $this->pdo->exec("DELETE FROM couriers WHERE id = {$courierId}");
            }
        });
    }
}

