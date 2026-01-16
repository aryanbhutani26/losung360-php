<?php
namespace BulkOrderAssignment\Api\Controllers;

use BulkOrderAssignment\Api\ApiResponse;

class AssignmentController extends BaseController
{
        public function bulkAssign(): void
    {
        try {

            $body = $this->getJsonBody();

            if (!isset($body['order_ids'])) {
                ApiResponse::validationError(
                    'Invalid request body',
                    [['field' => 'order_ids', 'message' => 'order_ids array is required']]
                );
            }

            if (!is_array($body['order_ids'])) {
                ApiResponse::validationError(
                    'Invalid request body',
                    [['field' => 'order_ids', 'message' => 'order_ids must be an array']]
                );
            }

            if (empty($body['order_ids'])) {
                ApiResponse::validationError(
                    'Invalid request body',
                    [['field' => 'order_ids', 'message' => 'order_ids array cannot be empty']]
                );
            }

            foreach ($body['order_ids'] as $orderId) {
                if (!is_int($orderId) && !is_numeric($orderId)) {
                    ApiResponse::validationError(
                        'Invalid request body',
                        [['field' => 'order_ids', 'message' => 'All order_ids must be integers']]
                    );
                }
            }

            $orderIds = array_map('intval', $body['order_ids']);

            $result = $this->engine->bulkAssign($orderIds);

            $responseData = $result->toArray();

            ApiResponse::success($responseData);
            
        } catch (\RuntimeException $e) {

            ApiResponse::serverError(
                'Unable to process bulk assignment',
                ['message' => $e->getMessage()]
            );
        } catch (\Exception $e) {

            $this->handleException($e);
        }
    }

        public function getAssignments(): void
    {
        try {

            $date = $this->getQueryParam('date');
            $orderId = $this->getQueryParam('order_id');
            $courierId = $this->getQueryParam('courier_id');
            $page = $this->getQueryParam('page');
            $limit = $this->getQueryParam('limit');

            $orderId = $orderId !== null ? (int) $orderId : null;
            $courierId = $courierId !== null ? (int) $courierId : null;
            $page = $page !== null ? (int) $page : null;
            $limit = $limit !== null ? (int) $limit : null;

            if ($date !== null) {
                $dateTime = \DateTime::createFromFormat('Y-m-d', $date);
                if (!$dateTime || $dateTime->format('Y-m-d') !== $date) {
                    ApiResponse::validationError(
                        'Invalid date format',
                        [['field' => 'date', 'message' => 'Date must be in format YYYY-MM-DD']]
                    );
                }
            }

            $pagination = $this->validatePagination($page, $limit, 1000);

            $filters = [];
            if ($date !== null) {
                $filters['date'] = $date;
            }
            if ($orderId !== null) {
                $filters['order_id'] = $orderId;
            }
            if ($courierId !== null) {
                $filters['courier_id'] = $courierId;
            }

            $result = $this->assignmentRepo->findByFilters(
                $filters,
                $pagination['page'],
                $pagination['limit']
            );

            $assignments = array_map(function($assignment) {
                return [
                    'assignment_id' => $assignment->assignment_id,
                    'order_id' => $assignment->order_id,
                    'agent_id' => $assignment->agent_id,
                    'agent_name' => $assignment->agent_name,
                    'assignment_date' => $assignment->assignment_date->format('Y-m-d H:i:s'),
                    'order_value' => $assignment->order_value,
                    'delivery_location' => $assignment->delivery_location
                ];
            }, $result['data']);

            ApiResponse::success([
                'data' => $assignments,
                'pagination' => [
                    'page' => $pagination['page'],
                    'limit' => $pagination['limit'],
                    'total' => $result['total']
                ]
            ]);
            
        } catch (\Exception $e) {
            $this->handleException($e);
        }
    }
}
