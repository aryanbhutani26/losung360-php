<?php

namespace BulkOrderAssignment\Tests\Models;

use BulkOrderAssignment\Models\Courier;
use DateTime;
use Eris\Generator;
use Eris\TestTrait;
use PHPUnit\Framework\TestCase;

/**
 * Property-based tests for Courier model validation
 * 
 * Uses Eris library for property-based testing with minimum 100 iterations.
 * 
 * @group Feature: bulk-order-assignment
 */
class CourierPropertyTest extends TestCase
{
    use TestTrait;

    /**
     * Property 29: Courier capacity validation
     * 
     * For any Courier, if daily_capacity is less than or equal to 0,
     * the validation should fail with an appropriate error message.
     * 
     * **Validates: Requirements 14.3**
     * 
     * @test
     * @group Property 29: Courier capacity validation
     */
    public function test_property_29_courier_capacity_validation(): void
    {
        $this->forAll(
            Generator\choose(-1000, 0), // Generate non-positive integer values
            Generator\elements(['Downtown', 'Midtown', 'Uptown', 'Suburb']), // Valid locations
            Generator\choose(0, 100) // Valid current assigned count
        )
        ->withMaxSize(100)
        ->then(function ($invalidCapacity, $location, $assignedCount) {
            $courier = new Courier();
            $courier->id = 1;
            $courier->name = 'Test Courier';
            $courier->serviceable_locations = [$location];
            $courier->daily_capacity = $invalidCapacity;
            $courier->current_assigned_count = $assignedCount;
            $courier->updated_at = new DateTime();

            $errors = $courier->validate();

            // Property: validation must fail for non-positive daily capacity
            $this->assertNotEmpty(
                $errors,
                "Courier validation should fail for daily_capacity = {$invalidCapacity}"
            );
            
            // Property: error message must mention daily capacity
            $hasCapacityError = false;
            foreach ($errors as $error) {
                if (stripos($error, 'daily capacity') !== false || 
                    stripos($error, 'capacity') !== false ||
                    stripos($error, 'positive') !== false) {
                    $hasCapacityError = true;
                    break;
                }
            }
            
            $this->assertTrue(
                $hasCapacityError,
                "Error messages should mention daily capacity issue. Got: " . implode(', ', $errors)
            );
        });
    }

    /**
     * Property 30: Serviceable locations validation
     * 
     * For any Courier, if serviceable_locations is empty,
     * the validation should fail with an appropriate error message.
     * 
     * **Validates: Requirements 14.4**
     * 
     * @test
     * @group Property 30: Serviceable locations validation
     */
    public function test_property_30_serviceable_locations_validation(): void
    {
        $this->forAll(
            Generator\choose(1, 100), // Valid positive capacity
            Generator\choose(0, 50) // Valid current assigned count
        )
        ->withMaxSize(100)
        ->then(function ($validCapacity, $assignedCount) {
            $courier = new Courier();
            $courier->id = 1;
            $courier->name = 'Test Courier';
            $courier->serviceable_locations = []; // Empty locations array
            $courier->daily_capacity = $validCapacity;
            $courier->current_assigned_count = min($assignedCount, $validCapacity); // Ensure valid
            $courier->updated_at = new DateTime();

            $errors = $courier->validate();

            // Property: validation must fail for empty serviceable locations
            $this->assertNotEmpty(
                $errors,
                "Courier validation should fail for empty serviceable_locations"
            );
            
            // Property: error message must mention serviceable locations
            $hasLocationError = false;
            foreach ($errors as $error) {
                if (stripos($error, 'serviceable location') !== false || 
                    stripos($error, 'location') !== false) {
                    $hasLocationError = true;
                    break;
                }
            }
            
            $this->assertTrue(
                $hasLocationError,
                "Error messages should mention serviceable location issue. Got: " . implode(', ', $errors)
            );
        });
    }

    /**
     * Property: Valid couriers pass validation
     * 
     * For any Courier with positive daily_capacity, non-empty serviceable_locations,
     * and non-negative current_assigned_count, the validation should pass.
     * 
     * This is the inverse property that ensures validation doesn't reject valid data.
     * 
     * @test
     * @group Property: Valid courier acceptance
     */
    public function test_property_valid_couriers_pass_validation(): void
    {
        $this->forAll(
            Generator\choose(1, 100), // Positive capacity
            Generator\choose(1, 5), // Number of locations (1-5)
            Generator\choose(0, 50) // Current assigned count
        )
        ->withMaxSize(100)
        ->then(function ($validCapacity, $numLocations, $assignedCount) {
            // Generate multiple locations
            $allLocations = ['Downtown', 'Midtown', 'Uptown', 'Suburb', 'City Center', 'North District'];
            $serviceableLocations = array_slice($allLocations, 0, $numLocations);
            
            // Ensure assigned count doesn't exceed capacity
            $assignedCount = min($assignedCount, $validCapacity);
            
            $courier = new Courier();
            $courier->id = 1;
            $courier->name = 'Test Courier';
            $courier->serviceable_locations = $serviceableLocations;
            $courier->daily_capacity = $validCapacity;
            $courier->current_assigned_count = $assignedCount;
            $courier->updated_at = new DateTime();

            $errors = $courier->validate();

            // Property: validation must pass for valid data
            $this->assertEmpty(
                $errors,
                "Courier validation should pass for valid data (capacity={$validCapacity}, locations=" . 
                count($serviceableLocations) . ", assigned={$assignedCount}). Got errors: " . implode(', ', $errors)
            );
        });
    }

    /**
     * Property: Negative assigned count fails validation
     * 
     * For any Courier with negative current_assigned_count,
     * the validation should fail.
     * 
     * **Validates: Requirements 2.5, 12.4**
     * 
     * @test
     * @group Property: Negative assigned count validation
     */
    public function test_property_negative_assigned_count_validation(): void
    {
        $this->forAll(
            Generator\choose(-1000, -1), // Negative assigned counts
            Generator\choose(1, 100), // Valid positive capacity
            Generator\elements(['Downtown', 'Midtown', 'Uptown'])
        )
        ->withMaxSize(100)
        ->then(function ($negativeCount, $validCapacity, $location) {
            $courier = new Courier();
            $courier->id = 1;
            $courier->name = 'Test Courier';
            $courier->serviceable_locations = [$location];
            $courier->daily_capacity = $validCapacity;
            $courier->current_assigned_count = $negativeCount;
            $courier->updated_at = new DateTime();

            $errors = $courier->validate();

            // Property: validation must fail for negative assigned count
            $this->assertNotEmpty(
                $errors,
                "Courier validation should fail for negative current_assigned_count = {$negativeCount}"
            );
            
            // Property: error message must mention assigned count
            $hasAssignedCountError = false;
            foreach ($errors as $error) {
                if (stripos($error, 'assigned count') !== false || 
                    stripos($error, 'negative') !== false ||
                    stripos($error, 'cannot be negative') !== false) {
                    $hasAssignedCountError = true;
                    break;
                }
            }
            
            $this->assertTrue(
                $hasAssignedCountError,
                "Error messages should mention assigned count issue. Got: " . implode(', ', $errors)
            );
        });
    }

    /**
     * Property: Validation is deterministic
     * 
     * For any Courier, calling validate() multiple times should return the same result.
     * 
     * @test
     * @group Property: Validation determinism
     */
    public function test_property_validation_is_deterministic(): void
    {
        $this->forAll(
            Generator\choose(-10, 100), // Mix of valid and invalid capacity
            Generator\oneOf(
                Generator\elements([['Downtown'], ['Midtown', 'Uptown']]),
                Generator\constant([]) // Mix valid and invalid locations
            ),
            Generator\choose(-5, 50) // Mix of valid and invalid assigned counts
        )
        ->withMaxSize(100)
        ->then(function ($capacity, $locations, $assignedCount) {
            $courier = new Courier();
            $courier->id = 1;
            $courier->name = 'Test Courier';
            $courier->serviceable_locations = $locations;
            $courier->daily_capacity = $capacity;
            $courier->current_assigned_count = $assignedCount;
            $courier->updated_at = new DateTime();

            // Call validate multiple times
            $errors1 = $courier->validate();
            $errors2 = $courier->validate();
            $errors3 = $courier->validate();

            // Property: results should be identical
            $this->assertEquals(
                $errors1,
                $errors2,
                "Validation should be deterministic - first and second calls should match"
            );
            
            $this->assertEquals(
                $errors2,
                $errors3,
                "Validation should be deterministic - second and third calls should match"
            );
        });
    }

    /**
     * Property: Multiple validation errors are reported
     * 
     * For any Courier with multiple validation issues,
     * all issues should be reported in the errors array.
     * 
     * @test
     * @group Property: Multiple validation errors
     */
    public function test_property_multiple_validation_errors_reported(): void
    {
        $this->forAll(
            Generator\choose(-100, 0), // Invalid capacity
            Generator\choose(-50, -1) // Invalid assigned count
        )
        ->withMaxSize(100)
        ->then(function ($invalidCapacity, $invalidAssignedCount) {
            $courier = new Courier();
            $courier->id = 1;
            $courier->name = 'Test Courier';
            $courier->serviceable_locations = []; // Invalid: empty
            $courier->daily_capacity = $invalidCapacity; // Invalid: non-positive
            $courier->current_assigned_count = $invalidAssignedCount; // Invalid: negative
            $courier->updated_at = new DateTime();

            $errors = $courier->validate();

            // Property: should have multiple errors (at least 2, possibly 3)
            $this->assertGreaterThanOrEqual(
                2,
                count($errors),
                "Courier with multiple validation issues should report multiple errors. Got: " . implode(', ', $errors)
            );
            
            // Property: should mention capacity issue
            $hasCapacityError = false;
            foreach ($errors as $error) {
                if (stripos($error, 'capacity') !== false) {
                    $hasCapacityError = true;
                    break;
                }
            }
            $this->assertTrue($hasCapacityError, "Should report capacity error");
            
            // Property: should mention location issue
            $hasLocationError = false;
            foreach ($errors as $error) {
                if (stripos($error, 'location') !== false) {
                    $hasLocationError = true;
                    break;
                }
            }
            $this->assertTrue($hasLocationError, "Should report location error");
        });
    }
}
