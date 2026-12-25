<?php

namespace App\Livewire\Tools;

use App\Services\ReportService;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Cash drawer counter: tallies notes and coins and, for users who may see reports, compares the count with the
 * cash expected from the day's cashbook (opening float + cash receipts − cash expenses − cash supplier payments).
 * It records nothing; the printable slip is the operator's evidence for the owner.
 */
#[Title('Cash drawer counter')]
class CashCounter extends Component
{
    /** Indian notes and coins in circulation, highest first. */
    public const DENOMINATIONS = [500, 200, 100, 50, 20, 10, 5, 2, 1];

    /** @var array<int, string> */
    public array $counts = [];

    public string $openingFloat = '';

    public string $date = '';

    public string $countedBy = '';

    public function mount(): void
    {
        $this->date = CarbonImmutable::today()->toDateString();
        $this->counts = array_fill_keys(self::DENOMINATIONS, '');
        $this->countedBy = (string) auth()->user()?->name;
    }

    public function updatedCounts(mixed $value, string $key): void
    {
        $this->counts[(int) $key] = $value === '' || $value === null ? '' : (string) max(0, min(100000, (int) $value));
    }

    public function updatedOpeningFloat(mixed $value): void
    {
        $this->openingFloat = is_numeric($value) && (float) $value >= 0 ? Money::of($value) : '';
    }

    public function updatedDate(mixed $value): void
    {
        $parsed = is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? CarbonImmutable::createFromFormat('Y-m-d', $value) : null;
        $this->date = $parsed instanceof CarbonImmutable && $parsed->lte(CarbonImmutable::today()) ? $parsed->toDateString() : CarbonImmutable::today()->toDateString();
    }

    public function clear(): void
    {
        $this->counts = array_fill_keys(self::DENOMINATIONS, '');
        $this->openingFloat = '';
    }

    /** @return list<array{denomination: int, count: int, amount: string}> */
    public function rows(): array
    {
        $rows = [];
        foreach (self::DENOMINATIONS as $d) {
            $count = max(0, (int) ($this->counts[$d] ?? 0));
            $rows[] = ['denomination' => $d, 'count' => $count, 'amount' => Money::mul($count, $d)];
        }

        return $rows;
    }

    public function countedTotal(): string
    {
        return array_reduce($this->rows(), fn (string $carry, array $row) => Money::add($carry, $row['amount']), '0.00');
    }

    public function pieces(): int
    {
        return array_sum(array_map(fn (array $row) => $row['count'], $this->rows()));
    }

    /**
     * @return array{receipts: string, expenses: string, supplier_payments: string, net: string, opening: string, expected: string, difference: string}|null
     */
    public function expected(ReportService $reports): ?array
    {
        if (! Gate::allows('reports')) {
            return null;
        }
        $day = CarbonImmutable::parse($this->date);
        $cashRows = array_filter($reports->cashbook($day, $day)['rows'], fn (array $row) => $row['type'] === 'cash');
        $sum = fn (string $key) => array_reduce($cashRows, fn (string $c, array $r) => Money::add($c, $r[$key]), '0.00');
        $receipts = $sum('receipts');
        $expenses = $sum('expenses');
        $supplier = $sum('supplier_payments');
        $net = Money::sub(Money::sub($receipts, $expenses), $supplier);
        $opening = $this->openingFloat === '' ? '0.00' : Money::of($this->openingFloat);
        $expected = Money::add($opening, $net);

        return [
            'receipts' => $receipts,
            'expenses' => $expenses,
            'supplier_payments' => $supplier,
            'net' => $net,
            'opening' => $opening,
            'expected' => $expected,
            'difference' => Money::sub($this->countedTotal(), $expected),
        ];
    }

    public function render(ReportService $reports): View
    {
        return view('livewire.tools.cash-counter', [
            'rows' => $this->rows(),
            'total' => $this->countedTotal(),
            'pieces' => $this->pieces(),
            'expected' => $this->expected($reports),
            'canSeeExpected' => Gate::allows('reports'),
        ]);
    }
}
