<?php

namespace App\Http\Controllers;

use App\Models\Farm;
use App\Models\User;
use App\Services\KpiCalculationService;
use App\Services\ReportExportService;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function index(
        Request $request,
        ReportExportService $exportService,
        KpiCalculationService $kpiService,
    ): Response {
        /** @var User $user */
        $user = $request->user();
        $accessibleFarmIds = $user->accessibleFarmIds();

        $farmId = $request->filled('farm_id') ? $request->integer('farm_id') : null;
        $scopedFarmIds = $farmId !== null && in_array($farmId, $accessibleFarmIds, true)
            ? [$farmId]
            : $accessibleFarmIds;

        $reportType = (string) $request->string('type', 'egg_production');
        $from = (string) $request->string('from', now()->subDays(29)->toDateString());
        $to = (string) $request->string('to', now()->toDateString());

        $report = $exportService->buildReport($reportType, $scopedFarmIds, $from, $to);
        $kpi = $kpiService->farmSummary($scopedFarmIds, 30);

        return Inertia::render('reports/Index', [
            'report' => $report,
            'kpi' => $kpi,
            'filters' => [
                'type' => $report['type'],
                'farm_id' => $farmId,
                'from' => $from,
                'to' => $to,
            ],
            'farms' => Farm::query()
                ->whereIn('id', $accessibleFarmIds)
                ->orderBy('name')
                ->get(['id', 'code', 'name']),
            'reportTypes' => [
                ['value' => 'egg_production', 'label' => 'Egg Production'],
                ['value' => 'flock_mortality', 'label' => 'Bird Deaths & Culling'],
                ['value' => 'sales_receivables', 'label' => 'Sales & Owed Balances'],
                ['value' => 'income_expenditure', 'label' => 'Money In vs Money Out'],
                ['value' => 'inventory_stock', 'label' => 'Current Store Stock'],
            ],
        ]);
    }

    public function exportCsv(Request $request, ReportExportService $exportService): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();
        $accessibleFarmIds = $user->accessibleFarmIds();
        $farmId = $request->filled('farm_id') ? $request->integer('farm_id') : null;
        $scopedFarmIds = $farmId !== null && in_array($farmId, $accessibleFarmIds, true)
            ? [$farmId]
            : $accessibleFarmIds;

        $reportType = (string) $request->string('type', 'egg_production');
        $from = (string) $request->string('from', now()->subDays(29)->toDateString());
        $to = (string) $request->string('to', now()->toDateString());

        return $exportService->streamCsv($reportType, $scopedFarmIds, $from, $to);
    }

    public function exportPdf(Request $request, ReportExportService $exportService): HttpResponse
    {
        /** @var User $user */
        $user = $request->user();
        $accessibleFarmIds = $user->accessibleFarmIds();
        $farmId = $request->filled('farm_id') ? $request->integer('farm_id') : null;
        $scopedFarmIds = $farmId !== null && in_array($farmId, $accessibleFarmIds, true)
            ? [$farmId]
            : $accessibleFarmIds;

        $reportType = (string) $request->string('type', 'egg_production');
        $from = (string) $request->string('from', now()->subDays(29)->toDateString());
        $to = (string) $request->string('to', now()->toDateString());

        return $exportService->downloadPdf($reportType, $scopedFarmIds, $from, $to);
    }
}
