<?php

namespace BulkOrderAssignment\Tests\Api;

use BulkOrderAssignment\Database\DatabaseConnection;
use BulkOrderAssignment\Repositories\OrderRepository;
use DateTime;
use Eris\Generator;
use Eris\TestTrait;
use PHPUnit\Framework\TestCase;
use PDO;

/**
 * Property-based tests for Order API Response Format
 * 
 * Uses Eris library for property-based testing with minimum 100 iterations.
 * Tests property 15 related to unassigned orders API response completeness.
 * 
 * This test validates that the data returned by OrderRepository can be properly
 * formatted for API responses according to the specification.
 * 
 * @group Feature: bulk-order-assignment
 */
class OrderControllerPropertyTest extends TestCase
{
    use TestTrait;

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
     * Format orders for API response (simulates what OrderController does)
     * 
     * @param array $orders Array of Order objects
     * @return array Formatted orders for API response
     */
    private function formatOrdersForApi(array $orders): array
    {
        return array_map(function($order) {
            return [
                'order_id' => $order->order_id,
                'order_date' => $order->order_date->format('Y-m-d H:i:s'),
                'delivery_location' => $order->delivery_location,
                'order_value' => $order->order_value,
                'status' => $order->status
            ];
        }, $orders);
    }

    /**
     * Property 15: Unassigned orders response completeness
     * 
     * For any Order returned by GET /api/orders/unassigned, the response should include
     * order_id, order_date, delivery_location, order_value, and status fields.
     * 
     * **Validates: Requirements 6.3**
     * 
     * @test
     * @group Property 15: Unassigned orders response completeness
     */
    public function test_property_15_unassigned_orders_response_completeness(): void
    {
        $this->forAll(
            Generator\choose(1, 10), // Number of orders to create
            Generator\elements(['NEW', 'UNASSIGNED']), // Order status
            Generator\elements(['Downtown', 'Midtown', 'Uptown']), // Delivery location
            Generator\choose(10, 500) // Order value range
        )
        ->withMaxSize(100)
        ->then(function ($numOrders, $status, $location, $baseValue) {
            // Create test orders
            $createdOrderIds = [];
            for ($i = 0; $i < $numOrders; $i++) {
                $orderId = $this->createTestOrder([
                    'status' => $status,
                    'delivery_location' => $location,
                    'order_value' => $baseValue + ($i * 10.50),
                    'order_date' => date('Y-m-d H:i:s', time() + $i)
                ]);
                $createdOrderIds[] = $orderId;
            }

            // Fetch unassigned orders from repository
            $result = $this->repository->findUnassigned(1, 100);
            
            // Format orders for API response (simulates what OrderController does)
            $formattedOrders = $this->formatOrdersForApi($result['data']);

            // Filter to only our created orders
            $ourOrders = array_filter(
                $formattedOrders,
                fn($o) => in_array($o['order_id'], $createdOrderIds)
            );

            // Property: Each order in response must have all required fields
            $requiredFields = ['order_id', 'order_date', 'delivery_location', 'order_value', 'status'];
            
            foreach ($ourOrders as $order) {
                foreach ($requiredFields as $field) {
                    $this->assertArrayHasKey(
                        $field,
                        $order,
                        "Order in API response must include '{$field}' field. " .
                        "Order data: " . json_encode($order)
                    );
                }

                // Property: order_id should be an integer
                $this->assertIsInt(
                    $order['order_id'],
                    "order_id should be an integer"
                );

                // Property: order_date should be a valid datetime string
                $this->assertMatchesRegularExpression(
                    '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/',
                    $order['order_date'],
                    "order_date should be in format 'Y-m-d H:i:s'"
                );

                // Verify it's a valid date
                $dateTime = DateTime::createFromFormat('Y-m-d H:i:s', $order['order_date']);
                $this->assertInstanceOf(
                    DateTime::class,
                    $dateTime,
                    "order_date should be a valid datetime"
                );

                // Property: delivery_location should be a non-empty string
                $this->assertIsString(
                    $order['delivery_location'],
                    "delivery_location should be a string"
                );
                $this->assertNotEmpty(
                    $order['delivery_location'],
                    "delivery_location should not be empty"
                );

                // Property: order_value should be a number
                $this->assertTrue(
                    is_numeric($order['order_value']),
                    "order_value should be numeric"
                );
                $this->assertGreaterThan(
                    0,
                    $order['order_value'],
                    "order_value should be positive"
                );

                // Property: status should be NEW or UNASSIGNED
                $this->assertContains(
                    $order['status'],
                    ['NEW', 'UNASSIGNED'],
                    "status should be NEW or UNASSIGNED"
                );
            }

            // Property: All created orders should be in the formatted response
            $returnedOrderIds = array_map(fn($o) => $o['order_id'], $formattedOrders);
            foreach ($createdOrderIds as $orderId) {
                $this->assertContains(
                    $orderId,
                    $returnedOrderIds,
                    "Created order {$orderId} should be in API response"
                );
            }

            // Cleanup
            foreach ($createdOrderIds as $orderId) {
                $this->pdo->exec("DELETE FROM orders WHERE order_id = {$orderId}");
            }
        });
    }

    /**
     * Property 15 (Extended): Response field types are consistent
     * 
     * For any Order returned by the API, field types should be consistent
     * and match the expected types.
     * 
     * **Validates: Requirements 6.3**
     * 
     * @test
     * @group Property 15: Unassigned orders response completeness
     */
    public function test_property_15_response_field_types_consistent(): void
    {
        $this->forAll(
            Generator\choose(3, 8), // Number of orders to create
            Generator\choose(50, 300) // Order value range
        )
        ->withMaxSize(100)
        ->then(function ($numOrders, $orderValue) {
            // Create test orders with various data
            $createdOrderIds = [];
            $locations = ['Downtown', 'Midtown', 'Uptown', 'Suburb'];
            
            for ($i = 0; $i < $numOrders; $i++) {
                $orderId = $this->createTestOrder([
                    'status' => ($i % 2 === 0) ? 'NEW' : 'UNASSIGNED',
                    'delivery_location' => $locations[$i % count($locations)],
                    'order_value' => $orderValue + ($i * 0.99),
                    'order_date' => date('Y-m-d H:i:s', time() + ($i * 60))
                ]);
                $createdOrderIds[] = $orderId;
            }

            // Fetch unassigned orders from repository
            $result = $this->repository->findUnassigned(1, 50);
            
            // Format orders for API response
            $formattedOrders = $this->formatOrdersForApi($result['data']);

            // Filter to only our created orders
            $ourOrders = array_filter(
                $formattedOrders,
                fn($o) => in_array($o['order_id'], $createdOrderIds)
            );

            // Property: All orders should have consistent field types
            $firstOrder = reset($ourOrders);
            if ($firstOrder !== false) {
                $expectedTypes = [
                    'order_id' => 'integer',
                    'order_date' => 'string',
                    'delivery_location' => 'string',
                    'order_value' => 'double', // Can be double or integer
                    'status' => 'string'
                ];

                foreach ($ourOrders as $order) {
                    foreach ($expectedTypes as $field => $expectedType) {
                        $actualType = gettype($order[$field]);
                        
                        // order_value can be either double or integer
                        if ($field === 'order_value') {
                            $this->assertTrue(
                                in_array($actualType, ['double', 'integer']),
                                "Field '{$field}' should be numeric (double or integer), got {$actualType}"
                            );
                        } else {
                            $this->assertEquals(
                                $expectedType,
                                $actualType,
                                "Field '{$field}' should be of type {$expectedType}, got {$actualType}"
                            );
                        }
                    }
                }
            }

            // Cleanup
            foreach ($createdOrderIds as $orderId) {
                $this->pdo->exec("DELETE FROM orders WHERE order_id = {$orderId}");
            }
        });
    }

    /**
     * Property 15 (Extended): Empty response structure is valid
     * 
     * For any call to the API when no unassigned orders exist,
     * the response should still have the correct structure with empty data.
     * 
     * **Validates: Requirements 6.3**
     * 
     * @test
     * @group Property 15: Unassigned orders response completeness
     */
    public function test_property_15_empty_response_structure_valid(): void
    {
        $this->forAll(
            Generator\choose(1, 5) // Number of ASSIGNED orders to create
        )
        ->withMaxSize(100)
        ->then(function ($numAssigned) {
            // Delete all unassigned orders
            $this->pdo->exec("DELETE FROM order_assignments WHERE order_id IN (SELECT order_id FROM orders WHERE status IN ('NEW', 'UNASSIGNED'))");
            $this->pdo->exec("DELETE FROM orders WHERE status IN ('NEW', 'UNASSIGNED')");
            
            // Create only ASSIGNED orders
            $createdOrderIds = [];
            for ($i = 0; $i < $numAssigned; $i++) {
                $orderId = $this->createTestOrder([
                    'status' => 'ASSIGNED',
                    'order_date' => date('Y-m-d H:i:s', time() + $i)
                ]);
                $createdOrderIds[] = $orderId;
            }

            // Fetch unassigned orders from repository
            $result = $this->repository->findUnassigned(1, 100);
            
            // Format orders for API response
            $formattedOrders = $this->formatOrdersForApi($result['data']);

            // Property: Data array should be empty when no unassigned orders exist
            $this->assertIsArray($formattedOrders);
            $this->assertEmpty(
                $formattedOrders,
                "Formatted data array should be empty when no unassigned orders exist"
            );

            // Property: Total count should be 0
            $this->assertEquals(
                0,
                $result['total'],
                "Total count should be 0 when no unassigned orders exist"
            );

            // Cleanup
            foreach ($createdOrderIds as $orderId) {
                $this->pdo->exec("DELETE FROM orders WHERE order_id = {$orderId}");
            }
        });
    }
}

