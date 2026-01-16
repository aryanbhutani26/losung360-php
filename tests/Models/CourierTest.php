<?php

namespace BulkOrderAssignment\Tests\Models;

use BulkOrderAssignment\Models\Courier;
use DateTime;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for Courier model
 * 
 * Tests the basic functionality of the Courier model class.
 */
class CourierTest extends TestCase
{
    /**
     * Test hasAvailableCapacity returns true when courier has capacity
     */
    public function testHasAvailableCapacityReturnsTrueWhenCapacityAvailable(): void
    {
        $courier = new Courier();
        $courier->id = 1;
        $courier->name = "John Doe";
        $courier->serviceable_locations = ["Downtown", "Midtown"];
        $courier->daily_capacity = 50;
        $courier->current_assigned_count = 30;
        $courier->updated_at = new DateTime();

        $this->assertTrue($courier->hasAvailableCapacity());
    }

    /**
     * Test hasAvailableCapacity returns false when courier is at capacity
     */
    public function testHasAvailableCapacityReturnsFalseWhenAtCapacity(): void
    {
        $courier = new Courier();
        $courier->id = 1;
        $courier->name = "John Doe";
        $courier->serviceable_locations = ["Downtown"];
        $courier->daily_capacity = 50;
        $courier->current_assigned_count = 50;
        $courier->updated_at = new DateTime();

        $this->assertFalse($courier->hasAvailableCapacity());
    }

    /**
     * Test hasAvailableCapacity returns false when courier is over capacity
     */
    public function testHasAvailableCapacityReturnsFalseWhenOverCapacity(): void
    {
        $courier = new Courier();
        $courier->id = 1;
        $courier->name = "John Doe";
        $courier->serviceable_locations = ["Downtown"];
        $courier->daily_capacity = 50;
        $courier->current_assigned_count = 51;
        $courier->updated_at = new DateTime();

        $this->assertFalse($courier->hasAvailableCapacity());
    }

    /**
     * Test getAvailableCapacity returns correct value
     */
    public function testGetAvailableCapacityReturnsCorrectValue(): void
    {
        $courier = new Courier();
        $courier->id = 1;
        $courier->name = "John Doe";
        $courier->serviceable_locations = ["Downtown"];
        $courier->daily_capacity = 50;
        $courier->current_assigned_count = 30;
        $courier->updated_at = new DateTime();

        $this->assertEquals(20, $courier->getAvailableCapacity());
    }

    /**
     * Test getAvailableCapacity returns zero when at capacity
     */
    public function testGetAvailableCapacityReturnsZeroWhenAtCapacity(): void
    {
        $courier = new Courier();
        $courier->id = 1;
        $courier->name = "John Doe";
        $courier->serviceable_locations = ["Downtown"];
        $courier->daily_capacity = 50;
        $courier->current_assigned_count = 50;
        $courier->updated_at = new DateTime();

        $this->assertEquals(0, $courier->getAvailableCapacity());
    }

    /**
     * Test getAvailableCapacity returns zero when over capacity
     */
    public function testGetAvailableCapacityReturnsZeroWhenOverCapacity(): void
    {
        $courier = new Courier();
        $courier->id = 1;
        $courier->name = "John Doe";
        $courier->serviceable_locations = ["Downtown"];
        $courier->daily_capacity = 50;
        $courier->current_assigned_count = 55;
        $courier->updated_at = new DateTime();

        $this->assertEquals(0, $courier->getAvailableCapacity());
    }

    /**
     * Test servicesLocation returns true for serviced location
     */
    public function testServicesLocationReturnsTrueForServicedLocation(): void
    {
        $courier = new Courier();
        $courier->id = 1;
        $courier->name = "John Doe";
        $courier->serviceable_locations = ["Downtown", "Midtown", "Uptown"];
        $courier->daily_capacity = 50;
        $courier->current_assigned_count = 30;
        $courier->updated_at = new DateTime();

        $this->assertTrue($courier->servicesLocation("Downtown"));
        $this->assertTrue($courier->servicesLocation("Midtown"));
        $this->assertTrue($courier->servicesLocation("Uptown"));
    }

    /**
     * Test servicesLocation returns false for non-serviced location
     */
    public function testServicesLocationReturnsFalseForNonServicedLocation(): void
    {
        $courier = new Courier();
        $courier->id = 1;
        $courier->name = "John Doe";
        $courier->serviceable_locations = ["Downtown", "Midtown"];
        $courier->daily_capacity = 50;
        $courier->current_assigned_count = 30;
        $courier->updated_at = new DateTime();

        $this->assertFalse($courier->servicesLocation("Uptown"));
        $this->assertFalse($courier->servicesLocation("Suburbs"));
    }

    /**
     * Test validate returns no errors for valid courier
     */
    public function testValidateReturnsNoErrorsForValidCourier(): void
    {
        $courier = new Courier();
        $courier->id = 1;
        $courier->name = "John Doe";
        $courier->serviceable_locations = ["Downtown"];
        $courier->daily_capacity = 50;
        $courier->current_assigned_count = 30;
        $courier->updated_at = new DateTime();

        $errors = $courier->validate();
        $this->assertEmpty($errors);
    }

    /**
     * Test validate returns error for non-positive daily capacity
     */
    public function testValidateReturnsErrorForNonPositiveDailyCapacity(): void
    {
        $courier = new Courier();
        $courier->id = 1;
        $courier->name = "John Doe";
        $courier->serviceable_locations = ["Downtown"];
        $courier->daily_capacity = 0;
        $courier->current_assigned_count = 0;
        $courier->updated_at = new DateTime();

        $errors = $courier->validate();
        $this->assertNotEmpty($errors);
        $this->assertContains("Daily capacity must be positive", $errors);
    }

    /**
     * Test validate returns error for negative daily capacity
     */
    public function testValidateReturnsErrorForNegativeDailyCapacity(): void
    {
        $courier = new Courier();
        $courier->id = 1;
        $courier->name = "John Doe";
        $courier->serviceable_locations = ["Downtown"];
        $courier->daily_capacity = -10;
        $courier->current_assigned_count = 0;
        $courier->updated_at = new DateTime();

        $errors = $courier->validate();
        $this->assertNotEmpty($errors);
        $this->assertContains("Daily capacity must be positive", $errors);
    }

    /**
     * Test validate returns error for empty serviceable locations
     */
    public function testValidateReturnsErrorForEmptyServiceableLocations(): void
    {
        $courier = new Courier();
        $courier->id = 1;
        $courier->name = "John Doe";
        $courier->serviceable_locations = [];
        $courier->daily_capacity = 50;
        $courier->current_assigned_count = 0;
        $courier->updated_at = new DateTime();

        $errors = $courier->validate();
        $this->assertNotEmpty($errors);
        $this->assertContains("At least one serviceable location required", $errors);
    }

    /**
     * Test validate returns error for negative assigned count
     */
    public function testValidateReturnsErrorForNegativeAssignedCount(): void
    {
        $courier = new Courier();
        $courier->id = 1;
        $courier->name = "John Doe";
        $courier->serviceable_locations = ["Downtown"];
        $courier->daily_capacity = 50;
        $courier->current_assigned_count = -5;
        $courier->updated_at = new DateTime();

        $errors = $courier->validate();
        $this->assertNotEmpty($errors);
        $this->assertContains("Assigned count cannot be negative", $errors);
    }

    /**
     * Test validate returns multiple errors for multiple violations
     */
    public function testValidateReturnsMultipleErrorsForMultipleViolations(): void
    {
        $courier = new Courier();
        $courier->id = 1;
        $courier->name = "John Doe";
        $courier->serviceable_locations = [];
        $courier->daily_capacity = 0;
        $courier->current_assigned_count = -5;
        $courier->updated_at = new DateTime();

        $errors = $courier->validate();
        $this->assertCount(3, $errors);
        $this->assertContains("Daily capacity must be positive", $errors);
        $this->assertContains("At least one serviceable location required", $errors);
        $this->assertContains("Assigned count cannot be negative", $errors);
    }

    /**
     * Test parseServiceableLocations parses comma-separated string correctly
     */
    public function testParseServiceableLocationsParsesCommaSeparatedString(): void
    {
        $locationsString = "Downtown,Midtown,Uptown";
        $locations = Courier::parseServiceableLocations($locationsString);

        $this->assertCount(3, $locations);
        $this->assertEquals(["Downtown", "Midtown", "Uptown"], $locations);
    }

    /**
     * Test parseServiceableLocations trims whitespace
     */
    public function testParseServiceableLocationsTrimsWhitespace(): void
    {
        $locationsString = " Downtown , Midtown , Uptown ";
        $locations = Courier::parseServiceableLocations($locationsString);

        $this->assertCount(3, $locations);
        $this->assertEquals(["Downtown", "Midtown", "Uptown"], $locations);
    }

    /**
     * Test parseServiceableLocations handles single location
     */
    public function testParseServiceableLocationsHandlesSingleLocation(): void
    {
        $locationsString = "Downtown";
        $locations = Courier::parseServiceableLocations($locationsString);

        $this->assertCount(1, $locations);
        $this->assertEquals(["Downtown"], $locations);
    }

    /**
     * Test parseServiceableLocations returns empty array for empty string
     */
    public function testParseServiceableLocationsReturnsEmptyArrayForEmptyString(): void
    {
        $locationsString = "";
        $locations = Courier::parseServiceableLocations($locationsString);

        $this->assertEmpty($locations);
    }
}
