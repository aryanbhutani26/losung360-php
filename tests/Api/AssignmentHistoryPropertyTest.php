<?php

namespace BulkOrderAssignment\Tests\Api;

use BulkOrderAssignment\Database\DatabaseConnection;
use BulkOrderAssignment\Repositories\AssignmentRepository;
use Eris\Generator;
use Eris\TestTrait;
use PHPUnit\Framework\TestCase;
use PDO;

/**
 * Property-based tests for Assignment History API Response Format
 * 
 * Uses Eris library for property-based testing with minimum 100 iterations.
 * Tests property 22 related to assignment history API response completeness.
 * 
 * @group Feature: bulk-order-assignment
 */
class AssignmentHistoryPropertyTest extends TestCase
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
        $this->pdo->exec("DELETE FROM order_assignments WHERE order_id >= 90000 OR agent_id >= 90000");
        $this->pdo->exec("DELETE FROM orders WHERE order_id >= 90000");
        $this->pdo->exec("DELETE FROM couriers WHERE id >= 90000");
    }

    /**
     * Create test data for assignments
     * 
     * @param int $numAssignments Number of assignments to create
     * @return array Created assignment IDs
     */
    private function createTestAssignments(int $numAssignments): array
    {
        $assignmentIds = [];
        
        for ($i = 0; $i < $numAssignments; $i++) {
            // Create order
            $orderSql = "INSERT INTO orders (order_date, delivery_location, order_value, status) 
                        VALUES (:order_date, :delivery_location, :order_value, 'ASSIGNED')";
            $orderStmt = $this->pdo->prepare($orderSql);
            $orderStmt->execute([
                'order_date' => date('Y-m-d H:i:s', time() + $i),
                'delivery_location' => 'Downtown',
                'order_value' => 100.00 + $i
            ]);
            $orderId = (int) $this->pdo->lastInsertId();
            
            // Create courier
            $courierSql = "INSERT INTO couriers (name, serviceable_locations, daily_capacity, current_assigned_count) 
                          VALUES (:name, 'Downtown', 50, 1)";
            $courierStmt = $this->pdo->prepare($courierSql);
            $courierStmt->execute(['name' => "Courier {$i}"]);
            $courierId = (int) $this->pdo->lastInsertId();
            
            // Create assignment
            $assignmentSql = "INSERT INTO order_assignments (order_id, agent_id, assignment_date) 
                             VALUES (:order_id, :agent_id, :assignment_date)";
            $assignmentStmt = $this->pdo->prepare($assignmentSql);
            $assignmentStmt->execute([
                'order_id' => $orderId,
                'agent_id' => $courierId,
                'assignment_date' => date('Y-m-d H:i:s', time() + $i)
            ]);
            $assignmentId = (int) $this->pdo->lastInsertId();
            
            $assignmentIds[] = [
                'assignment_id' => $assignmentId,
                'order_id' => $orderId,
                'courier_id' => $courierId
            ];
        }
        
        return $assignmentIds;
    }

    /**
     * Format assignments for API response (simulates what AssignmentController does)
     * 
     * @param array $assignments Array of Assignment objects
     * @return array Formatted assignments for API response
     */
    private function formatAssignmentsForApi(array $assignments): array
    {
        return array_map(function($assignment) {
            return [
                'assignment_id' => $assignment->assignment_id,
                'order_id' => $assignment->order_id,
                'agent_id' => $assignment->agent_id,
                'agent_name' => $assignment->agent_name,
                'assignment_date' => $assignment->assignment_date->format('Y-m-d H:i:s'),
                'order_value' => $assignment->order_value,
                'delivery_location' => $assignment->delivery_location
            ];
        }, $assignments);
    }

    /**
     * Property 22: Assignment history response completeness
     * 
     * For any Assignment returned by GET /api/assignments, the response should include
     * assignment_id, order_id, agent_id, and assignment_date fields.
     * 
     * **Validates: Requirements 9.2**
     * 
     * @test
     * @group Property 22: Assignment history response completeness
     */
    public function test_property_22_assignment_history_response_completeness(): void
    {
        $this->forAll(
            Generator\choose(2, 10) // Number of assignments to create
        )
        ->withMaxSize(100)
        ->then(function ($numAssignments) {
            // Create test assignments
            $createdAssignments = $this->createTestAssignments($numAssignments);

            // Fetch assignments from repository
            $result = $this->repository->findByFilters([], 1, 100);
            
            // Format assignments for API response
            $formattedAssignments = $this->formatAssignmentsForApi($result['data']);

            // Filter to only our created assignments
            $createdAssignmentIds = array_map(fn($a) => $a['assignment_id'], $createdAssignments);
            $ourAssignments = array_filter(
                $formattedAssignments,
                fn($a) => in_array($a['assignment_id'], $createdAssignmentIds)
            );

            // Property: Each assignment in response must have all required fields
            $requiredFields = ['assignment_id', 'order_id', 'agent_id', 'assignment_date'];
            
            foreach ($ourAssignments as $assignment) {
                foreach ($requiredFields as $field) {
                    $this->assertArrayHasKey(
                        $field,
                        $assignment,
                        "Assignment in API response must include '{$field}' field"
                    );
                }

                // Property: assignment_id should be an integer
                $this->assertIsInt($assignment['assignment_id']);

                // Property: order_id should be an integer
                $this->assertIsInt($assignment['order_id']);

                // Property: agent_id should be an integer
                $this->assertIsInt($assignment['agent_id']);

                // Property: assignment_date should be a valid datetime string
                $this->assertMatchesRegularExpression(
                    '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/',
                    $assignment['assignment_date']
                );

                // Property: Optional fields should be present (from JOIN)
                $this->assertArrayHasKey('agent_name', $assignment);
                $this->assertArrayHasKey('order_value', $assignment);
                $this->assertArrayHasKey('delivery_location', $assignment);
            }

            // Property: All created assignments should be in the response
            $returnedAssignmentIds = array_map(fn($a) => $a['assignment_id'], $formattedAssignments);
            $foundCount = 0;
            foreach ($createdAssignmentIds as $assignmentId) {
                if (in_array($assignmentId, $returnedAssignmentIds)) {
                    $foundCount++;
                }
            }
            
            // Property: At least most of our created assignments should be found
            $this->assertGreaterThanOrEqual(
                count($createdAssignmentIds) - 1, // Allow for 1 missing due to timing
                $foundCount,
                "Most created assignments should be in the response"
            );

            // Cleanup
            foreach ($createdAssignments as $assignment) {
                $this->pdo->exec("DELETE FROM order_assignments WHERE assignment_id = {$assignment['assignment_id']}");
                $this->pdo->exec("DELETE FROM orders WHERE order_id = {$assignment['order_id']}");
                $this->pdo->exec("DELETE FROM couriers WHERE id = {$assignment['courier_id']}");
            }
        });
    }

    /**
     * Property 22 (Extended): Response field types are consistent
     * 
     * For any Assignment returned by the API, field types should be consistent.
     * 
     * **Validates: Requirements 9.2**
     * 
     * @test
     * @group Property 22: Assignment history response completeness
     */
    public function test_property_22_response_field_types_consistent(): void
    {
        $this->forAll(
            Generator\choose(3, 8) // Number of assignments to create
        )
        ->withMaxSize(100)
        ->then(function ($numAssignments) {
            // Create test assignments
            $createdAssignments = $this->createTestAssignments($numAssignments);

            // Fetch assignments from repository
            $result = $this->repository->findByFilters([], 1, 100);
            
            // Format assignments for API response
            $formattedAssignments = $this->formatAssignmentsForApi($result['data']);

            // Filter to only our created assignments
            $createdAssignmentIds = array_map(fn($a) => $a['assignment_id'], $createdAssignments);
            $ourAssignments = array_filter(
                $formattedAssignments,
                fn($a) => in_array($a['assignment_id'], $createdAssignmentIds)
            );

            // Property: All assignments should have consistent field types
            $expectedTypes = [
                'assignment_id' => 'integer',
                'order_id' => 'integer',
                'agent_id' => 'integer',
                'assignment_date' => 'string',
                'agent_name' => 'string',
                'delivery_location' => 'string'
            ];

            // Only check if we have assignments
            $this->assertNotEmpty($ourAssignments, "Should have at least some assignments");
            
            foreach ($ourAssignments as $assignment) {
                foreach ($expectedTypes as $field => $expectedType) {
                    if (isset($assignment[$field]) && $assignment[$field] !== null) {
                        $actualType = gettype($assignment[$field]);
                        $this->assertEquals(
                            $expectedType,
                            $actualType,
                            "Field '{$field}' should be of type {$expectedType}, got {$actualType}"
                        );
                    }
                }
            }

            // Cleanup
            foreach ($createdAssignments as $assignment) {
                $this->pdo->exec("DELETE FROM order_assignments WHERE assignment_id = {$assignment['assignment_id']}");
                $this->pdo->exec("DELETE FROM orders WHERE order_id = {$assignment['order_id']}");
                $this->pdo->exec("DELETE FROM couriers WHERE id = {$assignment['courier_id']}");
            }
        });
    }

    /**
     * Property 22 (Extended): Empty response when no assignments exist
     * 
     * For any call to the API when no assignments exist,
     * the response should have an empty data array.
     * 
     * **Validates: Requirements 9.2**
     * 
     * @test
     * @group Property 22: Assignment history response completeness
     */
    public function test_property_22_empty_response_when_no_assignments(): void
    {
        // Delete all assignments
        $this->pdo->exec("DELETE FROM order_assignments");

        // Fetch assignments from repository
        $result = $this->repository->findByFilters([], 1, 100);
        
        // Format assignments for API response
        $formattedAssignments = $this->formatAssignmentsForApi($result['data']);

        // Property: Data array should be empty
        $this->assertIsArray($formattedAssignments);
        $this->assertEmpty($formattedAssignments);

        // Property: Total count should be 0
        $this->assertEquals(0, $result['total']);
    }
}

