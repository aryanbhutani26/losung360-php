<?php

namespace BulkOrderAssignment\Tests\Repositories;

use BulkOrderAssignment\Database\DatabaseConnection;
use BulkOrderAssignment\Repositories\OrderRepository;
use BulkOrderAssignment\Models\Order;
use DateTime;
use Eris\Generator;
use Eris\TestTrait;
use PHPUnit\Framework\TestCase;
use PDO;

/**
 * Property-based tests for OrderRepository
 * 
 * Uses Eris library for property-based testing with minimum 100 iterations.
 * Tests properties 14, 16, and 17 related to unassigned orders retrieval.
 * 
 * @group Feature: bulk-order-assignment
 */
class OrderRepositoryPropertyTest extends TestCase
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
     * Property 14: Unassigned orders filter correctness
     * 
     * For any call to findUnassigned(), all returned Orders should have 
     * status 'NEW' or 'UNASSIGNED'.
     * 
     * **Validates: Requirements 6.2**
     * 
     * @test
     * @group Property 14: Unassigned orders filter correctness
     */
    public function test_property_14_unassigned_orders_filter_correctness(): void
    {
        $this->forAll(
            Generator\choose(1, 5), // Number of NEW orders to create
            Generator\choose(1, 5), // Number of UNASSIGNED orders to create
            Generator\choose(1, 5)  // Number of ASSIGNED orders to create
        )
        ->withMaxSize(100)
        ->then(function ($numNew, $numUnassigned, $numAssigned) {
            // Create orders with different statuses
            $createdOrderIds = [
                'NEW' => [],
                'UNASSIGNED' => [],
                'ASSIGNED' => []
            ];

            // Create NEW orders
            for ($i = 0; $i < $numNew; $i++) {
                $orderId = $this->createTestOrder([
                    'status' => 'NEW',
                    'order_date' => date('Y-m-d H:i:s', time() + $i)
                ]);
                $createdOrderIds['NEW'][] = $orderId;
            }

            // Create UNASSIGNED orders
            for ($i = 0; $i < $numUnassigned; $i++) {
                $orderId = $this->createTestOrder([
                    'status' => 'UNASSIGNED',
                    'order_date' => date('Y-m-d H:i:s', time() + $numNew + $i)
                ]);
                $createdOrderIds['UNASSIGNED'][] = $orderId;
            }

            // Create ASSIGNED orders (should NOT be returned)
            for ($i = 0; $i < $numAssigned; $i++) {
                $orderId = $this->createTestOrder([
                    'status' => 'ASSIGNED',
                    'order_date' => date('Y-m-d H:i:s', time() + $numNew + $numUnassigned + $i)
                ]);
                $createdOrderIds['ASSIGNED'][] = $orderId;
            }

            // Fetch unassigned orders
            $result = $this->repository->findUnassigned(1, 1000);

            // Property: All returned orders must have status NEW or UNASSIGNED
            foreach ($result['data'] as $order) {
                $this->assertInstanceOf(
                    Order::class,
                    $order,
                    "Result should contain Order objects"
                );
                
                $this->assertContains(
                    $order->status,
                    ['NEW', 'UNASSIGNED'],
                    "Order {$order->order_id} has invalid status '{$order->status}'. " .
                    "All returned orders must have status NEW or UNASSIGNED."
                );
            }

            // Property: ASSIGNED orders must NOT be in the result
            $returnedOrderIds = array_map(fn($o) => $o->order_id, $result['data']);
            foreach ($createdOrderIds['ASSIGNED'] as $assignedOrderId) {
                $this->assertNotContains(
                    $assignedOrderId,
                    $returnedOrderIds,
                    "ASSIGNED order {$assignedOrderId} should not be returned by findUnassigned()"
                );
            }

            // Property: NEW orders must be in the result
            foreach ($createdOrderIds['NEW'] as $newOrderId) {
                $this->assertContains(
                    $newOrderId,
                    $returnedOrderIds,
                    "NEW order {$newOrderId} should be returned by findUnassigned()"
                );
            }

            // Property: UNASSIGNED orders must be in the result
            foreach ($createdOrderIds['UNASSIGNED'] as $unassignedOrderId) {
                $this->assertContains(
                    $unassignedOrderId,
                    $returnedOrderIds,
                    "UNASSIGNED order {$unassignedOrderId} should be returned by findUnassigned()"
                );
            }

            // Cleanup
            foreach (array_merge(...array_values($createdOrderIds)) as $orderId) {
                $this->pdo->exec("DELETE FROM orders WHERE order_id = {$orderId}");
            }
        });
    }

    /**
     * Property 16: Unassigned orders pagination
     * 
     * For any call to findUnassigned() with limit parameter L,
     * the response should contain at most L orders (or fewer if total available is less than L).
     * 
     * **Validates: Requirements 6.4**
     * 
     * @test
     * @group Property 16: Unassigned orders pagination
     */
    public function test_property_16_unassigned_orders_pagination(): void
    {
        $this->forAll(
            Generator\choose(5, 20), // Number of orders to create
            Generator\choose(1, 10)  // Limit (page size)
        )
        ->withMaxSize(100)
        ->then(function ($numOrders, $limit) {
            // Create test orders
            $createdOrderIds = [];
            for ($i = 0; $i < $numOrders; $i++) {
                $orderId = $this->createTestOrder([
                    'status' => ($i % 2 === 0) ? 'NEW' : 'UNASSIGNED',
                    'order_date' => date('Y-m-d H:i:s', time() + $i)
                ]);
                $createdOrderIds[] = $orderId;
            }

            // Fetch first page with limit
            $result = $this->repository->findUnassigned(1, $limit);

            // Property: Result should contain at most 'limit' orders
            $this->assertLessThanOrEqual(
                $limit,
                count($result['data']),
                "findUnassigned(1, {$limit}) should return at most {$limit} orders. " .
                "Got " . count($result['data']) . " orders."
            );

            // Property: If total >= limit, should return exactly limit orders
            if ($result['total'] >= $limit) {
                $this->assertEquals(
                    $limit,
                    count($result['data']),
                    "When total ({$result['total']}) >= limit ({$limit}), " .
                    "should return exactly {$limit} orders"
                );
            }

            // Property: If total < limit, should return exactly total orders
            if ($result['total'] < $limit) {
                $this->assertEquals(
                    $result['total'],
                    count($result['data']),
                    "When total ({$result['total']}) < limit ({$limit}), " .
                    "should return exactly {$result['total']} orders"
                );
            }

            // Property: Total count should be accurate
            $this->assertGreaterThanOrEqual(
                $numOrders,
                $result['total'],
                "Total count should include at least the {$numOrders} orders we created"
            );

            // Cleanup
            foreach ($createdOrderIds as $orderId) {
                $this->pdo->exec("DELETE FROM orders WHERE order_id = {$orderId}");
            }
        });
    }

    /**
     * Property 16 (Extended): Pagination consistency across pages
     * 
     * For any pagination parameters, consecutive pages should not overlap
     * and should cover all available orders.
     * 
     * **Validates: Requirements 6.4**
     * 
     * @test
     * @group Property 16: Unassigned orders pagination
     */
    public function test_property_16_pagination_consistency_across_pages(): void
    {
        $this->forAll(
            Generator\choose(10, 25), // Number of orders to create
            Generator\choose(3, 8)    // Page size
        )
        ->withMaxSize(100)
        ->then(function ($numOrders, $pageSize) {
            // Clean up any existing test orders first
            $this->pdo->exec("DELETE FROM orders WHERE order_id >= 90000");
            
            // Create test orders with unique timestamps
            $createdOrderIds = [];
            $baseTime = time() + 100000; // Use future time to avoid conflicts
            for ($i = 0; $i < $numOrders; $i++) {
                $orderId = $this->createTestOrder([
                    'status' => 'NEW',
                    'order_date' => date('Y-m-d H:i:s', $baseTime + $i)
                ]);
                $createdOrderIds[] = $orderId;
            }

            // Fetch all pages
            $allFetchedOrderIds = [];
            $page = 1;
            $maxPages = 10; // Safety limit
            
            do {
                $result = $this->repository->findUnassigned($page, $pageSize);
                $pageOrderIds = array_map(fn($o) => $o->order_id, $result['data']);
                
                // Property: No order should appear in multiple pages
                $overlap = array_intersect($allFetchedOrderIds, $pageOrderIds);
                $this->assertEmpty(
                    $overlap,
                    "Page {$page} contains orders that were already fetched: " . implode(', ', $overlap)
                );
                
                $allFetchedOrderIds = array_merge($allFetchedOrderIds, $pageOrderIds);
                $page++;
                
                // Break if no more results or safety limit reached
                if (empty($result['data']) || $page > $maxPages) {
                    break;
                }
            } while (true);

            // Property: All created orders should be fetched across all pages
            foreach ($createdOrderIds as $orderId) {
                $this->assertContains(
                    $orderId,
                    $allFetchedOrderIds,
                    "Order {$orderId} was not fetched across all pages"
                );
            }

            // Cleanup
            foreach ($createdOrderIds as $orderId) {
                $this->pdo->exec("DELETE FROM orders WHERE order_id = {$orderId}");
            }
        });
    }

    /**
     * Property 17: Unassigned orders date ordering
     * 
     * For any result set from findUnassigned(), the orders should be 
     * sorted by order_date in ascending order.
     * 
     * **Validates: Requirements 6.5**
     * 
     * @test
     * @group Property 17: Unassigned orders date ordering
     */
    public function test_property_17_unassigned_orders_date_ordering(): void
    {
        $this->forAll(
            Generator\choose(5, 15) // Number of orders to create
        )
        ->withMaxSize(100)
        ->then(function ($numOrders) {
            // Create test orders with random dates
            $createdOrderIds = [];
            $createdDates = [];
            
            // Generate random timestamps within a range
            $baseTime = strtotime('2024-01-01 00:00:00');
            $timeRange = 86400 * 30; // 30 days range
            
            for ($i = 0; $i < $numOrders; $i++) {
                // Generate random timestamp
                $randomOffset = rand(0, $timeRange);
                $orderDate = date('Y-m-d H:i:s', $baseTime + $randomOffset + $i); // Add $i to ensure uniqueness
                
                $orderId = $this->createTestOrder([
                    'status' => ($i % 3 === 0) ? 'UNASSIGNED' : 'NEW',
                    'order_date' => $orderDate
                ]);
                
                $createdOrderIds[] = $orderId;
                $createdDates[$orderId] = $orderDate;
            }

            // Fetch unassigned orders
            $result = $this->repository->findUnassigned(1, 1000);

            // Filter to only our created orders
            $ourOrders = array_filter(
                $result['data'],
                fn($o) => in_array($o->order_id, $createdOrderIds)
            );

            // Property: Orders should be sorted by order_date ascending
            $previousTimestamp = null;
            foreach ($ourOrders as $order) {
                $currentTimestamp = $order->order_date->getTimestamp();
                
                if ($previousTimestamp !== null) {
                    $this->assertGreaterThanOrEqual(
                        $previousTimestamp,
                        $currentTimestamp,
                        "Orders should be sorted by order_date ascending. " .
                        "Order {$order->order_id} (date: {$order->order_date->format('Y-m-d H:i:s')}) " .
                        "appears before an order with a later date."
                    );
                }
                
                $previousTimestamp = $currentTimestamp;
            }

            // Alternative verification: Extract dates and compare with sorted version
            $actualDates = array_values(array_map(
                fn($o) => $o->order_date->getTimestamp(),
                $ourOrders
            ));
            
            $sortedDates = $actualDates;
            sort($sortedDates);
            
            $this->assertEquals(
                $sortedDates,
                $actualDates,
                "Orders should be sorted by order_date in ascending order"
            );

            // Cleanup
            foreach ($createdOrderIds as $orderId) {
                $this->pdo->exec("DELETE FROM orders WHERE order_id = {$orderId}");
            }
        });
    }

    /**
     * Property 17 (Extended): Date ordering is consistent across pages
     * 
     * For any pagination, the last order on page N should have an order_date
     * less than or equal to the first order on page N+1.
     * 
     * **Validates: Requirements 6.5**
     * 
     * @test
     * @group Property 17: Unassigned orders date ordering
     */
    public function test_property_17_date_ordering_consistent_across_pages(): void
    {
        $this->forAll(
            Generator\choose(15, 30), // Number of orders to create
            Generator\choose(3, 7)    // Page size
        )
        ->withMaxSize(100)
        ->then(function ($numOrders, $pageSize) {
            // Create test orders with sequential dates
            $createdOrderIds = [];
            $baseTime = strtotime('2024-01-01 00:00:00');
            
            for ($i = 0; $i < $numOrders; $i++) {
                $orderDate = date('Y-m-d H:i:s', $baseTime + ($i * 60)); // 1 minute apart
                
                $orderId = $this->createTestOrder([
                    'status' => 'NEW',
                    'order_date' => $orderDate
                ]);
                
                $createdOrderIds[] = $orderId;
            }

            // Fetch first two pages
            $page1 = $this->repository->findUnassigned(1, $pageSize);
            $page2 = $this->repository->findUnassigned(2, $pageSize);

            // Property: If both pages have data, last order of page 1 should be <= first order of page 2
            if (!empty($page1['data']) && !empty($page2['data'])) {
                $lastOrderPage1 = end($page1['data']);
                $firstOrderPage2 = reset($page2['data']);
                
                $this->assertLessThanOrEqual(
                    $firstOrderPage2->order_date->getTimestamp(),
                    $lastOrderPage1->order_date->getTimestamp(),
                    "Last order on page 1 (date: {$lastOrderPage1->order_date->format('Y-m-d H:i:s')}) " .
                    "should have order_date <= first order on page 2 (date: {$firstOrderPage2->order_date->format('Y-m-d H:i:s')})"
                );
            }

            // Cleanup
            foreach ($createdOrderIds as $orderId) {
                $this->pdo->exec("DELETE FROM orders WHERE order_id = {$orderId}");
            }
        });
    }

    /**
     * Property: Empty result set when no unassigned orders exist
     * 
     * For any call to findUnassigned() when only ASSIGNED orders exist,
     * the result should be an empty array.
     * 
     * @test
     * @group Property: Empty result handling
     */
    public function test_property_empty_result_when_no_unassigned_orders(): void
    {
        $this->forAll(
            Generator\choose(1, 10) // Number of ASSIGNED orders to create
        )
        ->withMaxSize(100)
        ->then(function ($numAssigned) {
            // First, delete ALL unassigned orders to ensure clean state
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

            // Fetch unassigned orders
            $result = $this->repository->findUnassigned(1, 100);

            // Property: Should return empty data array
            $this->assertIsArray($result['data'], "Result should have 'data' key");
            $this->assertEmpty(
                $result['data'],
                "When only ASSIGNED orders exist, findUnassigned() should return empty data array"
            );

            // Property: Total count should be 0
            $this->assertEquals(
                0,
                $result['total'],
                "When only ASSIGNED orders exist, total count should be 0"
            );

            // Cleanup
            foreach ($createdOrderIds as $orderId) {
                $this->pdo->exec("DELETE FROM orders WHERE order_id = {$orderId}");
            }
        });
    }
}
