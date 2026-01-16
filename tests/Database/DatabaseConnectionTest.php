<?php
/**
 * Unit tests for DatabaseConnection class
 * 
 * Tests the singleton pattern, connection management, and transaction methods
 */

namespace BulkOrderAssignment\Tests\Database;

use PHPUnit\Framework\TestCase;
use BulkOrderAssignment\Database\DatabaseConnection;
use PDO;

class DatabaseConnectionTest extends TestCase
{
    private array $config;

    protected function setUp(): void
    {
        // Reset singleton before each test
        DatabaseConnection::resetInstance();

        // Load database configuration
        $this->config = require __DIR__ . '/../../config/database.php';
    }

    protected function tearDown(): void
    {
        // Reset singleton after each test
        DatabaseConnection::resetInstance();
    }

    /**
     * Test that getInstance returns a DatabaseConnection instance
     */
    public function testGetInstanceReturnsDatabaseConnection(): void
    {
        $instance = DatabaseConnection::getInstance($this->config);
        $this->assertInstanceOf(DatabaseConnection::class, $instance);
    }

    /**
     * Test singleton pattern - multiple calls return same instance
     */
    public function testSingletonPatternReturnsSameInstance(): void
    {
        $instance1 = DatabaseConnection::getInstance($this->config);
        $instance2 = DatabaseConnection::getInstance();

        $this->assertSame($instance1, $instance2);
    }

    /**
     * Test that getInstance throws exception when config is null on first call
     */
    public function testGetInstanceThrowsExceptionWithoutConfig(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage("Configuration must be provided on first getInstance() call");

        DatabaseConnection::getInstance();
    }

    /**
     * Test that getConnection returns a PDO instance
     */
    public function testGetConnectionReturnsPDO(): void
    {
        $instance = DatabaseConnection::getInstance($this->config);
        $pdo = $instance->getConnection();

        $this->assertInstanceOf(PDO::class, $pdo);
    }

    /**
     * Test that PDO is configured with correct error mode
     */
    public function testPDOErrorModeIsException(): void
    {
        $instance = DatabaseConnection::getInstance($this->config);
        $pdo = $instance->getConnection();

        $errorMode = $pdo->getAttribute(PDO::ATTR_ERRMODE);
        $this->assertEquals(PDO::ERRMODE_EXCEPTION, $errorMode);
    }

    /**
     * Test that PDO is configured with correct fetch mode
     */
    public function testPDOFetchModeIsAssoc(): void
    {
        $instance = DatabaseConnection::getInstance($this->config);
        $pdo = $instance->getConnection();

        $fetchMode = $pdo->getAttribute(PDO::ATTR_DEFAULT_FETCH_MODE);
        $this->assertEquals(PDO::FETCH_ASSOC, $fetchMode);
    }

    /**
     * Test that PDO emulate prepares is disabled
     */
    public function testPDOEmulatePreparesIsDisabled(): void
    {
        $instance = DatabaseConnection::getInstance($this->config);
        $pdo = $instance->getConnection();

        $emulatePrepares = $pdo->getAttribute(PDO::ATTR_EMULATE_PREPARES);
        // PDO returns 0 (int) for false, so use loose comparison
        $this->assertFalse((bool)$emulatePrepares);
    }

    /**
     * Test beginTransaction starts a transaction
     */
    public function testBeginTransactionStartsTransaction(): void
    {
        $instance = DatabaseConnection::getInstance($this->config);
        
        $this->assertFalse($instance->inTransaction());
        
        $instance->beginTransaction();
        
        $this->assertTrue($instance->inTransaction());
        
        // Cleanup
        $instance->rollback();
    }

    /**
     * Test commit ends a transaction
     */
    public function testCommitEndsTransaction(): void
    {
        $instance = DatabaseConnection::getInstance($this->config);
        
        $instance->beginTransaction();
        $this->assertTrue($instance->inTransaction());
        
        $instance->commit();
        $this->assertFalse($instance->inTransaction());
    }

    /**
     * Test rollback ends a transaction
     */
    public function testRollbackEndsTransaction(): void
    {
        $instance = DatabaseConnection::getInstance($this->config);
        
        $instance->beginTransaction();
        $this->assertTrue($instance->inTransaction());
        
        $instance->rollback();
        $this->assertFalse($instance->inTransaction());
    }

    /**
     * Test that beginTransaction is idempotent (doesn't nest)
     */
    public function testBeginTransactionIsIdempotent(): void
    {
        $instance = DatabaseConnection::getInstance($this->config);
        
        $instance->beginTransaction();
        $instance->beginTransaction(); // Should not throw or create nested transaction
        
        $this->assertTrue($instance->inTransaction());
        
        // Cleanup
        $instance->rollback();
    }

    /**
     * Test that commit does nothing when not in transaction
     */
    public function testCommitDoesNothingWhenNotInTransaction(): void
    {
        $instance = DatabaseConnection::getInstance($this->config);
        
        $this->assertFalse($instance->inTransaction());
        
        // Should not throw
        $instance->commit();
        
        $this->assertFalse($instance->inTransaction());
    }

    /**
     * Test that rollback does nothing when not in transaction
     */
    public function testRollbackDoesNothingWhenNotInTransaction(): void
    {
        $instance = DatabaseConnection::getInstance($this->config);
        
        $this->assertFalse($instance->inTransaction());
        
        // Should not throw
        $instance->rollback();
        
        $this->assertFalse($instance->inTransaction());
    }

    /**
     * Test transaction with actual database operation
     */
    public function testTransactionWithDatabaseOperation(): void
    {
        $instance = DatabaseConnection::getInstance($this->config);
        $pdo = $instance->getConnection();

        // Begin transaction
        $instance->beginTransaction();

        try {
            // Insert a test order
            $stmt = $pdo->prepare(
                "INSERT INTO orders (delivery_location, order_value, status) 
                 VALUES (:location, :value, :status)"
            );
            $stmt->execute([
                'location' => 'Test Location',
                'value' => 100.00,
                'status' => 'NEW'
            ]);

            $orderId = $pdo->lastInsertId();

            // Rollback to clean up
            $instance->rollback();

            // Verify order was rolled back
            $stmt = $pdo->prepare("SELECT * FROM orders WHERE order_id = :id");
            $stmt->execute(['id' => $orderId]);
            $result = $stmt->fetch();

            $this->assertFalse($result, "Order should not exist after rollback");
        } catch (\Exception $e) {
            $instance->rollback();
            throw $e;
        }
    }

    /**
     * Test that connection can execute queries
     */
    public function testConnectionCanExecuteQueries(): void
    {
        $instance = DatabaseConnection::getInstance($this->config);
        $pdo = $instance->getConnection();

        // Simple query to verify connection works
        $stmt = $pdo->query("SELECT 1 as test");
        $result = $stmt->fetch();

        $this->assertEquals(1, $result['test']);
    }

    /**
     * Test connection with invalid credentials throws exception
     */
    public function testConnectionWithInvalidCredentialsThrowsException(): void
    {
        $this->expectException(\PDOException::class);
        $this->expectExceptionMessage("Database connection failed");

        $invalidConfig = $this->config;
        $invalidConfig['password'] = 'invalid_password_12345';

        DatabaseConnection::getInstance($invalidConfig);
    }

    /**
     * Test resetInstance clears the singleton
     */
    public function testResetInstanceClearsSingleton(): void
    {
        $instance1 = DatabaseConnection::getInstance($this->config);
        
        DatabaseConnection::resetInstance();
        
        $instance2 = DatabaseConnection::getInstance($this->config);
        
        $this->assertNotSame($instance1, $instance2);
    }
}
