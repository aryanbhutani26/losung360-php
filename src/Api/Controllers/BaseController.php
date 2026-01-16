<?php
namespace BulkOrderAssignment\Api\Controllers;

use BulkOrderAssignment\Database\DatabaseConnection;
use BulkOrderAssignment\Repositories\OrderRepository;
use BulkOrderAssignment\Repositories\CourierRepository;
use BulkOrderAssignment\Repositories\AssignmentRepository;
use BulkOrderAssignment\Engine\AssignmentEngine;
use BulkOrderAssignment\Logging\AssignmentLogger;
use BulkOrderAssignment\Api\ApiResponse;

abstract class BaseController
{
    protected DatabaseConnection $db;
    protected OrderRepository $orderRepo;
    protected CourierRepository $courierRepo;
    protected AssignmentRepository $assignmentRepo;
    protected AssignmentEngine $engine;
    protected AssignmentLogger $logger;
    
        public function __construct()
    {
        // Load database configuration
        $config = require __DIR__ . '/../../../config/database.php';
        
        // Initialize database connection
        $this->db = DatabaseConnection::getInstance($config);
        
        $this->orderRepo = new OrderRepository($this->db);
        $this->courierRepo = new CourierRepository($this->db);
        $this->assignmentRepo = new AssignmentRepository($this->db);
        
        $this->logger = new AssignmentLogger($this->db->getConnection());
        
        $this->engine = new AssignmentEngine(
            $this->db,
            $this->orderRepo,
            $this->courierRepo,
            $this->assignmentRepo,
            $this->logger
        );
    }
    
        protected function getQueryParam(string $name, $default = null)
    {
        return $_GET[$name] ?? $default;
    }
    
        protected function getJsonBody(): array
    {
        $body = file_get_contents('php://input');
        
        if (empty($body)) {
            return [];
        }
        
        $data = json_decode($body, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new \RuntimeException('Invalid JSON: ' . json_last_error_msg());
        }
        
        return $data ?? [];
    }
    
        protected function validatePagination(
        ?int $page,
        ?int $limit,
        int $maxLimit = 1000
    ): array {

        $page = $page ?? 1;
        $limit = $limit ?? 100;

        if ($page < 1) {
            ApiResponse::validationError(
                'Invalid pagination parameters',
                [['field' => 'page', 'message' => 'Page must be greater than 0']]
            );
        }

        if ($limit < 1) {
            ApiResponse::validationError(
                'Invalid pagination parameters',
                [['field' => 'limit', 'message' => 'Limit must be greater than 0']]
            );
        }
        
        if ($limit > $maxLimit) {
            ApiResponse::validationError(
                'Invalid pagination parameters',
                [['field' => 'limit', 'message' => "Limit cannot exceed {$maxLimit}"]]
            );
        }
        
        return ['page' => $page, 'limit' => $limit];
    }
    
        protected function handleException(\Exception $e): void
    {

        error_log("API Error: " . $e->getMessage());
        error_log("Stack trace: " . $e->getTraceAsString());

        if ($e instanceof \InvalidArgumentException) {
            ApiResponse::validationError($e->getMessage());
        } elseif ($e instanceof \RuntimeException) {
            ApiResponse::serverError($e->getMessage());
        } else {
            ApiResponse::serverError(
                'An unexpected error occurred',
                ['message' => $e->getMessage()]
            );
        }
    }
}
