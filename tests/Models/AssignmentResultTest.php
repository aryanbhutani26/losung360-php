<?php

namespace BulkOrderAssignment\Tests\Models;

use BulkOrderAssignment\Models\AssignmentResult;
use BulkOrderAssignment\Models\Assignment;
use DateTime;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for AssignmentResult model
 */
class AssignmentResultTest extends TestCase
{
    /**
     * Test that AssignmentResult can be instantiated with all properties
     */
    public function test_assignment_result_can_be_instantiated(): void
    {
        $result = new AssignmentResult();
        $result->total_requested = 10;
        $result->successfully_assigned = 8;
        $result->failed = 2;
        $result->assignments = [];
        $result->failures = [];

        $this->assertEquals(10, $result->total_requested);
        $this->assertEquals(8, $result->successfully_assigned);
        $this->assertEquals(2, $result->failed);
        $this->assertIsArray($result->assignments);
        $this->assertIsArray($result->failures);
    }

    /**
     * Test toArray method formats summary correctly
     * Validates: Requirements 8.4, 8.5
     */
    public function test_to_array_formats_summary_correctly(): void
    {
        $result = new AssignmentResult();
        $result->total_requested = 5;
        $result->successfully_assigned = 3;
        $result->failed = 2;
        $result->assignments = [];
        $result->failures = [];

        $array = $result->toArray();

        $this->assertArrayHasKey('summary', $array);
        $this->assertEquals(5, $array['summary']['total_requested']);
        $this->assertEquals(3, $array['summary']['successfully_assigned']);
        $this->assertEquals(2, $array['summary']['failed']);
    }

    /**
     * Test toArray method formats successful assignments correctly
     * Validates: Requirement 8.6
     */
    public function test_to_array_formats_assignments_correctly(): void
    {
        $assignment1 = new Assignment();
        $assignment1->order_id = 123;
        $assignment1->agent_id = 5;
        $assignment1->agent_name = "John Doe";

        $assignment2 = new Assignment();
        $assignment2->order_id = 124;
        $assignment2->agent_id = 7;
        $assignment2->agent_name = "Jane Smith";

        $result = new AssignmentResult();
        $result->total_requested = 2;
        $result->successfully_assigned = 2;
        $result->failed = 0;
        $result->assignments = [$assignment1, $assignment2];
        $result->failures = [];

        $array = $result->toArray();

        $this->assertArrayHasKey('assignments', $array);
        $this->assertCount(2, $array['assignments']);
        
        $this->assertEquals(123, $array['assignments'][0]['order_id']);
        $this->assertEquals(5, $array['assignments'][0]['courier_id']);
        $this->assertEquals("John Doe", $array['assignments'][0]['courier_name']);
        $this->assertEquals('assigned', $array['assignments'][0]['status']);
        
        $this->assertEquals(124, $array['assignments'][1]['order_id']);
        $this->assertEquals(7, $array['assignments'][1]['courier_id']);
        $this->assertEquals("Jane Smith", $array['assignments'][1]['courier_name']);
        $this->assertEquals('assigned', $array['assignments'][1]['status']);
    }

    /**
     * Test toArray method formats failures correctly
     * Validates: Requirement 8.6
     */
    public function test_to_array_formats_failures_correctly(): void
    {
        $result = new AssignmentResult();
        $result->total_requested = 3;
        $result->successfully_assigned = 1;
        $result->failed = 2;
        $result->assignments = [];
        $result->failures = [
            ['order_id' => 125, 'reason' => 'No available courier for location: Uptown'],
            ['order_id' => 126, 'reason' => 'Order already assigned']
        ];

        $array = $result->toArray();

        $this->assertArrayHasKey('failures', $array);
        $this->assertCount(2, $array['failures']);
        $this->assertEquals(125, $array['failures'][0]['order_id']);
        $this->assertEquals('No available courier for location: Uptown', $array['failures'][0]['reason']);
        $this->assertEquals(126, $array['failures'][1]['order_id']);
        $this->assertEquals('Order already assigned', $array['failures'][1]['reason']);
    }

    /**
     * Test toArray method with complete result including both successes and failures
     * Validates: Requirements 8.4, 8.5, 8.6
     */
    public function test_to_array_with_complete_result(): void
    {
        $assignment = new Assignment();
        $assignment->order_id = 123;
        $assignment->agent_id = 5;
        $assignment->agent_name = "John Doe";

        $result = new AssignmentResult();
        $result->total_requested = 4;
        $result->successfully_assigned = 3;
        $result->failed = 1;
        $result->assignments = [$assignment];
        $result->failures = [
            ['order_id' => 126, 'reason' => 'No available courier for location: Uptown']
        ];

        $array = $result->toArray();

        // Verify structure
        $this->assertArrayHasKey('summary', $array);
        $this->assertArrayHasKey('assignments', $array);
        $this->assertArrayHasKey('failures', $array);

        // Verify summary
        $this->assertEquals(4, $array['summary']['total_requested']);
        $this->assertEquals(3, $array['summary']['successfully_assigned']);
        $this->assertEquals(1, $array['summary']['failed']);

        // Verify assignments
        $this->assertCount(1, $array['assignments']);
        $this->assertEquals(123, $array['assignments'][0]['order_id']);

        // Verify failures
        $this->assertCount(1, $array['failures']);
        $this->assertEquals(126, $array['failures'][0]['order_id']);
    }

    /**
     * Test toArray method with empty assignments and failures
     */
    public function test_to_array_with_empty_results(): void
    {
        $result = new AssignmentResult();
        $result->total_requested = 0;
        $result->successfully_assigned = 0;
        $result->failed = 0;
        $result->assignments = [];
        $result->failures = [];

        $array = $result->toArray();

        $this->assertArrayHasKey('summary', $array);
        $this->assertArrayHasKey('assignments', $array);
        $this->assertArrayHasKey('failures', $array);
        $this->assertEmpty($array['assignments']);
        $this->assertEmpty($array['failures']);
    }
}
