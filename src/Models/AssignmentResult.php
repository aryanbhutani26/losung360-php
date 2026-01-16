<?php

namespace BulkOrderAssignment\Models;

class AssignmentResult
{
    public int $total_requested;
    public int $successfully_assigned;
    public int $failed;
    public array $assignments; // Array of successful Assignment objects
    public array $failures;    // Array of ['order_id' => int, 'reason' => string]

        public function toArray(): array
    {
        return [
            'summary' => [
                'total_requested' => $this->total_requested,
                'successfully_assigned' => $this->successfully_assigned,
                'failed' => $this->failed
            ],
            'assignments' => array_map(fn($a) => [
                'order_id' => $a->order_id,
                'courier_id' => $a->agent_id,
                'courier_name' => $a->agent_name,
                'status' => 'assigned'
            ], $this->assignments),
            'failures' => $this->failures
        ];
    }
}
