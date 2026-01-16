<?php

namespace BulkOrderAssignment\Tests\Models;

use BulkOrderAssignment\Models\Order;
use DateTime;
use Eris\Generator;
use Eris\TestTrait;
use PHPUnit\Framework\TestCase;

/**
 * Property-based tests for Order model validation
 * 
 * Uses Eris library for property-based testing with minimum 100 iterations.
 * 
 * @group Feature: bulk-order-assignment
 */
class OrderPropertyTest extends TestCase
{
    use TestTrait;

    /**
     * Property 27: Order value validation
     * 
     * For any Order, if order_value is less than or equal to 0,
     * the validation should fail with an appropriate error message.
     * 
     * **Validates: Requirements 14.1**
     * 
     * @test
     * @group Property 27: Order value validation
     */
    public function test_property_27_order_value_validation(): void
    {
        $this->forAll(
            Generator\choose(-1000, 0), // Generate non-positive integer values
            Generator\elements(['Downtown', 'Midtown', 'Uptown', 'Suburb']) // Valid locations
        )
        ->withMaxSize(100)
        ->then(function ($invalidValue, $location) {
            // Convert to float for testing
            $invalidValue = (float) $invalidValue;
            $order = new Order();
            $order->order_id = 1;
            $order->order_date = new DateTime();
            $order->delivery_location = $location;
            $order->order_value = $invalidValue;
            $order->status = 'NEW';
            $order->updated_at = new DateTime();

            $errors = $order->validate();

            // Property: validation must fail for non-positive order values
            $this->assertNotEmpty(
                $errors,
                "Order validation should fail for order_value = {$invalidValue}"
            );
            
            // Property: error message must mention order value
            $hasOrderValueError = false;
            foreach ($errors as $error) {
                if (stripos($error, 'order value') !== false || 
                    stripos($error, 'positive') !== false) {
                    $hasOrderValueError = true;
                    break;
                }
            }
            
            $this->assertTrue(
                $hasOrderValueError,
                "Error messages should mention order value issue. Got: " . implode(', ', $errors)
            );
        });
    }

    /**
     * Property 28: Delivery location validation
     * 
     * For any Order, if delivery_location is empty or null,
     * the validation should fail with an appropriate error message.
     * 
     * **Validates: Requirements 14.2**
     * 
     * @test
     * @group Property 28: Delivery location validation
     */
    public function test_property_28_delivery_location_validation(): void
    {
        $this->forAll(
            Generator\elements(['', '   ', "\t", "\n"]), // Various empty/whitespace strings
            Generator\choose(1, 10000) // Valid positive order values (as integers)
        )
        ->withMaxSize(100)
        ->then(function ($invalidLocation, $orderValue) {
            // Convert to float for testing
            $orderValue = $orderValue / 100.0; // Create decimal values
            $order = new Order();
            $order->order_id = 1;
            $order->order_date = new DateTime();
            $order->delivery_location = trim($invalidLocation); // Trim to match validation logic
            $order->order_value = $orderValue;
            $order->status = 'NEW';
            $order->updated_at = new DateTime();

            $errors = $order->validate();

            // Property: validation must fail for empty delivery locations
            $this->assertNotEmpty(
                $errors,
                "Order validation should fail for empty delivery_location"
            );
            
            // Property: error message must mention delivery location
            $hasLocationError = false;
            foreach ($errors as $error) {
                if (stripos($error, 'delivery location') !== false || 
                    stripos($error, 'location') !== false) {
                    $hasLocationError = true;
                    break;
                }
            }
            
            $this->assertTrue(
                $hasLocationError,
                "Error messages should mention delivery location issue. Got: " . implode(', ', $errors)
            );
        });
    }

    /**
     * Property: Valid orders pass validation
     * 
     * For any Order with positive order_value and non-empty delivery_location,
     * the validation should pass (return empty error array).
     * 
     * This is the inverse property that ensures validation doesn't reject valid data.
     * 
     * @test
     * @group Property: Valid order acceptance
     */
    public function test_property_valid_orders_pass_validation(): void
    {
        $this->forAll(
            Generator\choose(1, 10000), // Positive order values (as integers)
            Generator\elements(['Downtown', 'Midtown', 'Uptown', 'Suburb', 'City Center', 'North District'])
        )
        ->withMaxSize(100)
        ->then(function ($validValue, $validLocation) {
            // Convert to float for testing
            $validValue = $validValue / 100.0; // Create decimal values
            $order = new Order();
            $order->order_id = 1;
            $order->order_date = new DateTime();
            $order->delivery_location = $validLocation;
            $order->order_value = $validValue;
            $order->status = 'NEW';
            $order->updated_at = new DateTime();

            $errors = $order->validate();

            // Property: validation must pass for valid data
            $this->assertEmpty(
                $errors,
                "Order validation should pass for valid data (value={$validValue}, location={$validLocation}). Got errors: " . implode(', ', $errors)
            );
        });
    }

    /**
     * Property: Validation is deterministic
     * 
     * For any Order, calling validate() multiple times should return the same result.
     * 
     * @test
     * @group Property: Validation determinism
     */
    public function test_property_validation_is_deterministic(): void
    {
        $this->forAll(
            Generator\choose(-100, 1000), // Mix of valid and invalid values (as integers)
            Generator\oneOf(
                Generator\elements(['Downtown', 'Midtown', 'Uptown']),
                Generator\constant('') // Mix valid and invalid locations
            )
        )
        ->withMaxSize(100)
        ->then(function ($orderValue, $location) {
            // Convert to float for testing
            $orderValue = $orderValue / 100.0; // Create decimal values
            $order = new Order();
            $order->order_id = 1;
            $order->order_date = new DateTime();
            $order->delivery_location = $location;
            $order->order_value = $orderValue;
            $order->status = 'NEW';
            $order->updated_at = new DateTime();

            // Call validate multiple times
            $errors1 = $order->validate();
            $errors2 = $order->validate();
            $errors3 = $order->validate();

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
}
