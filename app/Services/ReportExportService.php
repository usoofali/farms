<?php

namespace App\Services;

use App\Enums\SaleStatus;
use App\Models\EggProduction;
use App\Models\Expense;
use App\Models\InventoryItem;
use App\Models\MortalityRecord;
use App\Models\ProcurementPayment;
use App\Models\Sale;
use App\Models\SalePayment;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response as HttpResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportExportService
{
    /**
     * Build a structured operational or financial report scoped to accessible farms and dates.
     *
     * @param  list<int>  $farmIds
     * @return array{
     *     type: string,
     *     title: string,
     *     subtitle: string,
     *     columns: list<string>,
     *     rows: list<list<string>>,
     *     totals: array<string, string>
     * }
     */
    public function buildReport(string $reportType, array $farmIds, string $from, string $to): array
    {
        return match ($reportType) {
            'flock_mortality' => $this->buildMortalityReport($farmIds, $from, $to),
            'sales_receivables' => $this->buildSalesReport($farmIds, $from, $to),
            'income_expenditure' => $this->buildIncomeExpenditureReport($farmIds, $from, $to),
            'inventory_stock' => $this->buildInventoryReport($farmIds),
            default => $this->buildEggProductionReport($farmIds, $from, $to),
        };
    }

    /**
     * Stream an Excel-compatible UTF-8 BOM CSV download.
     *
     * @param  list<int>  $farmIds
     */
    public function streamCsv(string $reportType, array $farmIds, string $from, string $to): StreamedResponse
    {
        $report = $this->buildReport($reportType, $farmIds, $from, $to);
        $filename = sprintf('anka-%s-%s-to-%s.csv', $report['type'], $from, $to);

        return response()->streamDownload(function () use ($report): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            // UTF-8 BOM so Microsoft Excel opens Naira symbol and accents cleanly.
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, [$report['title'], $report['subtitle']]);
            fputcsv($handle, $report['columns']);

            foreach ($report['rows'] as $row) {
                fputcsv($handle, $row);
            }

            if ($report['totals'] !== []) {
                fputcsv($handle, []);
                foreach ($report['totals'] as $label => $value) {
                    fputcsv($handle, [$label, $value]);
                }
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Render a printable DomPDF summary report.
     *
     * @param  list<int>  $farmIds
     */
    public function downloadPdf(string $reportType, array $farmIds, string $from, string $to): HttpResponse
    {
        $report = $this->buildReport($reportType, $farmIds, $from, $to);
        $logoPath = public_path('logo.png');
        $logoDataUri = is_file($logoPath)
            ? 'data:image/png;base64,'.base64_encode((string) file_get_contents($logoPath))
            : null;

        $pdf = Pdf::loadView('pdf.report-summary', [
            'report' => $report,
            'from' => $from,
            'to' => $to,
            'logoDataUri' => $logoDataUri,
        ])->setPaper('a4', 'landscape');

        return $pdf->download(sprintf('anka-%s-%s-to-%s.pdf', $report['type'], $from, $to));
    }

    /**
     * @param  list<int>  $farmIds
     * @return array{type: string, title: string, subtitle: string, columns: list<string>, rows: list<list<string>>, totals: array<string, string>}
     */
    private function buildEggProductionReport(array $farmIds, string $from, string $to): array
    {
        $records = $farmIds === [] ? collect() : EggProduction::query()
            ->with(['farm:id,name', 'pen:id,name', 'batch:id,batch_code', 'grade:id,name,eggs_per_crate'])
            ->whereIn('farm_id', $farmIds)
            ->whereDate('production_date', '>=', $from)
            ->whereDate('production_date', '<=', $to)
            ->orderByDesc('production_date')
            ->get();

        $rows = [];
        $totalEggs = 0;

        foreach ($records as $record) {
            $perCrate = max(1, $record->grade->eggs_per_crate);
            $crates = intdiv($record->quantity_eggs, $perCrate);
            $loose = $record->quantity_eggs % $perCrate;
            $totalEggs += $record->quantity_eggs;

            $rows[] = [
                $record->production_date->toDateString(),
                $record->farm->name,
                $record->pen->name,
                $record->batch->batch_code,
                $record->grade->name,
                (string) $crates,
                (string) $loose,
                (string) $record->quantity_eggs,
            ];
        }

        return [
            'type' => 'egg_production',
            'title' => 'Egg Production Report',
            'subtitle' => "From {$from} to {$to}",
            'columns' => ['Date', 'Farm', 'Pen', 'Batch', 'Egg Size', 'Crates', 'Loose Eggs', 'Total Eggs'],
            'rows' => $rows,
            'totals' => [
                'Total Eggs Collected' => number_format($totalEggs),
                'Equivalent 30-Egg Crates' => number_format(round($totalEggs / 30, 1), 1),
            ],
        ];
    }

    /**
     * @param  list<int>  $farmIds
     * @return array{type: string, title: string, subtitle: string, columns: list<string>, rows: list<list<string>>, totals: array<string, string>}
     */
    private function buildMortalityReport(array $farmIds, string $from, string $to): array
    {
        $records = $farmIds === [] ? collect() : MortalityRecord::query()
            ->with(['farm:id,name', 'pen:id,name', 'batch:id,batch_code'])
            ->whereIn('farm_id', $farmIds)
            ->whereDate('record_date', '>=', $from)
            ->whereDate('record_date', '<=', $to)
            ->orderByDesc('record_date')
            ->get();

        $rows = [];
        $natural = 0;
        $culled = 0;

        foreach ($records as $record) {
            if ($record->type->value === 'mortality') {
                $natural += $record->quantity;
            } else {
                $culled += $record->quantity;
            }

            $rows[] = [
                $record->record_date->toDateString(),
                $record->farm->name,
                $record->pen->name ?? '—',
                $record->batch->batch_code,
                $record->type->label(),
                (string) $record->quantity,
                $record->reason ?? '—',
            ];
        }

        return [
            'type' => 'flock_mortality',
            'title' => 'Bird Deaths & Culling Report',
            'subtitle' => "From {$from} to {$to}",
            'columns' => ['Date', 'Farm', 'Pen', 'Batch', 'Type', 'Birds', 'Reason'],
            'rows' => $rows,
            'totals' => [
                'Natural Deaths' => number_format($natural),
                'Deliberate Culling' => number_format($culled),
            ],
        ];
    }

    /**
     * @param  list<int>  $farmIds
     * @return array{type: string, title: string, subtitle: string, columns: list<string>, rows: list<list<string>>, totals: array<string, string>}
     */
    private function buildSalesReport(array $farmIds, string $from, string $to): array
    {
        $sales = $farmIds === [] ? collect() : Sale::query()
            ->with(['farm:id,name', 'customer:id,name'])
            ->whereIn('farm_id', $farmIds)
            ->where('status', '!=', SaleStatus::Cancelled->value)
            ->whereDate('sale_date', '>=', $from)
            ->whereDate('sale_date', '<=', $to)
            ->orderByDesc('sale_date')
            ->get();

        $rows = [];
        $billed = 0.0;
        $paid = 0.0;
        $owed = 0.0;

        foreach ($sales as $sale) {
            $billed += (float) $sale->total_amount;
            $paid += (float) $sale->amount_paid;
            $owed += (float) $sale->balance_due;

            $rows[] = [
                $sale->sale_date->toDateString(),
                $sale->invoice_number,
                $sale->farm->name,
                $sale->customer->name,
                number_format((float) $sale->total_amount, 2),
                number_format((float) $sale->amount_paid, 2),
                number_format((float) $sale->balance_due, 2),
                $sale->payment_status->label(),
            ];
        }

        return [
            'type' => 'sales_receivables',
            'title' => 'Sales & Customer Balances Report',
            'subtitle' => "From {$from} to {$to}",
            'columns' => ['Date', 'Invoice #', 'Farm', 'Customer', 'Total (NGN)', 'Paid (NGN)', 'Owed (NGN)', 'Status'],
            'rows' => $rows,
            'totals' => [
                'Total Billed' => 'NGN '.number_format($billed, 2),
                'Total Paid' => 'NGN '.number_format($paid, 2),
                'Total Still Owed' => 'NGN '.number_format($owed, 2),
            ],
        ];
    }

    /**
     * @param  list<int>  $farmIds
     * @return array{type: string, title: string, subtitle: string, columns: list<string>, rows: list<list<string>>, totals: array<string, string>}
     */
    private function buildIncomeExpenditureReport(array $farmIds, string $from, string $to): array
    {
        $rows = [];
        $moneyIn = 0.0;
        $moneyOut = 0.0;

        if ($farmIds !== []) {
            $salePayments = SalePayment::query()
                ->with(['sale.farm:id,name', 'sale.customer:id,name'])
                ->whereHas('sale', static fn ($q) => $q->whereIn('farm_id', $farmIds)->where('status', '!=', SaleStatus::Cancelled->value))
                ->whereDate('payment_date', '>=', $from)
                ->whereDate('payment_date', '<=', $to)
                ->get();

            foreach ($salePayments as $pay) {
                $amt = (float) $pay->amount;
                $moneyIn += $amt;
                $rows[] = [
                    $pay->payment_date->toDateString(),
                    'Customer Payment',
                    $pay->sale->farm->name,
                    $pay->sale->invoice_number,
                    "Paid by {$pay->sale->customer->name} ({$pay->method->label()})",
                    number_format($amt, 2),
                    '0.00',
                ];
            }

            $supplierPayments = ProcurementPayment::query()
                ->with(['procurement.farm:id,name', 'procurement.supplier:id,name'])
                ->whereHas('procurement', static fn ($q) => $q->whereIn('farm_id', $farmIds))
                ->whereDate('payment_date', '>=', $from)
                ->whereDate('payment_date', '<=', $to)
                ->get();

            foreach ($supplierPayments as $pay) {
                $amt = (float) $pay->amount;
                $moneyOut += $amt;
                $rows[] = [
                    $pay->payment_date->toDateString(),
                    'Supplier Payment',
                    $pay->procurement->farm->name,
                    $pay->procurement->reference,
                    "Paid to {$pay->procurement->supplier->name} ({$pay->method->label()})",
                    '0.00',
                    number_format($amt, 2),
                ];
            }

            $expenses = Expense::query()
                ->with(['farm:id,name', 'category:id,name'])
                ->whereIn('farm_id', $farmIds)
                ->whereDate('expense_date', '>=', $from)
                ->whereDate('expense_date', '<=', $to)
                ->get();

            foreach ($expenses as $exp) {
                $amt = (float) $exp->amount;
                $moneyOut += $amt;
                $rows[] = [
                    $exp->expense_date->toDateString(),
                    'Farm Expense',
                    $exp->farm->name,
                    $exp->reference,
                    "{$exp->category->name}: {$exp->description}",
                    '0.00',
                    number_format($amt, 2),
                ];
            }
        }

        usort($rows, static fn (array $a, array $b): int => strcmp($b[0], $a[0]));

        return [
            'type' => 'income_expenditure',
            'title' => 'Income & Expenditure Summary',
            'subtitle' => "Cash received vs money spent ({$from} to {$to})",
            'columns' => ['Date', 'Type', 'Farm', 'Ref', 'Details', 'Money In (NGN)', 'Money Out (NGN)'],
            'rows' => $rows,
            'totals' => [
                'Total Money In' => 'NGN '.number_format($moneyIn, 2),
                'Total Money Out' => 'NGN '.number_format($moneyOut, 2),
                'Net Cash Balance' => 'NGN '.number_format($moneyIn - $moneyOut, 2),
            ],
        ];
    }

    /**
     * @param  list<int>  $farmIds
     * @return array{type: string, title: string, subtitle: string, columns: list<string>, rows: list<list<string>>, totals: array<string, string>}
     */
    private function buildInventoryReport(array $farmIds): array
    {
        $items = $farmIds === [] ? collect() : InventoryItem::query()
            ->with('farm:id,name')
            ->whereIn('farm_id', $farmIds)
            ->where('is_active', true)
            ->orderBy('farm_id')
            ->orderBy('name')
            ->get();

        $rows = [];
        $lowCount = 0;

        foreach ($items as $item) {
            $isLow = (float) $item->reorder_level > 0 && (float) $item->current_stock <= (float) $item->reorder_level;
            if ($isLow) {
                $lowCount++;
            }

            $rows[] = [
                $item->farm->name,
                $item->sku,
                $item->name,
                $item->category->label(),
                number_format((float) $item->current_stock, 2),
                $item->base_unit,
                number_format((float) $item->reorder_level, 2),
                $isLow ? 'Low Stock' : 'Okay',
            ];
        }

        return [
            'type' => 'inventory_stock',
            'title' => 'Current Store Stock Report',
            'subtitle' => 'As at '.now()->toDateString(),
            'columns' => ['Farm', 'Code', 'Item', 'Category', 'In Store', 'Unit', 'Reorder Level', 'Status'],
            'rows' => $rows,
            'totals' => [
                'Total Active Items' => (string) $items->count(),
                'Low Stock Items' => (string) $lowCount,
            ],
        ];
    }
}
