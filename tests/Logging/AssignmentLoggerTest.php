<?php

namespace BulkOrderAssignment\Tests\Logging;

use PHPUnit\Framework\TestCase;
use BulkOrderAssignment\Logging\AssignmentLogger;
use BulkOrderAssignment\Database\DatabaseConnection;
use PDO;

class AssignmentLoggerTest extends TestCase
{
    private PDO $pdo;
    private AssignmentLogger $logger;
    private array $config;

    protected function setUp(): void
    {
        // Reset singleton before each test
        DatabaseConnection::resetInstance();
        
        // Load database configuration
        $this->config = require __DIR__ . '/../../config/database.php';
        
        // Get database connection
        $dbConnection = DatabaseConnection::getInstance($this->config);
        $this->pdo = $dbConnection->getConnection();
        
        // Create logger instance
        $this->logger = new AssignmentLogger($this->pdo);
        
        // Clean up logs before each test
        $this->pdo->exec("DELETE FROM assignment_logs");
    }

    protected function tearDown(): void
    {
        // Clean up after tests
        $this->pdo->exec("DELETE FROM assignment_logs");
        
        // Reset singleton
        DatabaseConnection::resetInstance();
    }

    public function test_logSuccess_creates_success_log_entry(): void
    {
        $orderId = 123;
        $courierId = 456;
        
        $this->logger->logSuccess($orderId, $courierId);
        
        $stmt = $this->pdo->query("SELECT * FROM assignment_logs WHERE order_id = {$orderId}");
        $log = $stmt->fetch(PDO::FETCH_ASSOC);
        
        $this->assertNotNull($log);
        $this->assertEquals($orderId, $log['order_id']);
        $this->assertEquals($courierId, $log['courier_id']);
        $this->assertEquals('ASSIGN', $log['operation']);
        $this->assertEquals('SUCCESS', $log['status']);
        $this->assertNull($log['error_message']);
    }

    public function test_logFailure_creates_failure_log_entry(): void
    {
        $orderId = 789;
        $reason = 'No available courier for location: Downtown';
        
        $this->logger->logFailure($orderId, $reason);
        
        $stmt = $this->pdo->query("SELECT * FROM assignment_logs WHERE order_id = {$orderId}");
        $log = $stmt->fetch(PDO::FETCH_ASSOC);
        
        $this->assertNotNull($log);
        $this->assertEquals($orderId, $log['order_id']);
        $this->assertNull($log['courier_id']);
        $this->assertEquals('ASSIGN', $log['operation']);
        $this->assertEquals('FAILED', $log['status']);
        $this->assertEquals($reason, $log['error_message']);
    }

    public function test_logError_creates_error_log_entry_with_context(): void
    {
        $message = 'Database connection failed';
        $context = [
            'order_id' => 111,
            'courier_id' => 222,
            'operation' => 'ASSIGN',
            'additional_info' => 'Connection timeout'
        ];
        
        $this->logger->logError($message, $context);
        
        $stmt = $this->pdo->query("SELECT * FROM assignment_logs WHERE order_id = 111");
        $log = $stmt->fetch(PDO::FETCH_ASSOC);
        
        $this->assertNotNull($log);
        $this->assertEquals(111, $log['order_id']);
        $this->assertEquals(222, $log['courier_id']);
        $this->assertEquals('ASSIGN', $log['operation']);
        $this->assertEquals('ERROR', $log['status']);
        $this->assertStringContainsString($message, $log['error_message']);
        $this->assertStringContainsString('Connection timeout', $log['error_message']);
    }

    public function test_logError_without_context(): void
    {
        $message = 'General error occurred';
        
        $this->logger->logError($message);
        
        $stmt = $this->pdo->query("SELECT * FROM assignment_logs WHERE operation = 'ERROR'");
        $log = $stmt->fetch(PDO::FETCH_ASSOC);
        
        $this->assertNotNull($log);
        $this->assertNull($log['order_id']);
        $this->assertNull($log['courier_id']);
        $this->assertEquals('ERROR', $log['operation']);
        $this->assertEquals('ERROR', $log['status']);
        $this->assertStringContainsString($message, $log['error_message']);
    }

    public function test_logRetry_creates_retry_log_entry(): void
    {
        $attempt = 2;
        $errorMessage = 'Deadlock detected, retrying...';
        
        $this->logger->logRetry($attempt, $errorMessage);
        
        $stmt = $this->pdo->query("SELECT * FROM assignment_logs WHERE operation = 'RETRY'");
        $log = $stmt->fetch(PDO::FETCH_ASSOC);
        
        $this->assertNotNull($log);
        $this->assertNull($log['order_id']);
        $this->assertNull($log['courier_id']);
        $this->assertEquals('RETRY', $log['operation']);
        $this->assertEquals('ATTEMPT_2', $log['status']);
        $this->assertEquals($errorMessage, $log['error_message']);
    }

    public function test_multiple_log_entries_are_persisted(): void
    {
        $this->logger->logSuccess(1, 10);
        $this->logger->logSuccess(2, 11);
        $this->logger->logFailure(3, 'No courier available');
        $this->logger->logRetry(1, 'Connection timeout');
        
        $stmt = $this->pdo->query("SELECT COUNT(*) as count FROM assignment_logs");
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        $this->assertEquals(4, $result['count']);
    }

    public function test_logSuccess_with_timestamp(): void
    {
        $orderId = 999;
        $courierId = 888;
        
        $this->logger->logSuccess($orderId, $courierId);
        
        $stmt = $this->pdo->query("SELECT * FROM assignment_logs WHERE order_id = {$orderId}");
        $log = $stmt->fetch(PDO::FETCH_ASSOC);
        
        // Verify that created_at timestamp exists and is not null
        $this->assertNotNull($log['created_at']);
        $this->assertNotEmpty($log['created_at']);
        
        // Verify it's a valid datetime format
        $logTime = \DateTime::createFromFormat('Y-m-d H:i:s', $log['created_at']);
        $this->assertInstanceOf(\DateTime::class, $logTime, 'created_at should be a valid datetime');
    }
}
