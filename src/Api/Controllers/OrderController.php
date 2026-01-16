<?php
namespace BulkOrderAssignment\Api\Controllers;

use BulkOrderAssignment\Api\ApiResponse;

class OrderController extends BaseController
{
        public function getUnassigned(): void
    {
        try {

            $page = $this->getQueryParam('page');
            $limit = $this->getQueryParam('limit');

            $page = $page !== null ? (int) $page : null;
            $limit = $limit !== null ? (int) $limit : null;

            $pagination = $this->validatePagination($page, $limit);

            $result = $this->orderRepo->findUnassigned(
                $pagination['page'],
                $pagination['limit']
            );

            $orders = array_map(function($order) {
                return [
                    'order_id' => $order->order_id,
                    'order_date' => $order->order_date->format('Y-m-d H:i:s'),
                    'delivery_location' => $order->delivery_location,
                    'order_value' => $order->order_value,
                    'status' => $order->status
                ];
            }, $result['data']);

            ApiResponse::success([
                'data' => $orders,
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
