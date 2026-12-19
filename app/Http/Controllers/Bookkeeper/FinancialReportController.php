<?php

namespace App\Http\Controllers\Bookkeeper;

use App\Http\Controllers\Controller;
use App\Http\Requests\Bookkeeper\FinancialReportRequest;
use App\Models\Project;
use App\Models\User;
use App\Services\FinancialReportExports;
use App\Services\FinancialReports;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use OpenSpout\Writer\XLSX\Writer;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Throwable;

/**
 * Bookkeeper > Financial Reports: generates the cash flow statement or the cost summary
 * for a month, quarter or year, shows it, and exports it as PDF or Excel.
 */
class FinancialReportController extends Controller
{
    public function __construct(
        private readonly FinancialReports $reports,
        private readonly FinancialReportExports $exports,
    ) {}

    public function index(Request $request): Response
    {
        $generating = $request->hasAny(['report', 'period_type', 'period']);
        $input = $generating
            ? $request->validate(FinancialReportRequest::rulesFor((string) $request->query('period_type')), FinancialReportRequest::MESSAGES)
            : null;

        return Inertia::render('bookkeeper/financial_reports', [
            'periods' => fn () => $this->reports->periods(),
            'projects' => fn () => $this->reports->projectOptions(),
            'query' => $input ? collect($input)->only(['report', 'period_type', 'period', 'project'])->all() : null,
            'report' => fn () => $input ? $this->forScreen($this->build($input, $request->user()), (int) ($input['page'] ?? 1)) : null,
        ]);
    }

    public function export(FinancialReportRequest $request, string $format): HttpResponse|RedirectResponse
    {
        try {
            $report = $this->build($request->validated(), $request->user());
            $name = $report['fileName'];

            if ($format === 'pdf') {
                return response($this->exports->pdf($report), 200, [
                    'Content-Type' => 'application/pdf',
                    'Content-Disposition' => "attachment; filename=\"{$name}.pdf\"",
                ]);
            }

            if (! class_exists(Writer::class)) {
                throw new RuntimeException('Excel export needs the openspout/openspout package: run composer require openspout/openspout.');
            }

            return response()->download($this->exports->xlsx($report), "{$name}.xlsx", [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])->deleteFileAfterSend();
        } catch (Throwable $e) {
            report($e);
            Inertia::flash('toast', ['type' => 'error', 'message' => 'The report could not be generated. Please try again.']);

            return back();
        }
    }

    /**
     * Everything a report needs: what it is, its period, who made it, and its figures.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function build(array $input, User $user): array
    {
        $project = isset($input['project']) ? Project::query()->find($input['project']) : null;
        $period = $this->reports->range($input['period_type'], $input['period']);

        $data = $input['report'] === FinancialReports::CASH_FLOW
            ? $this->reports->cashFlow($period['start'], $period['end'], $project)
            : $this->reports->costSummary($period['start'], $period['end'], $project);

        return [
            'type' => $input['report'],
            'title' => $input['report'] === FinancialReports::CASH_FLOW ? 'Cash Flow Statement' : 'Cost Summary',
            'period' => collect($period)->except(['start', 'end'])->all(),
            'projectLabel' => $this->reports->projectLabel($project),
            'generatedAt' => now()->format('M j, Y, g:i A'),
            'generatedBy' => $user->name,
            'fileName' => $this->reports->fileName($input['report'], $period['slug'], $project),
            'data' => $data,
        ];
    }

    /**
     * The on-screen version: totals and breakdowns, with one page of the cash flow's
     * transactions and no expense lines in the cost summary.
     *
     * @param  array<string, mixed>  $report
     * @return array<string, mixed>
     */
    private function forScreen(array $report, int $page): array
    {
        $d = $report['data'];

        $report['data'] = $report['type'] === FinancialReports::CASH_FLOW
            ? [
                ...collect($d)->only(['cashIn', 'cashOut', 'net', 'inCount', 'outCount'])->all(),
                'transactions' => $this->reports->transactionPage($d, $page),
            ]
            : [
                ...collect($d)->except('projects')->all(),
                'projects' => collect($d['projects'])->map(fn ($p) => collect($p)->except('expenses')->all())->all(),
            ];

        return collect($report)->except('fileName')->all();
    }
}
