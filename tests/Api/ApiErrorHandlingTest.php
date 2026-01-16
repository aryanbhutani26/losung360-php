<?php

namespace BulkOrderAssignment\Tests\Api;

use BulkOrderAssignment\Database\DatabaseConnection;
use BulkOrderAssignment\Api\Controllers\OrderController;
use BulkOrderAssignment\Api\Controllers\CourierController;
use BulkOrderAssignment\Api\Controllers\AssignmentController;
use PHPUnit\Framework\TestCase;
use PDO;

/**
 * Unit tests for API error handling scenarios
 * 
 * Tests validation errors, invalid parameters, and error responses.
 * 
 * @group Feature: bulk-order-assignment
 */
class ApiErrorHandlingTest extends TestCase
{
    private DatabaseConnection $db;
    private PDO $pdo;

    protected function setUp(): void
    {
        // Load database configuration
        $config = require __DIR__ . '/../../config/database.php';
        
        // Get database connection
        DatabaseConnection::resetInstance();
        $this->db = DatabaseConnection::getInstance($config);
        $this->pdo = $this->db->getConnection();
    }

    protected function tearDown(): void
    {
        DatabaseConnection::resetInstance();
    }

    /**
     * Simulate API call by capturing output from controller
     * 
     * @param callable $controllerCall The controller method to call
     * @return array Decoded JSON response and HTTP status code
     */
    private function callApiEndpoint(callable $controllerCall): array
    {
        // Capture output and HTTP response code
        ob_start();
        
        try {
            $controllerCall();
        } catch (\Exception $e) {
            // Controller calls exit(), so we catch any exceptions
        }
        
        $output = ob_get_clean();
        
        // Decode JSON response
        $response = json_decode($output, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            $this->fail("Invalid JSON response: " . json_last_error_msg() . "\nOutput: " . $output);
        }
        
        return $response;
    }

    /**
     * Test invalid pagination parameters (negative page)
     * 
     * @test
     */
    public function test_invalid_pagination_negative_page(): void
    {
        $_GET = ['page' => -1, 'limit' => 10];
        
        $response = $this->callApiEndpoint(function() {
            $controller = new OrderController();
            $controller->getUnassigned();
        });

        // Should return validation error
        $this->assertFalse($response['success']);
        $this->assertEquals('ValidationError', $response['error']);
        $this->assertStringContainsString('page', strtolower($response['message']));
    }

    /**
     * Test invalid pagination parameters (negative limit)
     * 
     * @test
     */
    public function test_invalid_pagination_negative_limit(): void
    {
        $_GET = ['page' => 1, 'limit' => -10];
        
        $response = $this->callApiEndpoint(function() {
            $controller = new OrderController();
            $controller->getUnassigned();
        });

        // Should return validation error
        $this->assertFalse($response['success']);
        $this->assertEquals('ValidationError', $response['error']);
        $this->assertStringContainsString('limit', strtolower($response['message']));
    }

    /**
     * Test invalid pagination parameters (limit exceeds maximum)
     * 
     * @test
     */
    public function test_invalid_pagination_limit_exceeds_maximum(): void
    {
        $_GET = ['page' => 1, 'limit' => 2000]; // Max is 1000
        
        $response = $this->callApiEndpoint(function() {
            $controller = new OrderController();
            $controller->getUnassigned();
        });

        // Should return validation error
        $this->assertFalse($response['success']);
        $this->assertEquals('ValidationError', $response['error']);
        $this->assertStringContainsString('limit', strtolower($response['message']));
    }

    /**
     * Test empty results for unassigned orders
     * 
     * @test
     */
    public function test_empty_results_unassigned_orders(): void
    {
        // Delete all unassigned orders
        $this->pdo->exec("DELETE FROM order_assignments WHERE order_id IN (SELECT order_id FROM orders WHERE status IN ('NEW', 'UNASSIGNED'))");
        $this->pdo->exec("DELETE FROM orders WHERE status IN ('NEW', 'UNASSIGNED')");
        
        $_GET = ['page' => 1, 'limit' => 100];
        
        $response = $this->callApiEndpoint(function() {
            $controller = new OrderController();
            $controller->getUnassigned();
        });

        // Should return success with empty data
        $this->assertTrue($response['success']);
        $this->assertArrayHasKey('data', $response);
        $this->assertIsArray($response['data']);
        $this->assertEmpty($response['data']);
        $this->assertEquals(0, $response['pagination']['total']);
    }

    /**
     * Test empty results for available couriers
     * 
     * @test
     */
    public function test_empty_results_available_couriers(): void
    {
        // Set all couriers to full capacity
        $this->pdo->exec("UPDATE couriers SET current_assigned_count = daily_capacity");
        
        $_GET = [];
        
        $response = $this->callApiEndpoint(function() {
            $controller = new CourierController();
            $controller->getAvailable();
        });

        // Should return success with empty data
        $this->assertTrue($response['success']);
        $this->assertArrayHasKey('data', $response);
        $this->assertIsArray($response['data']);
        $this->assertEmpty($response['data']);
        
        // Reset couriers
        $this->pdo->exec("UPDATE couriers SET current_assigned_count = 0");
    }

    /**
     * Test invalid date format in assignments filter
     * 
     * @test
     */
    public function test_invalid_date_format_assignments(): void
    {
        $_GET = ['date' => 'invalid-date'];
        
        $response = $this->callApiEndpoint(function() {
            $controller = new AssignmentController();
            $controller->getAssignments();
        });

        // Should return validation error
        $this->assertFalse($response['success']);
        $this->assertEquals('ValidationError', $response['error']);
        $this->assertStringContainsString('date', strtolower($response['message']));
    }

    /**
     * Test valid pagination with page 1
     * 
     * @test
     */
    public function test_valid_pagination_page_1(): void
    {
        $_GET = ['page' => 1, 'limit' => 10];
        
        $response = $this->callApiEndpoint(function() {
            $controller = new OrderController();
            $controller->getUnassigned();
        });

        // Should return success
        $this->assertTrue($response['success']);
        $this->assertArrayHasKey('data', $response);
        $this->assertArrayHasKey('pagination', $response);
        $this->assertEquals(1, $response['pagination']['page']);
        $this->assertEquals(10, $response['pagination']['limit']);
    }

    /**
     * Test valid date format in assignments filter
     * 
     * @test
     */
    public function test_valid_date_format_assignments(): void
    {
        $_GET = ['date' => '2024-01-15', 'page' => 1, 'limit' => 50];
        
        $response = $this->callApiEndpoint(function() {
            $controller = new AssignmentController();
            $controller->getAssignments();
        });

        // Should return success (even if no results)
        $this->assertTrue($response['success']);
        $this->assertArrayHasKey('data', $response);
        $this->assertArrayHasKey('pagination', $response);
    }
}

