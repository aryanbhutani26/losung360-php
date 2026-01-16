<?php

namespace BulkOrderAssignment\Models;

use DateTime;

class Order
{
    public int $order_id;
    public DateTime $order_date;
    public string $delivery_location;
    public float $order_value;
    public string $status; // 'NEW', 'ASSIGNED', 'UNASSIGNED'
    public DateTime $updated_at;

        public function isAssignable(): bool
    {
        return in_array($this->status, ['NEW', 'UNASSIGNED']);
    }

        public function validate(): array
    {
        $errors = [];
        
        if (empty($this->delivery_location)) {
            $errors[] = "Delivery location is required";
        }
        
        if ($this->order_value <= 0) {
            $errors[] = "Order value must be positive";
        }
        
        return $errors;
    }
}
