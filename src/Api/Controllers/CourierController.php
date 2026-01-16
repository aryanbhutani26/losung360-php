<?php
namespace BulkOrderAssignment\Api\Controllers;

use BulkOrderAssignment\Api\ApiResponse;

class CourierController extends BaseController
{
        public function getAvailable(): void
    {
        try {

            $location = $this->getQueryParam('location');

            $couriers = $this->courierRepo->findAvailable($location);

            $formattedCouriers = array_map(function($courier) {
                return [
                    'id' => $courier->id,
                    'name' => $courier->name,
                    'serviceable_locations' => $courier->serviceable_locations,
                    'daily_capacity' => $courier->daily_capacity,
                    'current_assigned_count' => $courier->current_assigned_count,
                    'available_capacity' => $courier->getAvailableCapacity()
                ];
            }, $couriers);

            ApiResponse::success([
                'data' => $formattedCouriers
            ]);
            
        } catch (\Exception $e) {
            $this->handleException($e);
        }
    }
}
