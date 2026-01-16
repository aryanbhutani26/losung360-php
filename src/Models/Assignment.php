<?php

namespace BulkOrderAssignment\Models;

use DateTime;

class Assignment
{
    public int $assignment_id;
    public int $order_id;
    public int $agent_id;
    public DateTime $assignment_date;

    public ?string $agent_name = null;
    public ?string $delivery_location = null;
    public ?float $order_value = null;
}
