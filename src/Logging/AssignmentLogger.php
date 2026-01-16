<?php

namespace BulkOrderAssignment\Logging;

use PDO;
use PDOException;

class AssignmentLogger
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

        public function logSuccess(int $orderId, int $courierId): void
    {
        $this->writeLog(
            $orderId,
            $courierId,
            'ASSIGN',
            'SUCCESS',
            null
        );
    }

        public function logFailure(int $orderId, string $reason): void
    {
        $this->writeLog(
            $orderId,
            null,
            'ASSIGN',
            'FAILED',
            $reason
        );
    }

        public function logError(string $message, array $context = []): void
    {
        $orderId = $context['order_id'] ?? null;
        $courierId = $context['courier_id'] ?? null;
        $operation = $context['operation'] ?? 'ERROR';
        
        $errorMessage = $message;
        if (!empty($context)) {
            $errorMessage .= ' | Context: ' . json_encode($context);
        }
        
        $this->writeLog(
            $orderId,
            $courierId,
            $operation,
            'ERROR',
            $errorMessage
        );
    }

        public function logRetry(int $attempt, string $errorMessage): void
    {
        $this->writeLog(
            null,
            null,
            'RETRY',
            "ATTEMPT_{$attempt}",
            $errorMessage
        );
    }

        private function writeLog(
        ?int $orderId,
        ?int $courierId,
        string $operation,
        string $status,
        ?string $errorMessage
    ): void {
        try {
            $sql = "INSERT INTO assignment_logs 
                    (order_id, courier_id, operation, status, error_message) 
                    VALUES (:order_id, :courier_id, :operation, :status, :error_message)";
            
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([
                ':order_id' => $orderId,
                ':courier_id' => $courierId,
                ':operation' => $operation,
                ':status' => $status,
                ':error_message' => $errorMessage
            ]);
        } catch (PDOException $e) {

            error_log("Failed to write to assignment_logs: " . $e->getMessage());
        }
    }
}
