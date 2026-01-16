<?php

namespace BulkOrderAssignment\Tests\Models;

use BulkOrderAssignment\Models\Assignment;
use DateTime;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for Assignment model
 */
class AssignmentTest extends TestCase
{
    /**
     * Test that Assignment model can be instantiated with required properties
     */
    public function test_assignment_can_be_instantiated_with_required_properties(): void
    {
        $assignment = new Assignment();
        $assignment->assignment_id = 1;
        $assignment->order_id = 100;
        $assignment->agent_id = 5;
        $assignment->assignment_date = new DateTime('2024-01-15 14:30:00');

        $this->assertEquals(1, $assignment->assignment_id);
        $this->assertEquals(100, $assignment->order_id);
        $this->assertEquals(5, $assignment->agent_id);
        $this->assertInstanceOf(DateTime::class, $assignment->assignment_date);
        $this->assertEquals('2024-01-15 14:30:00', $assignment->assignment_date->format('Y-m-d H:i:s'));
    }

    /**
     * Test that Assignment model has optional joined properties initialized to null
     */
    public function test_assignment_optional_properties_default_to_null(): void
    {
        $assignment = new Assignment();
        $assignment->assignment_id = 1;
        $assignment->order_id = 100;
        $assignment->agent_id = 5;
        $assignment->assignment_date = new DateTime();

        $this->assertNull($assignment->agent_name);
        $this->assertNull($assignment->delivery_location);
        $this->assertNull($assignment->order_value);
    }

    /**
     * Test that Assignment model can have optional joined properties set
     */
    public function test_assignment_can_have_optional_properties_set(): void
    {
        $assignment = new Assignment();
        $assignment->assignment_id = 1;
        $assignment->order_id = 100;
        $assignment->agent_id = 5;
        $assignment->assignment_date = new DateTime('2024-01-15 14:30:00');
        $assignment->agent_name = "John Doe";
        $assignment->delivery_location = "Downtown";
        $assignment->order_value = 150.50;

        $this->assertEquals("John Doe", $assignment->agent_name);
        $this->assertEquals("Downtown", $assignment->delivery_location);
        $this->assertEquals(150.50, $assignment->order_value);
    }

    /**
     * Test that Assignment model supports all required properties per Requirement 3.1
     * Validates: Requirements 3.1
     */
    public function test_assignment_has_all_required_properties(): void
    {
        $assignment = new Assignment();
        
        // Verify all required properties exist by setting them
        $assignment->assignment_id = 1001;
        $assignment->order_id = 123;
        $assignment->agent_id = 5;
        $assignment->assignment_date = new DateTime();

        // Verify properties are accessible
        $this->assertIsInt($assignment->assignment_id);
        $this->assertIsInt($assignment->order_id);
        $this->assertIsInt($assignment->agent_id);
        $this->assertInstanceOf(DateTime::class, $assignment->assignment_date);
    }

    /**
     * Test that Assignment model supports optional joined properties
     * These properties are populated when joining with orders and couriers tables
     */
    public function test_assignment_has_optional_joined_properties(): void
    {
        $assignment = new Assignment();
        $assignment->assignment_id = 1;
        $assignment->order_id = 100;
        $assignment->agent_id = 5;
        $assignment->assignment_date = new DateTime();
        
        // Set optional properties as would be done in a JOIN query
        $assignment->agent_name = "Jane Smith";
        $assignment->delivery_location = "Midtown";
        $assignment->order_value = 250.75;

        // Verify optional properties are accessible
        $this->assertIsString($assignment->agent_name);
        $this->assertIsString($assignment->delivery_location);
        $this->assertIsFloat($assignment->order_value);
    }
}
