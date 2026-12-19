<?php

namespace App\Http\Requests\Bookkeeper;

use App\Services\FinancialReports;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Generating or exporting a financial report: the report and the period are required,
 * the project is optional (all projects when left out).
 */
class FinancialReportRequest extends FormRequest
{
    private const PERIOD_FORMATS = [
        'month' => '/^\d{4}-(0[1-9]|1[0-2])$/',
        'quarter' => '/^\d{4}-Q[1-4]$/',
        'year' => '/^\d{4}$/',
    ];

    public function authorize(): bool
    {
        // The route is limited to the Bookkeeper.
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return self::rulesFor((string) $this->input('period_type'));
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return self::MESSAGES;
    }

    /** @return array<string, mixed> */
    public static function rulesFor(string $periodType): array
    {
        $format = self::PERIOD_FORMATS[$periodType] ?? self::PERIOD_FORMATS['month'];

        return [
            'report' => ['required', Rule::in(array_keys(FinancialReports::REPORTS))],
            'period_type' => ['required', Rule::in(FinancialReports::PERIOD_TYPES)],
            'period' => ['required', 'string', "regex:{$format}"],
            'project' => ['nullable', 'integer', Rule::exists('projects', 'project_id')],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public const MESSAGES = [
        'report.required' => 'Choose the report to generate.',
        'report.in' => 'Choose the report to generate.',
        'period_type.required' => 'Choose the period for the report.',
        'period_type.in' => 'Choose the period for the report.',
        'period.required' => 'Choose the period for the report.',
        'period.regex' => 'Choose the period for the report.',
        'project.exists' => 'That project no longer exists.',
    ];
}
