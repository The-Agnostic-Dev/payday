<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\PayrollRun;
use App\Services\PayPeriod;
use App\Services\PayrollExport;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PayrollExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_export_includes_staff_who_left_during_the_month_and_totals_all_payslips(): void
    {
        $this->seed(DatabaseSeeder::class);

        $last = PayPeriod::current()->previous();
        $run = PayrollRun::whereNotNull('approved_at')->latest('id')->firstOrFail();
        $segun = Employee::where('name', 'Segun Adebayo')->firstOrFail();
        $payslip = $run->payslips->firstWhere('employee_id', $segun->id);

        $this->assertNotNull($payslip, 'Segun Adebayo should have a payslip on the previous month run.');

        $rows = app(PayrollExport::class)->rows($run);

        if (is_string($rows)) {
            $rows = array_map(
                fn (string $line) => str_getcsv($line),
                preg_split('/\r\n|\n|\r/', trim($rows)) ?: []
            );
        } else {
            $rows = collect($rows)->values()->all();
        }

        [$header, $dataRows] = $this->splitHeader($rows);

        $nameCol = $this->columnIndex($header, 'name');
        $daysCol = $this->columnIndex($header, 'days');
        $basicCol = $this->columnIndex($header, 'basic');
        $grossCol = $this->columnIndex($header, 'gross');
        $netCol = $this->columnIndex($header, 'net');

        $segunRow = $this->findRow($dataRows, $nameCol, 'Segun Adebayo');
        $this->assertNotNull($segunRow, 'The exported CSV is missing Segun Adebayo.');

        $daysInMonth = $last->start->daysInMonth;
        $this->assertMatchesRegularExpression(
            '~\b14\s*/\s*'.$daysInMonth.'\b~',
            trim((string) $segunRow[$daysCol]),
            'Segun Adebayo should be paid for the 14 days he worked.'
        );

        $this->assertAmountEquals($payslip->basic, $segunRow[$basicCol]);
        $this->assertAmountEquals($payslip->gross, $segunRow[$grossCol]);
        $this->assertAmountEquals($payslip->net, $segunRow[$netCol]);

        $totalRow = $this->findTotalRow($dataRows);
        $this->assertNotNull($totalRow, 'The exported CSV is missing its TOTAL row.');

        $this->assertAmountEquals($run->payslips->sum('gross'), $totalRow[$grossCol]);
        $this->assertAmountEquals($run->payslips->sum('net'), $totalRow[$netCol]);

        $dataRowsWithoutTotal = array_values(array_filter(
            $dataRows,
            fn (array $row) => ! $this->rowContains($row, 'total')
        ));

        $this->assertCount($run->payslips->count(), $dataRowsWithoutTotal);
    }

    private function splitHeader(array $rows): array
    {
        if ($rows === []) {
            return [[], []];
        }

        $first = $rows[0];

        if (is_array($first) && array_keys($first) !== range(0, count($first) - 1)) {
            return [array_keys($first), array_map(fn ($row) => array_values($row), $rows)];
        }

        foreach ($rows as $index => $row) {
            $values = array_values((array) $row);
            $joined = strtolower(implode('|', $values));

            if (str_contains($joined, 'name') && (str_contains($joined, 'net') || str_contains($joined, 'gross'))) {
                return [$values, array_slice($rows, $index + 1)];
            }
        }

        return [array_values((array) $first), array_slice($rows, 1)];
    }

    private function columnIndex(array $header, string $needle): int
    {
        foreach ($header as $index => $cell) {
            if (str_contains(strtolower((string) $cell), $needle)) {
                return $index;
            }
        }

        $this->fail("CSV is missing a '{$needle}' column.");
    }

    private function findRow(array $rows, int $column, string $value): ?array
    {
        foreach ($rows as $row) {
            if (stripos((string) ($row[$column] ?? ''), $value) !== false) {
                return $row;
            }
        }

        return null;
    }

    private function findTotalRow(array $rows): ?array
    {
        foreach ($rows as $row) {
            if ($this->rowContains($row, 'total')) {
                return $row;
            }
        }

        return null;
    }

    private function rowContains(array $row, string $needle): bool
    {
        foreach ($row as $cell) {
            if (stripos((string) $cell, $needle) !== false) {
                return true;
            }
        }

        return false;
    }

    private function assertAmountEquals(int|float $kobo, mixed $csvValue): void
    {
        $expected = $kobo / 100;
        $actual = (float) preg_replace('/[^0-9.\-]/', '', (string) $csvValue);

        $this->assertEqualsWithDelta($expected, $actual, 0.01);
    }
}
