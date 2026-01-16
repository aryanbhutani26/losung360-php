<?php
namespace BulkOrderAssignment\Api;

use BulkOrderAssignment\Api\Controllers\OrderController;
use BulkOrderAssignment\Api\Controllers\CourierController;
use BulkOrderAssignment\Api\Controllers\AssignmentController;

class Router
{
    private string $method;
    private string $path;
    
        public function __construct()
    {
        $this->method = $_SERVER['REQUEST_METHOD'];
        $requestUri = $_SERVER['REQUEST_URI'];
        $path = parse_url($requestUri, PHP_URL_PATH);
        
        // Remove base path (e.g., /Asssignment/api)
        $scriptName = dirname($_SERVER['SCRIPT_NAME']);
        if ($scriptName !== '/') {
            $path = str_replace($scriptName, '', $path);
        }
        
        // Remove /api prefix if present
        $path = preg_replace('#^/api#', '', $path);
        
        // Remove trailing slash
        $this->path = rtrim($path, '/');
        
        // If path is empty, set to /
        if (empty($this->path)) {
            $this->path = '/';
        }
    }
    
        public function route(): void
    {

        $routes = [
            'GET' => [
                '/orders/unassigned' => [OrderController::class, 'getUnassigned'],
                '/couriers/available' => [CourierController::class, 'getAvailable'],
                '/assignments' => [AssignmentController::class, 'getAssignments'],
            ],
            'POST' => [
                '/assignments/bulk' => [AssignmentController::class, 'bulkAssign'],
            ],
        ];

        if (!isset($routes[$this->method])) {
            ApiResponse::error(
                'MethodNotAllowed',
                "Method {$this->method} is not allowed",
                [],
                405
            );
        }

        if (!isset($routes[$this->method][$this->path])) {
            ApiResponse::notFound("Endpoint not found: {$this->method} {$this->path}");
        }

        [$controllerClass, $method] = $routes[$this->method][$this->path];

        $controller = new $controllerClass();
        $controller->$method();
    }
}
