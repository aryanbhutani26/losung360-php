<?php

namespace BulkOrderAssignment\Engine;

use BulkOrderAssignment\Database\DatabaseConnection;
use BulkOrderAssignment\Repositories\OrderRepository;
use BulkOrderAssignment\Repositories\CourierRepository;
use BulkOrderAssignment\Repositories\AssignmentRepository;
use BulkOrderAssignment\Logging\AssignmentLogger;
use BulkOrderAssignment\Models\Order;
use BulkOrderAssignment\Models\Courier;
use BulkOrderAssignment\Models\Assignment;
use BulkOrderAssignment\Models\AssignmentResult;
use PDOException;

class AssignmentEngine
{
    private DatabaseConnection $db;
    private OrderRepository $orderRepo;
    private CourierRepository $courierRepo;
    private AssignmentRepository $assignmentRepo;
    private AssignmentLogger $logger;

    public function __construct(
        DatabaseConnection $db,
        OrderRepository $orderRepo,
        CourierRepository $courierRepo,
        AssignmentRepository $assignmentRepo,
        AssignmentLogger $logger
    ) {
        $this->db = $db;
        $this->orderRepo = $orderRepo;
        $this->courierRepo = $courierRepo;
        $this->assignmentRepo = $assignmentRepo;
        $this->logger = $logger;
    }

    // Retry with exponential backoff
    private function retryWithBackoff(callable $operation, int $maxRetries = 3)
    {
        $attempt = 0;
        $lastException = null;

        while ($attempt < $maxRetries) {
            try {
                return $operation();
            } catch (PDOException $e) {
                $lastException = $e;
                $attempt++;

                if ($attempt < $maxRetries) {
                    $backoffMs = 100 * pow(2, $attempt - 1);
                    usleep($backoffMs * 1000);
                    $this->logger->logRetry($attempt, $e->getMessage());
                }
            }
        }

        throw $lastException;
    }

    // Assign single order
    private function assignOrder(Order $order, array $couriers): ?Assignment
    {
        foreach ($couriers as $courier) {
            try {
                $this->db->beginTransaction();

                $lockedCourier = $this->courierRepo->lockForUpdate($courier->id);

                if ($lockedCourier === null) {
                    $this->db->rollback();
                    continue;
                }

                if (!$lockedCourier->hasAvailableCapacity()) {
                    $this->db->rollback();
                    continue;
                }

                if ($this->assignmentRepo->existsForOrder($order->order_id)) {
                    $this->db->rollback();
                    return null;
                }

                $assignmentId = $this->assignmentRepo->create($order->order_id, $courier->id);
                $this->orderRepo->updateStatus($order->order_id, 'ASSIGNED');
                $this->courierRepo->incrementAssignedCount($courier->id);
                $this->logger->logSuccess($order->order_id, $courier->id);
                $this->db->commit();

                $assignment = new Assignment();
                $assignment->assignment_id = $assignmentId;
                $assignment->order_id = $order->order_id;
                $assignment->agent_id = $courier->id;
                $assignment->agent_name = $courier->name;
                $assignment->assignment_date = new \DateTime();

                return $assignment;

            } catch (PDOException $e) {
                $this->db->rollback();
                $this->logger->logError(
                    "Assignment failed for order {$order->order_id} to courier {$courier->id}",
                    ['order_id' => $order->order_id, 'courier_id' => $courier->id, 'error' => $e->getMessage()]
                );
                continue;
            } catch (\RuntimeException $e) {
                $this->db->rollback();
                
                if (strpos($e->getMessage(), 'Assignment already exists') !== false) {
                    return null;
                }
                
                $this->logger->logError(
                    "Assignment failed for order {$order->order_id} to courier {$courier->id}",
                    ['order_id' => $order->order_id, 'courier_id' => $courier->id, 'error' => $e->getMessage()]
                );
                continue;
            }
        }

        return null;
    }

    // Bulk assignment algorithm
    public function bulkAssign(array $orderIds): AssignmentResult
    {
        $result = new AssignmentResult();
        $result->total_requested = count($orderIds);
        $result->successfully_assigned = 0;
        $result->failed = 0;
        $result->assignments = [];
        $result->failures = [];

        if (empty($orderIds)) {
            return $result;
        }

        $orders = $this->orderRepo->findByIds($orderIds);
        $assignableOrders = array_filter($orders, fn($order) => $order->isAssignable());

        $foundOrderIds = array_map(fn($order) => $order->order_id, $orders);
        $assignableOrderIds = array_map(fn($order) => $order->order_id, $assignableOrders);
        
        foreach ($orderIds as $orderId) {
            if (!in_array($orderId, $foundOrderIds)) {
                $result->failures[] = ['order_id' => $orderId, 'reason' => 'Order not found'];
                $result->failed++;
            } elseif (!in_array($orderId, $assignableOrderIds)) {
                $result->failures[] = ['order_id' => $orderId, 'reason' => 'Order is not assignable (status is not NEW or UNASSIGNED)'];
                $result->failed++;
            }
        }

        // Group by location
        $ordersByLocation = [];
        foreach ($assignableOrders as $order) {
            $location = $order->delivery_location;
            if (!isset($ordersByLocation[$location])) {
                $ordersByLocation[$location] = [];
            }
            $ordersByLocation[$location][] = $order;
        }

        foreach ($ordersByLocation as $location => $locationOrders) {
            $couriers = $this->courierRepo->findAvailable($location);

            if (empty($couriers)) {
                foreach ($locationOrders as $order) {
                    $result->failures[] = ['order_id' => $order->order_id, 'reason' => "No available courier for location: {$location}"];
                    $result->failed++;
                    $this->orderRepo->updateStatus($order->order_id, 'UNASSIGNED');
                    $this->logger->logFailure($order->order_id, "No available courier for location: {$location}");
                }
                continue;
            }

            foreach ($locationOrders as $order) {
                $assignment = null;
                
                try {
                    $assignment = $this->retryWithBackoff(fn() => $this->assignOrder($order, $couriers), 3);
                } catch (PDOException $e) {
                    $this->logger->logError("Failed to assign order after retries", ['order_id' => $order->order_id, 'error' => $e->getMessage()]);
                }

                if ($assignment !== null) {
                    $result->assignments[] = $assignment;
                    $result->successfully_assigned++;
                    $couriers = $this->courierRepo->findAvailable($location);
                } else {
                    $result->failures[] = ['order_id' => $order->order_id, 'reason' => 'No available courier with capacity'];
                    $result->failed++;
                    $this->orderRepo->updateStatus($order->order_id, 'UNASSIGNED');
                    $this->logger->logFailure($order->order_id, 'No available courier with capacity');
                }
            }
        }

        return $result;
    }
}
