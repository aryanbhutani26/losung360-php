<?php

namespace BulkOrderAssignment\Models;

use DateTime;

class Courier
{
    public int $id;
    public string $name;
    public array $serviceable_locations; // Parsed from comma-separated TEXT field
    public int $daily_capacity;
    public int $current_assigned_count;
    public DateTime $updated_at;

        public function hasAvailableCapacity(): bool
    {
        return $this->current_assigned_count < $this->daily_capacity;
    }

        public function getAvailableCapacity(): int
    {
        return max(0, $this->daily_capacity - $this->current_assigned_count);
    }

        public function servicesLocation(string $location): bool
    {
        return in_array($location, $this->serviceable_locations);
    }

        public function validate(): array
    {
        $errors = [];
        
        if ($this->daily_capacity <= 0) {
            $errors[] = "Daily capacity must be positive";
        }
        
        if (empty($this->serviceable_locations)) {
            $errors[] = "At least one serviceable location required";
        }
        
        if ($this->current_assigned_count < 0) {
            $errors[] = "Assigned count cannot be negative";
        }
        
        return $errors;
    }

        public static function parseServiceableLocations(string $locationsString): array
    {
        if (empty($locationsString)) {
            return [];
        }
        
        $locations = explode(',', $locationsString);

        return array_map(function($loc) {
            return str_replace(' ', '', trim($loc));
        }, $locations);
    }
}
