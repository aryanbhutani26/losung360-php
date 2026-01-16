<?php
namespace BulkOrderAssignment\Repositories;

use BulkOrderAssignment\Database\DatabaseConnection;
use BulkOrderAssignment\Models\Courier;
use PDO;
use PDOException;
use DateTime;

class CourierRepository
{
        private DatabaseConnection $db;

        private PDO $pdo;

        public function __construct(DatabaseConnection $db)
    {
        $this->db = $db;
        $this->pdo = $db->getConnection();
    }

        public function findAvailable(?string $location = null): array
    {
        $sql = "SELECT id, name, serviceable_locations, daily_capacity, current_assigned_count, updated_at
                FROM couriers
                WHERE current_assigned_count < daily_capacity";

        if ($location !== null) {

            $sql .= " AND FIND_IN_SET(
                REPLACE(:location, ' ', ''),
                REPLACE(REPLACE(serviceable_locations, ' ', ''), ',', ',')
            ) > 0";
        }

        $sql .= " ORDER BY (daily_capacity - current_assigned_count) DESC";

        $stmt = $this->pdo->prepare($sql);

        if ($location !== null) {
            $stmt->bindValue(':location', $location, PDO::PARAM_STR);
        }

        $stmt->execute();

        $couriers = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $couriers[] = $this->mapRowToCourier($row);
        }

        return $couriers;
    }

        public function findById(int $courierId): ?Courier
    {
        $sql = "SELECT id, name, serviceable_locations, daily_capacity, current_assigned_count, updated_at
                FROM couriers
                WHERE id = :courier_id";

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':courier_id', $courierId, PDO::PARAM_INT);
        $stmt->execute();

        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row === false) {
            return null;
        }

        return $this->mapRowToCourier($row);
    }

        public function incrementAssignedCount(int $courierId): bool
    {

        $checkSql = "SELECT id, daily_capacity, current_assigned_count 
                     FROM couriers 
                     WHERE id = :courier_id";
        $checkStmt = $this->pdo->prepare($checkSql);
        $checkStmt->bindValue(':courier_id', $courierId, PDO::PARAM_INT);
        $checkStmt->execute();
        
        $courier = $checkStmt->fetch(PDO::FETCH_ASSOC);
        
        if ($courier === false) {
            return false; // Courier doesn't exist
        }

        if ($courier['current_assigned_count'] < 0) {
            throw new \RuntimeException(
                "Capacity invariant violation: Courier {$courierId} has negative assigned count " .
                "({$courier['current_assigned_count']})"
            );
        }

        if ($courier['current_assigned_count'] >= $courier['daily_capacity']) {
            throw new \RuntimeException(
                "Capacity invariant violation: Courier {$courierId} is at or exceeds capacity " .
                "(current: {$courier['current_assigned_count']}, daily: {$courier['daily_capacity']})"
            );
        }

        $sql = "UPDATE couriers 
                SET current_assigned_count = current_assigned_count + 1,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = :courier_id
                AND current_assigned_count < daily_capacity
                AND current_assigned_count >= 0";

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':courier_id', $courierId, PDO::PARAM_INT);
        $stmt->execute();

        if ($stmt->rowCount() === 0) {
            throw new \RuntimeException(
                "Capacity invariant violation: Failed to increment count for courier {$courierId}. " .
                "Capacity constraint may have been violated."
            );
        }

        return true;
    }

        public function decrementAssignedCount(int $courierId): bool
    {

        $checkSql = "SELECT id, current_assigned_count 
                     FROM couriers 
                     WHERE id = :courier_id";
        $checkStmt = $this->pdo->prepare($checkSql);
        $checkStmt->bindValue(':courier_id', $courierId, PDO::PARAM_INT);
        $checkStmt->execute();
        
        $courier = $checkStmt->fetch(PDO::FETCH_ASSOC);
        
        if ($courier === false) {
            return false; // Courier doesn't exist
        }

        if ($courier['current_assigned_count'] <= 0) {
            throw new \RuntimeException(
                "Capacity invariant violation: Cannot decrement courier {$courierId} " .
                "assigned count (current: {$courier['current_assigned_count']}). " .
                "Count would become negative."
            );
        }

        $sql = "UPDATE couriers 
                SET current_assigned_count = current_assigned_count - 1,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = :courier_id
                AND current_assigned_count > 0";

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':courier_id', $courierId, PDO::PARAM_INT);
        $stmt->execute();

        if ($stmt->rowCount() === 0) {
            throw new \RuntimeException(
                "Capacity invariant violation: Failed to decrement count for courier {$courierId}. " .
                "Count may have been zero or negative."
            );
        }

        return true;
    }

        public function lockForUpdate(int $courierId): ?Courier
    {
        if (!$this->db->inTransaction()) {
            throw new PDOException("lockForUpdate must be called within a transaction");
        }

        $sql = "SELECT id, name, serviceable_locations, daily_capacity, current_assigned_count, updated_at
                FROM couriers
                WHERE id = :courier_id
                FOR UPDATE";

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':courier_id', $courierId, PDO::PARAM_INT);
        $stmt->execute();

        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row === false) {
            return null;
        }

        return $this->mapRowToCourier($row);
    }

        private function mapRowToCourier(array $row): Courier
    {
        $courier = new Courier();
        $courier->id = (int) $row['id'];
        $courier->name = $row['name'];
        $courier->serviceable_locations = Courier::parseServiceableLocations($row['serviceable_locations']);
        $courier->daily_capacity = (int) $row['daily_capacity'];
        $courier->current_assigned_count = (int) $row['current_assigned_count'];
        $courier->updated_at = new DateTime($row['updated_at']);

        return $courier;
    }
}
