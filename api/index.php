<?php
/**
 * REST API Entry Point
 * 
 * Main router for the Bulk Order Assignment System REST API.
 * Handles routing, request parsing, and response formatting.
 * 
 * Requirements:
 * - 8.7: Return appropriate HTTP status codes and error details
 * - 8.8: Return HTTP 200 on success
 */

// Enable error reporting for development
error_reporting(E_ALL);
ini_set('display_errors', '1'); // Display errors for debugging
ini_set('log_errors', '1');

// Set content type to JSON
header('Content-Type: application/json');

// Set CORS headers (if needed)
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Handle preflight OPTIONS request
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// Load autoloader
require_once __DIR__ . '/../vendor/autoload.php';

// Load environment variables manually (without Dotenv)
if (file_exists(__DIR__ . '/../.env')) {
    $lines = file(__DIR__ . '/../.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (strpos(trim($line), '#') === 0) continue;
        if (strpos($line, '=') !== false) {
            list($key, $value) = explode('=', $line, 2);
            $key = trim($key);
            $value = trim($value);
            if (!array_key_exists($key, $_ENV)) {
                $_ENV[$key] = $value;
                putenv("$key=$value");
            }
        }
    }
}

// Import required classes
use BulkOrderAssignment\Api\Router;
use BulkOrderAssignment\Api\ApiResponse;

try {
    // Create router instance
    $router = new Router();
    
    // Route the request
    $router->route();
    
} catch (Exception $e) {
    // Handle unexpected errors
    ApiResponse::error(
        'InternalServerError',
        'An unexpected error occurred',
        ['message' => $e->getMessage()],
        500
    );
}
