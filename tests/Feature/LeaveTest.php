<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LeaveTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_single_day_of_leave_can_be_recorded(): void
    {
        $payrollUser = User::where('role', User::PAYROLL)->firstOrFail();
        $employee = Employee::where('staff_no', 'PD-012')->firstOrFail();
        $friday = CarbonImmutable::today()->next(CarbonImmutable::FRIDAY);
        $date = $friday->toDateString();

        $response = $this->actingAs($payrollUser)->post(route('leave.store'), [
            'employee_id' => $employee->id,
            'type' => LeaveRequest::ANNUAL,
            'start_date' => $date,
            'end_date' => $date,
            'note' => 'Family commitment',
        ]);

        $response->assertRedirect(route('leave.index'));
        $response->assertSessionHasNoErrors();
        $response->assertSessionDoesntHaveErrors('end_date');

        $this->assertDatabaseHas('leave_requests', [
            'employee_id' => $employee->id,
            'start_date' => $date,
            'end_date' => $date,
            'days' => 1,
        ]);

        $leave = LeaveRequest::where('employee_id', $employee->id)
            ->whereDate('start_date', $date)
            ->firstOrFail();

        $this->assertSame($date, substr((string) $leave->getRawOriginal('start_date'), 0, 10));
        $this->assertSame($date, substr((string) $leave->getRawOriginal('end_date'), 0, 10));
        $this->assertSame(1, (int) $leave->days);

        $page = $this->actingAs($payrollUser)->get(route('leave.index'));
        $page->assertOk();

        $formats = array_unique([
            $friday->toDateString(),
            $friday->format('d M Y'),
            $friday->format('d M, Y'),
            $friday->format('d/m/Y'),
            $friday->format('j M Y'),
            $friday->format('j M'),
            $friday->format('jS M Y'),
            $friday->format('jS F Y'),
            $friday->format('d F Y'),
            $friday->format('M d, Y'),
            $friday->format('F j, Y'),
            $friday->toFormattedDateString(),
        ]);

        $listedTwice = collect($formats)->contains(
            fn (string $format): bool => substr_count($page->getContent(), $format) >= 2
        );

        $this->assertTrue($listedTwice, 'The leave page should show the start and end date as the single selected day.');
    }
}
