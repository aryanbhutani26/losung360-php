<?php
namespace BulkOrderAssignment\Database;

use PDO;
use PDOException;

class DatabaseConnection
{
        private static ?DatabaseConnection $instance = null;

        private ?PDO $pdo = null;

        private array $config;

        private function __construct(array $config)
    {
        $this->config = $config;
        $this->connect();
    }

        private function __clone()
    {
    }

        public function __wakeup()
    {
        throw new \Exception("Cannot unserialize singleton");
    }

        public static function getInstance(?array $config = null): DatabaseConnection
    {
        if (self::$instance === null) {
            if ($config === null) {
                throw new \InvalidArgumentException(
                    "Configuration must be provided on first getInstance() call"
                );
            }
            self::$instance = new self($config);
        }

        return self::$instance;
    }

        public function getConnection(): PDO
    {
        return $this->pdo;
    }

        private function connect(): void
    {
        $dsn = sprintf(
            "mysql:host=%s;port=%s;dbname=%s;charset=%s",
            $this->config['host'],
            $this->config['port'],
            $this->config['database'],
            $this->config['charset']
        );

        try {
            $this->pdo = new PDO(
                $dsn,
                $this->config['username'],
                $this->config['password'],
                $this->config['options']
            );
        } catch (PDOException $e) {
            throw new PDOException(
                "Database connection failed: " . $e->getMessage(),
                (int) $e->getCode(),
                $e
            );
        }
    }

        public function beginTransaction(): void
    {
        if (!$this->pdo->inTransaction()) {
            $this->pdo->beginTransaction();
        }
    }

        public function commit(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->commit();
        }
    }

        public function rollback(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }

        public function inTransaction(): bool
    {
        return $this->pdo->inTransaction();
    }

        public static function resetInstance(): void
    {
        self::$instance = null;
    }
}
