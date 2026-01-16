<?php
namespace BulkOrderAssignment\Api;

class ApiResponse
{
        public static function success($data, int $statusCode = 200): void
    {
        http_response_code($statusCode);
        
        $response = [
            'success' => true
        ];

        if (is_array($data)) {
            $response = array_merge($response, $data);
        } else {
            $response['data'] = $data;
        }
        
        echo json_encode($response, JSON_PRETTY_PRINT);
        exit;
    }
    
        public static function error(
        string $error,
        string $message,
        array $details = [],
        int $statusCode = 400
    ): void {
        http_response_code($statusCode);
        
        $response = [
            'success' => false,
            'error' => $error,
            'message' => $message
        ];
        
        if (!empty($details)) {
            $response['details'] = $details;
        }
        
        echo json_encode($response, JSON_PRETTY_PRINT);
        exit;
    }
    
        public static function validationError(string $message, array $details = []): void
    {
        self::error('ValidationError', $message, $details, 400);
    }
    
        public static function serverError(string $message, array $details = []): void
    {
        self::error('InternalServerError', $message, $details, 500);
    }
    
        public static function notFound(string $message = 'Resource not found'): void
    {
        self::error('NotFound', $message, [], 404);
    }
}
