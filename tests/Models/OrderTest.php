<?php

namespace BulkOrderAssignment\Tests\Models;

use BulkOrderAssignment\Models\Order;
use DateTime;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for Order model
 */
class OrderTest extends TestCase
{
    /**
     * Test that isAssignable returns true for NEW status
     */
    public function test_isAssignable_returns_true_for_new_status(): void
    {
        $order = new Order();
        $order->order_id = 1;
        $order->order_date = new DateTime();
        $order->delivery_location = "Downtown";
        $order->order_value = 100.50;
        $order->status = "NEW";
        $order->updated_at = new DateTime();

        $this->assertTrue($order->isAssignable());
    }

    /**
     * Test that isAssignable returns true for UNASSIGNED status
     */
    public function test_isAssignable_returns_true_for_unassigned_status(): void
    {
        $order = new Order();
        $order->order_id = 1;
        $order->order_date = new DateTime();
        $order->delivery_location = "Downtown";
        $order->order_value = 100.50;
        $order->status = "UNASSIGNED";
        $order->updated_at = new DateTime();

        $this->assertTrue($order->isAssignable());
    }

    /**
     * Test that isAssignable returns false for ASSIGNED status
     */
    public function test_isAssignable_returns_false_for_assigned_status(): void
    {
        $order = new Order();
        $order->order_id = 1;
        $order->order_date = new DateTime();
        $order->delivery_location = "Downtown";
        $order->order_value = 100.50;
        $order->status = "ASSIGNED";
        $order->updated_at = new DateTime();

        $this->assertFalse($order->isAssignable());
    }

    /**
     * Test that validate returns no errors for valid order
     */
    public function test_validate_returns_no_errors_for_valid_order(): void
    {
        $order = new Order();
        $order->order_id = 1;
        $order->order_date = new DateTime();
        $order->delivery_location = "Downtown";
        $order->order_value = 100.50;
        $order->status = "NEW";
        $order->updated_at = new DateTime();

        $errors = $order->validate();

        $this->assertEmpty($errors);
    }

    /**
     * Test that validate returns error for empty delivery location
     * Validates Requirement 14.2
     */
    public function test_validate_returns_error_for_empty_delivery_location(): void
    {
        $order = new Order();
        $order->order_id = 1;
        $order->order_date = new DateTime();
        $order->delivery_location = "";
        $order->order_value = 100.50;
        $order->status = "NEW";
        $order->updated_at = new DateTime();

        $errors = $order->validate();

        $this->assertNotEmpty($errors);
        $this->assertContains("Delivery location is required", $errors);
    }

    /**
     * Test that validate returns error for zero order value
     * Validates Requirement 14.1
     */
    public function test_validate_returns_error_for_zero_order_value(): void
    {
        $order = new Order();
        $order->order_id = 1;
        $order->order_date = new DateTime();
        $order->delivery_location = "Downtown";
        $order->order_value = 0;
        $order->status = "NEW";
        $order->updated_at = new DateTime();

        $errors = $order->validate();

        $this->assertNotEmpty($errors);
        $this->assertContains("Order value must be positive", $errors);
    }

    /**
     * Test that validate returns error for negative order value
     * Validates Requirement 14.1
     */
    public function test_validate_returns_error_for_negative_order_value(): void
    {
        $order = new Order();
        $order->order_id = 1;
        $order->order_date = new DateTime();
        $order->delivery_location = "Downtown";
        $order->order_value = -50.00;
        $order->status = "NEW";
        $order->updated_at = new DateTime();

        $errors = $order->validate();

        $this->assertNotEmpty($errors);
        $this->assertContains("Order value must be positive", $errors);
    }

    /**
     * Test that validate returns multiple errors when multiple validations fail
     */
    public function test_validate_returns_multiple_errors_for_multiple_failures(): void
    {
        $order = new Order();
        $order->order_id = 1;
        $order->order_date = new DateTime();
        $order->delivery_location = "";
        $order->order_value = -10.00;
        $order->status = "NEW";
        $order->updated_at = new DateTime();

        $errors = $order->validate();

        $this->assertCount(2, $errors);
        $this->assertContains("Delivery location is required", $errors);
        $this->assertContains("Order value must be positive", $errors);
    }

    /**
     * Test edge case: very small positive order value
     */
    public function test_validate_accepts_very_small_positive_value(): void
    {
        $order = new Order();
        $order->order_id = 1;
        $order->order_date = new DateTime();
        $order->delivery_location = "Downtown";
        $order->order_value = 0.01;
        $order->status = "NEW";
        $order->updated_at = new DateTime();

        $errors = $order->validate();

        $this->assertEmpty($errors);
    }
}
