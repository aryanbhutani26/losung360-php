<?php

namespace BulkOrderAssignment\Tests\Repositories;

use BulkOrderAssignment\Database\DatabaseConnection;
use BulkOrderAssignment\Repositories\AssignmentRepository;
use BulkOrderAssignment\Models\Assignment;
use DateTime;
use Eris\Generator;
use Eris\TestTrait;
use PHPUnit\Framework\TestCase;
use PDO;

/**
 * Property-based tests for AssignmentRepository
 * 
 * Uses Eris library for property-based testing with minimum 100 iterations.
 * Tests properties 23, 24, 25, and 26 related to assignment history retrieval.
 * 
 * @group Feature: bulk-order-assignment
 */
class AssignmentRepositoryPropertyTest extends TestCase
{
    use TestTrait;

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
            'status' => 'ASSIGNED'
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
     * Create a test assignment in the database
     * 
     * @param int $orderId Order ID
     * @param int $courierId Courier ID
     * @param string $assignmentDate Assignment date (Y-m-d H:i:s format)
     * @return int The created assignment ID
     */
    private function createTestAssignment(int $orderId, int $courierId, string $assignmentDate): int
    {
        $sql = "INSERT INTO order_assignments (order_id, agent_id, assignment_date) 
                VALUES (:order_id, :agent_id, :assignment_date)";
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':order_id', $orderId, PDO::PARAM_INT);
        $stmt->bindValue(':agent_id', $courierId, PDO::PARAM_INT);
        $stmt->bindValue(':assignment_date', $assignmentDate);
        $stmt->execute();

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Property 23: Assignment date filter correctness
     * 
     * For any call to findByFilters() with date parameter D,
     * all returned Assignments should have assignment_date matching date D.
     * 
     * **Validates: Requirements 9.3**
     * 
     * @test
     * @group Property 23: Assignment date filter correctness
     */
    public function test_property_23_assignment_date_filter_correctness(): void
    {
        $this->forAll(
            Generator\choose(1, 5), // Number of assignments on target date
            Generator\choose(1, 5)  // Number of assignments on other dates
        )
        ->withMaxSize(100)
        ->then(function ($numTargetDate, $numOtherDates) {
            // Define target date and other dates
            $targetDate = '2024-01-15';
            $otherDates = ['2024-01-14', '2024-01-16', '2024-01-17'];

            // Create courier
            $courierId = $this->createTestCourier([
                'name' => 'Test Courier'
            ]);

            // Create assignments on target date
            $targetDateAssignmentIds = [];
            for ($i = 0; $i < $numTargetDate; $i++) {
                $orderId = $this->createTestOrder();
                $assignmentDate = $targetDate . ' ' . sprintf('%02d:00:00', 10 + $i);
                $assignmentId = $this->createTestAssignment($orderId, $courierId, $assignmentDate);
                $targetDateAssignmentIds[] = $assignmentId;
            }

            // Create assignments on other dates
            $otherDateAssignmentIds = [];
            for ($i = 0; $i < $numOtherDates; $i++) {
                $orderId = $this->createTestOrder();
                $otherDate = $otherDates[$i % count($otherDates)];
                $assignmentDate = $otherDate . ' 10:00:00';
                $assignmentId = $this->createTestAssignment($orderId, $courierId, $assignmentDate);
                $otherDateAssignmentIds[] = $assignmentId;
            }

            // Fetch assignments for target date
            $result = $this->repository->findByFilters(['date' => $targetDate], 1, 1000);

            // Property: All returned assignments must have assignment_date matching target date
            foreach ($result['data'] as $assignment) {
                $this->assertInstanceOf(
                    Assignment::class,
                    $assignment,
                    "Result should contain Assignment objects"
                );

                $assignmentDateStr = $assignment->assignment_date->format('Y-m-d');
                $this->assertEquals(
                    $targetDate,
                    $assignmentDateStr,
                    "Assignment {$assignment->assignment_id} has date '{$assignmentDateStr}'. " .
                    "All returned assignments must have date '{$targetDate}'."
                );
            }

            // Property: Target date assignments must be in the result
            $returnedAssignmentIds = array_map(fn($a) => $a->assignment_id, $result['data']);
            foreach ($targetDateAssignmentIds as $targetId) {
                $this->assertContains(
                    $targetId,
                    $returnedAssignmentIds,
                    "Assignment {$targetId} on target date should be returned"
                );
            }

            // Property: Other date assignments must NOT be in the result
            foreach ($otherDateAssignmentIds as $otherId) {
                $this->assertNotContains(
                    $otherId,
                    $returnedAssignmentIds,
                    "Assignment {$otherId} on other date should not be returned"
                );
            }

            // Cleanup
            foreach (array_merge($targetDateAssignmentIds, $otherDateAssignmentIds) as $assignmentId) {
                $this->pdo->exec("DELETE FROM order_assignments WHERE assignment_id = {$assignmentId}");
            }
            $this->pdo->exec("DELETE FROM orders WHERE order_id >= 90000");
            $this->pdo->exec("DELETE FROM couriers WHERE id = {$courierId}");
        });
    }

    /**
     * Property 24: Assignment order filter correctness
     * 
     * For any call to findByFilters() with order_id parameter O,
     * all returned Assignments should have order_id equal to O.
     * 
     * **Validates: Requirements 9.4**
     * 
     * @test
     * @group Property 24: Assignment order filter correctness
     */
    public function test_property_24_assignment_order_filter_correctness(): void
    {
        $this->forAll(
            Generator\choose(1, 3) // Number of other orders to create
        )
        ->withMaxSize(100)
        ->then(function ($numOtherOrders) {
            // Create courier
            $courierId = $this->createTestCourier([
                'name' => 'Test Courier'
            ]);

            // Create target order and its assignment
            $targetOrderId = $this->createTestOrder();
            $targetAssignmentId = $this->createTestAssignment(
                $targetOrderId,
                $courierId,
                date('Y-m-d H:i:s')
            );

            // Create other orders and their assignments
            $otherAssignmentIds = [];
            for ($i = 0; $i < $numOtherOrders; $i++) {
                $otherOrderId = $this->createTestOrder();
                $assignmentId = $this->createTestAssignment(
                    $otherOrderId,
                    $courierId,
                    date('Y-m-d H:i:s', time() + $i)
                );
                $otherAssignmentIds[] = $assignmentId;
            }

            // Fetch assignments for target order
            $result = $this->repository->findByFilters(['order_id' => $targetOrderId], 1, 1000);

            // Property: All returned assignments must have order_id equal to target
            foreach ($result['data'] as $assignment) {
                $this->assertInstanceOf(
                    Assignment::class,
                    $assignment,
                    "Result should contain Assignment objects"
                );

                $this->assertEquals(
                    $targetOrderId,
                    $assignment->order_id,
                    "Assignment {$assignment->assignment_id} has order_id {$assignment->order_id}. " .
                    "All returned assignments must have order_id {$targetOrderId}."
                );
            }

            // Property: Target order assignment must be in the result
            $returnedAssignmentIds = array_map(fn($a) => $a->assignment_id, $result['data']);
            $this->assertContains(
                $targetAssignmentId,
                $returnedAssignmentIds,
                "Assignment {$targetAssignmentId} for target order should be returned"
            );

            // Property: Other order assignments must NOT be in the result
            foreach ($otherAssignmentIds as $otherId) {
                $this->assertNotContains(
                    $otherId,
                    $returnedAssignmentIds,
                    "Assignment {$otherId} for other order should not be returned"
                );
            }

            // Property: Result should contain exactly 1 assignment (unique constraint)
            $this->assertCount(
                1,
                $result['data'],
                "Should return exactly 1 assignment for the target order (unique constraint)"
            );

            // Cleanup
            $this->pdo->exec("DELETE FROM order_assignments WHERE assignment_id IN ({$targetAssignmentId}, " . implode(', ', $otherAssignmentIds) . ")");
            $this->pdo->exec("DELETE FROM orders WHERE order_id >= 90000");
            $this->pdo->exec("DELETE FROM couriers WHERE id = {$courierId}");
        });
    }

    /**
     * Property 25: Assignment courier filter correctness
     * 
     * For any call to findByFilters() with courier_id parameter C,
     * all returned Assignments should have agent_id equal to C.
     * 
     * **Validates: Requirements 9.5**
     * 
     * @test
     * @group Property 25: Assignment courier filter correctness
     */
    public function test_property_25_assignment_courier_filter_correctness(): void
    {
        $this->forAll(
            Generator\choose(1, 5), // Number of assignments for target courier
            Generator\choose(1, 5)  // Number of assignments for other couriers
        )
        ->withMaxSize(100)
        ->then(function ($numTargetCourier, $numOtherCouriers) {
            // Create target courier
            $targetCourierId = $this->createTestCourier([
                'name' => 'Target Courier'
            ]);

            // Create other couriers
            $otherCourierIds = [];
            for ($i = 0; $i < min($numOtherCouriers, 3); $i++) {
                $courierId = $this->createTestCourier([
                    'name' => "Other Courier {$i}"
                ]);
                $otherCourierIds[] = $courierId;
            }

            // Create assignments for target courier
            $targetCourierAssignmentIds = [];
            for ($i = 0; $i < $numTargetCourier; $i++) {
                $orderId = $this->createTestOrder();
                $assignmentId = $this->createTestAssignment(
                    $orderId,
                    $targetCourierId,
                    date('Y-m-d H:i:s', time() + $i)
                );
                $targetCourierAssignmentIds[] = $assignmentId;
            }

            // Create assignments for other couriers
            $otherCourierAssignmentIds = [];
            for ($i = 0; $i < $numOtherCouriers; $i++) {
                $orderId = $this->createTestOrder();
                $courierId = $otherCourierIds[$i % count($otherCourierIds)];
                $assignmentId = $this->createTestAssignment(
                    $orderId,
                    $courierId,
                    date('Y-m-d H:i:s', time() + $numTargetCourier + $i)
                );
                $otherCourierAssignmentIds[] = $assignmentId;
            }

            // Fetch assignments for target courier
            $result = $this->repository->findByFilters(['courier_id' => $targetCourierId], 1, 1000);

            // Property: All returned assignments must have agent_id equal to target courier
            foreach ($result['data'] as $assignment) {
                $this->assertInstanceOf(
                    Assignment::class,
                    $assignment,
                    "Result should contain Assignment objects"
                );

                $this->assertEquals(
                    $targetCourierId,
                    $assignment->agent_id,
                    "Assignment {$assignment->assignment_id} has agent_id {$assignment->agent_id}. " .
                    "All returned assignments must have agent_id {$targetCourierId}."
                );
            }

            // Property: Target courier assignments must be in the result
            $returnedAssignmentIds = array_map(fn($a) => $a->assignment_id, $result['data']);
            foreach ($targetCourierAssignmentIds as $targetId) {
                $this->assertContains(
                    $targetId,
                    $returnedAssignmentIds,
                    "Assignment {$targetId} for target courier should be returned"
                );
            }

            // Property: Other courier assignments must NOT be in the result
            foreach ($otherCourierAssignmentIds as $otherId) {
                $this->assertNotContains(
                    $otherId,
                    $returnedAssignmentIds,
                    "Assignment {$otherId} for other courier should not be returned"
                );
            }

            // Property: Result count should match number of target courier assignments
            $this->assertCount(
                $numTargetCourier,
                $result['data'],
                "Should return exactly {$numTargetCourier} assignments for target courier"
            );

            // Cleanup
            $allAssignmentIds = array_merge($targetCourierAssignmentIds, $otherCourierAssignmentIds);
            foreach ($allAssignmentIds as $assignmentId) {
                $this->pdo->exec("DELETE FROM order_assignments WHERE assignment_id = {$assignmentId}");
            }
            $this->pdo->exec("DELETE FROM orders WHERE order_id >= 90000");
            $allCourierIds = array_merge([$targetCourierId], $otherCourierIds);
            foreach ($allCourierIds as $courierId) {
                $this->pdo->exec("DELETE FROM couriers WHERE id = {$courierId}");
            }
        });
    }

    /**
     * Property 26: Assignment history pagination
     * 
     * For any call to findByFilters() with limit parameter L,
     * the response should contain at most L assignments.
     * 
     * **Validates: Requirements 9.6**
     * 
     * @test
     * @group Property 26: Assignment history pagination
     */
    public function test_property_26_assignment_history_pagination(): void
    {
        $this->forAll(
            Generator\choose(5, 20), // Number of assignments to create
            Generator\choose(1, 10)  // Limit (page size)
        )
        ->withMaxSize(100)
        ->then(function ($numAssignments, $limit) {
            // Create courier
            $courierId = $this->createTestCourier([
                'name' => 'Test Courier'
            ]);

            // Create test assignments
            $createdAssignmentIds = [];
            for ($i = 0; $i < $numAssignments; $i++) {
                $orderId = $this->createTestOrder();
                $assignmentDate = date('Y-m-d H:i:s', time() + $i);
                $assignmentId = $this->createTestAssignment($orderId, $courierId, $assignmentDate);
                $createdAssignmentIds[] = $assignmentId;
            }

            // Fetch first page with limit
            $result = $this->repository->findByFilters([], 1, $limit);

            // Property: Result should contain at most 'limit' assignments
            $this->assertLessThanOrEqual(
                $limit,
                count($result['data']),
                "findByFilters([], 1, {$limit}) should return at most {$limit} assignments. " .
                "Got " . count($result['data']) . " assignments."
            );

            // Property: If total >= limit, should return exactly limit assignments
            if ($result['total'] >= $limit) {
                $this->assertEquals(
                    $limit,
                    count($result['data']),
                    "When total ({$result['total']}) >= limit ({$limit}), " .
                    "should return exactly {$limit} assignments"
                );
            }

            // Property: If total < limit, should return exactly total assignments
            if ($result['total'] < $limit) {
                $this->assertEquals(
                    $result['total'],
                    count($result['data']),
                    "When total ({$result['total']}) < limit ({$limit}), " .
                    "should return exactly {$result['total']} assignments"
                );
            }

            // Property: Total count should be accurate
            $this->assertGreaterThanOrEqual(
                $numAssignments,
                $result['total'],
                "Total count should include at least the {$numAssignments} assignments we created"
            );

            // Cleanup
            foreach ($createdAssignmentIds as $assignmentId) {
                $this->pdo->exec("DELETE FROM order_assignments WHERE assignment_id = {$assignmentId}");
            }
            $this->pdo->exec("DELETE FROM orders WHERE order_id >= 90000");
            $this->pdo->exec("DELETE FROM couriers WHERE id = {$courierId}");
        });
    }

    /**
     * Property 26 (Extended): Pagination consistency across pages
     * 
     * For any pagination parameters, consecutive pages should not overlap
     * and should cover all available assignments when filtered to a specific courier.
     * 
     * **Validates: Requirements 9.6**
     * 
     * @test
     * @group Property 26: Assignment history pagination
     */
    public function test_property_26_pagination_consistency_across_pages(): void
    {
        $this->forAll(
            Generator\choose(10, 25), // Number of assignments to create
            Generator\choose(3, 8)    // Page size
        )
        ->withMaxSize(100)
        ->then(function ($numAssignments, $pageSize) {
            // Clean up any existing test assignments first
            $this->pdo->exec("DELETE FROM order_assignments WHERE order_id >= 90000");
            $this->pdo->exec("DELETE FROM orders WHERE order_id >= 90000");
            $this->pdo->exec("DELETE FROM couriers WHERE id >= 90000");

            // Create courier with unique ID
            $courierId = $this->createTestCourier([
                'name' => 'Pagination Test Courier'
            ]);

            // Create test assignments with unique timestamps (use seconds to ensure uniqueness)
            $createdAssignmentIds = [];
            $baseTime = time() + 100000; // Use future time to avoid conflicts
            for ($i = 0; $i < $numAssignments; $i++) {
                $orderId = $this->createTestOrder();
                // Add more spacing between timestamps to ensure uniqueness
                $assignmentDate = date('Y-m-d H:i:s', $baseTime + ($i * 10));
                $assignmentId = $this->createTestAssignment($orderId, $courierId, $assignmentDate);
                $createdAssignmentIds[] = $assignmentId;
                
                // Small delay to ensure database timestamp precision
                usleep(1000);
            }

            // Fetch all pages filtered by our test courier to isolate test data
            $allFetchedAssignmentIds = [];
            $page = 1;
            $maxPages = 10; // Safety limit

            do {
                $result = $this->repository->findByFilters(['courier_id' => $courierId], $page, $pageSize);
                $pageAssignmentIds = array_map(fn($a) => $a->assignment_id, $result['data']);

                // Property: No assignment should appear in multiple pages
                $overlap = array_intersect($allFetchedAssignmentIds, $pageAssignmentIds);
                $this->assertEmpty(
                    $overlap,
                    "Page {$page} contains assignments that were already fetched: " . implode(', ', $overlap)
                );

                $allFetchedAssignmentIds = array_merge($allFetchedAssignmentIds, $pageAssignmentIds);
                $page++;

                // Break if no more results or safety limit reached
                if (empty($result['data']) || $page > $maxPages) {
                    break;
                }
            } while (true);

            // Property: All created assignments should be fetched across all pages
            foreach ($createdAssignmentIds as $assignmentId) {
                $this->assertContains(
                    $assignmentId,
                    $allFetchedAssignmentIds,
                    "Assignment {$assignmentId} was not fetched across all pages"
                );
            }

            // Property: No extra assignments should be fetched
            $this->assertCount(
                $numAssignments,
                $allFetchedAssignmentIds,
                "Should fetch exactly {$numAssignments} assignments across all pages"
            );

            // Cleanup
            foreach ($createdAssignmentIds as $assignmentId) {
                $this->pdo->exec("DELETE FROM order_assignments WHERE assignment_id = {$assignmentId}");
            }
            $this->pdo->exec("DELETE FROM orders WHERE order_id >= 90000");
            $this->pdo->exec("DELETE FROM couriers WHERE id = {$courierId}");
        });
    }

    /**
     * Property: Combined filters work correctly
     * 
     * For any call to findByFilters() with multiple filters,
     * all filters should be applied simultaneously (AND logic).
     * 
     * @test
     * @group Property: Combined filters
     */
    public function test_property_combined_filters(): void
    {
        $this->forAll(
            Generator\choose(1, 3) // Number of assignments per category
        )
        ->withMaxSize(100)
        ->then(function ($numPerCategory) {
            $targetDate = '2024-01-15';
            $otherDate = '2024-01-16';

            // Create two couriers
            $targetCourierId = $this->createTestCourier(['name' => 'Target Courier']);
            $otherCourierId = $this->createTestCourier(['name' => 'Other Courier']);

            // Category 1: Target date + Target courier (should be returned)
            $matchingAssignmentIds = [];
            for ($i = 0; $i < $numPerCategory; $i++) {
                $orderId = $this->createTestOrder();
                $assignmentDate = $targetDate . ' ' . sprintf('%02d:00:00', 10 + $i);
                $assignmentId = $this->createTestAssignment($orderId, $targetCourierId, $assignmentDate);
                $matchingAssignmentIds[] = $assignmentId;
            }

            // Category 2: Target date + Other courier (should NOT be returned)
            $wrongCourierIds = [];
            for ($i = 0; $i < $numPerCategory; $i++) {
                $orderId = $this->createTestOrder();
                $assignmentDate = $targetDate . ' ' . sprintf('%02d:00:00', 14 + $i);
                $assignmentId = $this->createTestAssignment($orderId, $otherCourierId, $assignmentDate);
                $wrongCourierIds[] = $assignmentId;
            }

            // Category 3: Other date + Target courier (should NOT be returned)
            $wrongDateIds = [];
            for ($i = 0; $i < $numPerCategory; $i++) {
                $orderId = $this->createTestOrder();
                $assignmentDate = $otherDate . ' 10:00:00';
                $assignmentId = $this->createTestAssignment($orderId, $targetCourierId, $assignmentDate);
                $wrongDateIds[] = $assignmentId;
            }

            // Fetch assignments with combined filters
            $result = $this->repository->findByFilters([
                'date' => $targetDate,
                'courier_id' => $targetCourierId
            ], 1, 1000);

            $returnedAssignmentIds = array_map(fn($a) => $a->assignment_id, $result['data']);

            // Property: Only assignments matching ALL filters should be returned
            foreach ($matchingAssignmentIds as $matchingId) {
                $this->assertContains(
                    $matchingId,
                    $returnedAssignmentIds,
                    "Assignment {$matchingId} matches all filters and should be returned"
                );
            }

            // Property: Assignments with wrong courier should NOT be returned
            foreach ($wrongCourierIds as $wrongId) {
                $this->assertNotContains(
                    $wrongId,
                    $returnedAssignmentIds,
                    "Assignment {$wrongId} has wrong courier and should not be returned"
                );
            }

            // Property: Assignments with wrong date should NOT be returned
            foreach ($wrongDateIds as $wrongId) {
                $this->assertNotContains(
                    $wrongId,
                    $returnedAssignmentIds,
                    "Assignment {$wrongId} has wrong date and should not be returned"
                );
            }

            // Property: Result count should match number of matching assignments
            $this->assertCount(
                $numPerCategory,
                $result['data'],
                "Should return exactly {$numPerCategory} assignments matching all filters"
            );

            // Cleanup
            $allIds = array_merge($matchingAssignmentIds, $wrongCourierIds, $wrongDateIds);
            foreach ($allIds as $assignmentId) {
                $this->pdo->exec("DELETE FROM order_assignments WHERE assignment_id = {$assignmentId}");
            }
            $this->pdo->exec("DELETE FROM orders WHERE order_id >= 90000");
            $this->pdo->exec("DELETE FROM couriers WHERE id IN ({$targetCourierId}, {$otherCourierId})");
        });
    }

    /**
     * Property: Empty result set when no assignments match filters
     * 
     * For any call to findByFilters() with filters that match no assignments,
     * the result should be an empty array with total count 0.
     * 
     * @test
     * @group Property: Empty result handling
     */
    public function test_property_empty_result_when_no_matching_assignments(): void
    {
        $this->forAll(
            Generator\choose(1, 5) // Number of assignments to create
        )
        ->withMaxSize(100)
        ->then(function ($numAssignments) {
            // Create courier
            $courierId = $this->createTestCourier(['name' => 'Test Courier']);

            // Create assignments on specific date
            $createdAssignmentIds = [];
            $existingDate = '2024-01-15';
            for ($i = 0; $i < $numAssignments; $i++) {
                $orderId = $this->createTestOrder();
                $assignmentDate = $existingDate . ' 10:00:00';
                $assignmentId = $this->createTestAssignment($orderId, $courierId, $assignmentDate);
                $createdAssignmentIds[] = $assignmentId;
            }

            // Fetch assignments for a date that doesn't exist
            $nonExistentDate = '2025-12-31';
            $result = $this->repository->findByFilters(['date' => $nonExistentDate], 1, 100);

            // Property: Should return empty data array
            $this->assertIsArray($result['data'], "Result should have 'data' key");
            $this->assertEmpty(
                $result['data'],
                "When no assignments match the filter, findByFilters() should return empty data array"
            );

            // Property: Total count should be 0
            $this->assertEquals(
                0,
                $result['total'],
                "When no assignments match the filter, total count should be 0"
            );

            // Cleanup
            foreach ($createdAssignmentIds as $assignmentId) {
                $this->pdo->exec("DELETE FROM order_assignments WHERE assignment_id = {$assignmentId}");
            }
            $this->pdo->exec("DELETE FROM orders WHERE order_id >= 90000");
            $this->pdo->exec("DELETE FROM couriers WHERE id = {$courierId}");
        });
    }

    /**
     * Property: Response includes joined data fields
     * 
     * For any Assignment returned by findByFilters(),
     * the response should include joined data (agent_name, delivery_location, order_value).
     * 
     * @test
     * @group Property: Response completeness
     */
    public function test_property_response_includes_joined_data(): void
    {
        $this->forAll(
            Generator\choose(1, 5) // Number of assignments to create
        )
        ->withMaxSize(100)
        ->then(function ($numAssignments) {
            // Create courier with specific name
            $courierName = 'John Doe';
            $courierId = $this->createTestCourier(['name' => $courierName]);

            // Create assignments
            $createdAssignmentIds = [];
            for ($i = 0; $i < $numAssignments; $i++) {
                $orderId = $this->createTestOrder([
                    'delivery_location' => 'Downtown',
                    'order_value' => 150.50
                ]);
                $assignmentDate = date('Y-m-d H:i:s', time() + $i);
                $assignmentId = $this->createTestAssignment($orderId, $courierId, $assignmentDate);
                $createdAssignmentIds[] = $assignmentId;
            }

            // Fetch assignments
            $result = $this->repository->findByFilters([], 1, 1000);

            // Filter to only our created assignments
            $ourAssignments = array_filter(
                $result['data'],
                fn($a) => in_array($a->assignment_id, $createdAssignmentIds)
            );

            // Property: All assignments should have joined data fields
            foreach ($ourAssignments as $assignment) {
                $this->assertNotNull(
                    $assignment->agent_name,
                    "Assignment {$assignment->assignment_id} should have agent_name from joined data"
                );

                $this->assertEquals(
                    $courierName,
                    $assignment->agent_name,
                    "Assignment {$assignment->assignment_id} should have correct agent_name"
                );

                $this->assertNotNull(
                    $assignment->delivery_location,
                    "Assignment {$assignment->assignment_id} should have delivery_location from joined data"
                );

                $this->assertNotNull(
                    $assignment->order_value,
                    "Assignment {$assignment->assignment_id} should have order_value from joined data"
                );
            }

            // Cleanup
            foreach ($createdAssignmentIds as $assignmentId) {
                $this->pdo->exec("DELETE FROM order_assignments WHERE assignment_id = {$assignmentId}");
            }
            $this->pdo->exec("DELETE FROM orders WHERE order_id >= 90000");
            $this->pdo->exec("DELETE FROM couriers WHERE id = {$courierId}");
        });
    }
}
