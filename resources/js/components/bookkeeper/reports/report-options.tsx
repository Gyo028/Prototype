import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { GoldButton, cx, selectClass } from '@/components/dashboard/ui';
import { REPORTS_URL } from './types';
import type { Option, PeriodType, ReportQuery, ReportType } from './types';

/*
 * The report options: which report, which period (month, quarter or year), and optionally
 * one project. Generate loads the report on the page; the period is required.
 */

const REPORTS: { value: ReportType; label: string }[] = [
    { value: 'cash_flow', label: 'Cash flow' },
    { value: 'cost_summary', label: 'Cost summary' },
];

const PERIOD_TYPES: { value: PeriodType; label: string; placeholder: string }[] = [
    { value: 'month', label: 'Month', placeholder: 'Select a month' },
    { value: 'quarter', label: 'Quarter', placeholder: 'Select a quarter' },
    { value: 'year', label: 'Year', placeholder: 'Select a year' },
];

type Props = {
    periods: Record<PeriodType, Option[]>;
    projects: { value: number; label: string }[];
    query: ReportQuery | null;
};

function Segmented<T extends string>({ label, value, options, onChange }: { label: string; value: T; options: { value: T; label: string }[]; onChange: (v: T) => void }) {
    return (
        <div role="radiogroup" aria-label={label} className="flex gap-1 rounded-lg bg-black/[0.06] p-1">
            {options.map((o) => (
                <button
                    key={o.value}
                    type="button"
                    role="radio"
                    aria-checked={value === o.value}
                    onClick={() => onChange(o.value)}
                    className={cx('flex-1 rounded-md px-3 py-1.5 text-sm font-semibold whitespace-nowrap transition', value === o.value ? 'bg-white text-ink shadow-sm' : 'text-ink-soft hover:text-ink')}
                >
                    {o.label}
                </button>
            ))}
        </div>
    );
}

export default function ReportOptions({ periods, projects, query }: Props) {
    const errors = usePage().props.errors as Record<string, string>;
    const [report, setReport] = useState<ReportType>(query?.report ?? 'cash_flow');
    const [periodType, setPeriodType] = useState<PeriodType>(query?.period_type ?? 'month');
    const [period, setPeriod] = useState(query?.period ?? '');
    const [project, setProject] = useState(query?.project ? String(query.project) : '');
    const [missing, setMissing] = useState(false);
    const [processing, setProcessing] = useState(false);

    const options = periods[periodType];
    const periodError = missing ? 'Choose the period for the report.' : (errors.period ?? errors.period_type);

    const changePeriodType = (type: PeriodType) => {
        setPeriodType(type);
        setPeriod('');
    };

    const generate = (e: FormEvent) => {
        e.preventDefault();
        if (!period) {
            setMissing(true);
            return;
        }
        setMissing(false);
        router.get(
            REPORTS_URL,
            { report, period_type: periodType, period, ...(project ? { project } : {}) },
            { preserveState: true, preserveScroll: true, onStart: () => setProcessing(true), onFinish: () => setProcessing(false) },
        );
    };

    return (
        <form onSubmit={generate} noValidate className="rounded-xl border border-black/10 bg-white p-4 sm:p-5">
            <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-[minmax(0,1.1fr)_minmax(0,1.1fr)_minmax(0,1fr)_minmax(0,1.2fr)_auto] xl:items-start">
                <div>
                    <p className="mb-1 text-xs font-bold text-ink">
                        Report <span className="text-red-600">*</span>
                    </p>
                    <Segmented label="Report" value={report} options={REPORTS} onChange={setReport} />
                    {errors.report && <p className="mt-1 text-xs font-semibold text-red-600">{errors.report}</p>}
                </div>

                <div>
                    <p className="mb-1 text-xs font-bold text-ink">
                        Period <span className="text-red-600">*</span>
                    </p>
                    <Segmented label="Period type" value={periodType} options={PERIOD_TYPES} onChange={changePeriodType} />
                </div>

                <div>
                    <label htmlFor="report-period" className="mb-1 block text-xs font-bold text-ink">
                        {PERIOD_TYPES.find((p) => p.value === periodType)?.label}
                    </label>
                    <select
                        id="report-period"
                        value={period}
                        disabled={options.length === 0}
                        aria-invalid={periodError ? true : undefined}
                        onChange={(e) => {
                            setPeriod(e.target.value);
                            setMissing(false);
                        }}
                        className={cx(selectClass, periodError && 'border-red-500')}
                    >
                        <option value="">{options.length === 0 ? 'No payments or expenses yet' : PERIOD_TYPES.find((p) => p.value === periodType)?.placeholder}</option>
                        {options.map((o) => (
                            <option key={o.value} value={o.value}>
                                {o.label}
                            </option>
                        ))}
                    </select>
                    {periodError && <p className="mt-1 text-xs font-semibold text-red-600">{periodError}</p>}
                </div>

                <div>
                    <label htmlFor="report-project" className="mb-1 block text-xs font-bold text-ink">
                        Project
                    </label>
                    <select id="report-project" value={project} onChange={(e) => setProject(e.target.value)} className={selectClass}>
                        <option value="">All projects</option>
                        {projects.map((p) => (
                            <option key={p.value} value={p.value}>
                                {p.label}
                            </option>
                        ))}
                    </select>
                    {errors.project && <p className="mt-1 text-xs font-semibold text-red-600">{errors.project}</p>}
                </div>

                <div className="md:col-span-2 xl:col-span-1 xl:pt-5">
                    <GoldButton type="submit" disabled={processing} className="w-full xl:w-auto xl:px-6">
                        {processing ? 'Generating...' : 'Generate'}
                    </GoldButton>
                </div>
            </div>
        </form>
    );
}
