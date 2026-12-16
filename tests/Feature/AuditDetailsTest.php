<?php

namespace Tests\Feature;

use App\Domain\Audit\AuditDetails;
use App\Models\Company\AuditLog;
use App\Models\Company\Employee;
use Tests\TestCase;

/** An activity log entry reads field by field, before and after, never as raw JSON, and never shows a secret. */
class AuditDetailsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAsAdmin();
    }

    public function test_a_deleted_employee_reads_as_labelled_fields(): void
    {
        $employee = Employee::query()->create(['number' => 'EMP-1', 'name' => 'Rina', 'nik_no' => '3201010190000021', 'position' => 'Clerk', 'is_salesman' => true]);
        $employee->delete();

        $log = AuditLog::query()->where('action', 'deleted')->latest('id')->firstOrFail();
        $html = (string) AuditDetails::html($log->meta);

        $this->assertStringContainsString('<td>'.__('fields.name').'</td>', $html);
        $this->assertStringContainsString('<td>Rina</td>', $html);
        $this->assertStringContainsString('<td>'.__('Yes').'</td>', $html, 'a yes/no field reads as a word');
        $this->assertStringNotContainsString('{', $html);
        $this->assertStringNotContainsString('3201010190000021', $html, 'the national ID is encrypted and never logged');
    }

    public function test_a_change_shows_the_value_before_and_after(): void
    {
        $employee = Employee::query()->create(['number' => 'EMP-2', 'name' => 'Budi', 'position' => 'Clerk']);
        $employee->update(['position' => 'Sales']);

        $rows = AuditDetails::rows(AuditLog::query()->where('action', 'updated')->latest('id')->firstOrFail()->meta);

        $this->assertContains(['field' => AuditDetails::label('position'), 'before' => 'Clerk', 'after' => 'Sales'], $rows['changes']);
    }

    public function test_values_are_escaped(): void
    {
        $html = (string) AuditDetails::html(['note' => '<script>alert(1)</script>']);

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
    }
}
