<?php
namespace BulkOrderAssignment\Repositories;

use BulkOrderAssignment\Database\DatabaseConnection;
use BulkOrderAssignment\Models\Order;
use PDO;
use PDOException;
use DateTime;

class OrderRepository
{
        private DatabaseConnection $db;

        private PDO $pdo;

        public function __construct(DatabaseConnection $db)
    {
        $this->db = $db;
        $this->pdo = $db->getConnection();
    }

        public function findUnassigned(int $page = 1, int $limit = 100): array
    {

        $offset = ($page - 1) * $limit;

        $countSql = "SELECT COUNT(*) as total 
                     FROM orders 
                     WHERE status IN ('NEW', 'UNASSIGNED')";
        
        $countStmt = $this->pdo->prepare($countSql);
        $countStmt->execute();
        $total = (int) $countStmt->fetchColumn();

        $sql = "SELECT order_id, order_date, delivery_location, order_value, status, updated_at
                FROM orders
                WHERE status IN ('NEW', 'UNASSIGNED')
                ORDER BY order_date ASC
                LIMIT :limit OFFSET :offset";

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $orders = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $orders[] = $this->mapRowToOrder($row);
        }

        return [
            'data' => $orders,
            'total' => $total
        ];
    }

        public function findById(int $orderId): ?Order
    {
        $sql = "SELECT order_id, order_date, delivery_location, order_value, status, updated_at
                FROM orders
                WHERE order_id = :order_id";

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':order_id', $orderId, PDO::PARAM_INT);
        $stmt->execute();

        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row === false) {
            return null;
        }

        return $this->mapRowToOrder($row);
    }

        public function findByIds(array $orderIds): array
    {
        if (empty($orderIds)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($orderIds), '?'));

        $sql = "SELECT order_id, order_date, delivery_location, order_value, status, updated_at
                FROM orders
                WHERE order_id IN ($placeholders)";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($orderIds);

        $orders = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $orders[] = $this->mapRowToOrder($row);
        }

        return $orders;
    }

        public function updateStatus(int $orderId, string $status): bool
    {

        $validStatuses = ['NEW', 'ASSIGNED', 'UNASSIGNED'];
        if (!in_array($status, $validStatuses)) {
            throw new \InvalidArgumentException(
                "Invalid status: $status. Must be one of: " . implode(', ', $validStatuses)
            );
        }

        $checkSql = "SELECT order_id FROM orders WHERE order_id = :order_id";
        $checkStmt = $this->pdo->prepare($checkSql);
        $checkStmt->bindValue(':order_id', $orderId, PDO::PARAM_INT);
        $checkStmt->execute();
        
        if ($checkStmt->fetch() === false) {
            return false; // Order doesn't exist
        }

        $sql = "UPDATE orders 
                SET status = :status, 
                    updated_at = CURRENT_TIMESTAMP
                WHERE order_id = :order_id";

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':status', $status, PDO::PARAM_STR);
        $stmt->bindValue(':order_id', $orderId, PDO::PARAM_INT);
        $stmt->execute();

        return true;
    }

        private function mapRowToOrder(array $row): Order
    {
        $order = new Order();
        $order->order_id = (int) $row['order_id'];
        $order->order_date = new DateTime($row['order_date']);
        $order->delivery_location = $row['delivery_location'];
        $order->order_value = (float) $row['order_value'];
        $order->status = $row['status'];
        $order->updated_at = new DateTime($row['updated_at']);

        return $order;
    }
}
