import { Download } from 'lucide-react';
import type { ReactNode } from 'react';
import { exportUrl } from './types';
import type { Report, ReportQuery } from './types';

/** The generated report's title, period and project, with its PDF and Excel exports. */
export default function ReportHeader({ report, query }: { report: Report; query: ReportQuery }) {
    const link = (format: 'pdf' | 'xlsx', label: ReactNode) => (
        <a
            href={exportUrl(format, query)}
            className="inline-flex flex-1 items-center justify-center gap-2 rounded-lg border border-black/15 bg-white px-3 py-2 text-sm font-semibold text-ink transition hover:border-gold sm:flex-none"
        >
            <Download className="size-4" /> {label}
        </a>
    );

    return (
        <div className="flex flex-wrap items-start justify-between gap-3 border-b border-black/10 p-4 sm:p-5">
            <div className="min-w-0">
                <h2 className="text-lg font-bold text-ink">{report.type === 'cash_flow' ? 'Cash flow statement' : 'Cost summary'}</h2>
                <p className="text-sm text-ink-soft">
                    {report.period.label} · {report.projectLabel}
                </p>
            </div>
            <div className="flex w-full gap-2 sm:w-auto">
                {link('pdf', 'Export PDF')}
                {link('xlsx', 'Export Excel')}
            </div>
        </div>
    );
}

export function Stat({ label, value, note, valueClass }: { label: string; value: string; note: string; valueClass?: string }) {
    return (
        <div className="min-w-0 p-3 sm:p-4">
            <p className="text-[11px] font-semibold tracking-wide text-ink-soft uppercase">{label}</p>
            <p className={`mt-0.5 truncate text-base font-bold sm:text-xl ${valueClass ?? 'text-ink'}`}>{value}</p>
            <p className="truncate text-[11px] text-ink-soft">{note}</p>
        </div>
    );
}
