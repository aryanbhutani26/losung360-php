<?php
namespace BulkOrderAssignment\Repositories;

use BulkOrderAssignment\Database\DatabaseConnection;
use BulkOrderAssignment\Models\Assignment;
use PDO;
use PDOException;
use DateTime;

class AssignmentRepository
{
        private DatabaseConnection $db;

        private PDO $pdo;

        public function __construct(DatabaseConnection $db)
    {
        $this->db = $db;
        $this->pdo = $db->getConnection();
    }

        public function create(int $orderId, int $courierId): int
    {

        if ($this->existsForOrder($orderId)) {
            throw new \RuntimeException("Assignment already exists for order_id: $orderId");
        }

        $sql = "INSERT INTO order_assignments (order_id, agent_id, assignment_date)
                VALUES (:order_id, :agent_id, CURRENT_TIMESTAMP)";

        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->bindValue(':order_id', $orderId, PDO::PARAM_INT);
            $stmt->bindValue(':agent_id', $courierId, PDO::PARAM_INT);
            $stmt->execute();

            return (int) $this->pdo->lastInsertId();
        } catch (PDOException $e) {

            if ($e->getCode() === '23000' || strpos($e->getMessage(), 'Duplicate entry') !== false) {
                throw new \RuntimeException("Assignment already exists for order_id: $orderId", 0, $e);
            }

            throw $e;
        }
    }

        public function findByFilters(array $filters = [], int $page = 1, int $limit = 50): array
    {

        $offset = ($page - 1) * $limit;

        $whereClauses = [];
        $params = [];

        if (isset($filters['date'])) {
            $whereClauses[] = "DATE(oa.assignment_date) = :date";
            $params[':date'] = $filters['date'];
        }

        if (isset($filters['order_id'])) {
            $whereClauses[] = "oa.order_id = :order_id";
            $params[':order_id'] = (int) $filters['order_id'];
        }

        if (isset($filters['courier_id'])) {
            $whereClauses[] = "oa.agent_id = :courier_id";
            $params[':courier_id'] = (int) $filters['courier_id'];
        }

        $whereClause = !empty($whereClauses) ? 'WHERE ' . implode(' AND ', $whereClauses) : '';

        $countSql = "SELECT COUNT(*) as total 
                     FROM order_assignments oa
                     $whereClause";
        
        $countStmt = $this->pdo->prepare($countSql);
        foreach ($params as $key => $value) {
            $countStmt->bindValue($key, $value);
        }
        $countStmt->execute();
        $total = (int) $countStmt->fetchColumn();

        $sql = "SELECT 
                    oa.assignment_id,
                    oa.order_id,
                    oa.agent_id,
                    oa.assignment_date,
                    c.name as agent_name,
                    o.delivery_location,
                    o.order_value
                FROM order_assignments oa
                LEFT JOIN couriers c ON oa.agent_id = c.id
                LEFT JOIN orders o ON oa.order_id = o.order_id
                $whereClause
                ORDER BY oa.assignment_date DESC
                LIMIT :limit OFFSET :offset";

        $stmt = $this->pdo->prepare($sql);

        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }

        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        
        $stmt->execute();

        $assignments = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $assignments[] = $this->mapRowToAssignment($row);
        }

        return [
            'data' => $assignments,
            'total' => $total
        ];
    }

        public function existsForOrder(int $orderId): bool
    {
        $sql = "SELECT COUNT(*) as count
                FROM order_assignments
                WHERE order_id = :order_id";

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':order_id', $orderId, PDO::PARAM_INT);
        $stmt->execute();

        $count = (int) $stmt->fetchColumn();

        return $count > 0;
    }

        private function mapRowToAssignment(array $row): Assignment
    {
        $assignment = new Assignment();
        $assignment->assignment_id = (int) $row['assignment_id'];
        $assignment->order_id = (int) $row['order_id'];
        $assignment->agent_id = (int) $row['agent_id'];
        $assignment->assignment_date = new DateTime($row['assignment_date']);

        if (isset($row['agent_name'])) {
            $assignment->agent_name = $row['agent_name'];
        }
        if (isset($row['delivery_location'])) {
            $assignment->delivery_location = $row['delivery_location'];
        }
        if (isset($row['order_value'])) {
            $assignment->order_value = (float) $row['order_value'];
        }

        return $assignment;
    }
}
