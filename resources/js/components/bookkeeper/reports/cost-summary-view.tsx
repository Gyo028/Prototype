import { ChevronRight } from 'lucide-react';
import { Pill, cx } from '@/components/dashboard/ui';
import { projectStatusTone } from '@/components/project-manager/project-status';
import type { ProjectStatus } from '@/data/project-manager/projects';
import { money } from '../types';
import ReportHeader, { Stat } from './report-header';
import type { CostSummaryData, Report, ReportQuery } from './types';

/*
 * The cost summary on screen: active expenses by category, and by project with each
 * project's categories behind a disclosure. Costs only.
 */

const BAR: Record<string, string> = {
    Materials: 'bg-neutral-800',
    Fabrication: 'bg-yellow-400',
    'Equipment rental': 'bg-blue-500',
    Labor: 'bg-green-600',
    Transportation: 'bg-purple-500',
};

export default function CostSummaryView({ report, query }: { report: Report; query: ReportQuery }) {
    const d = report.data as CostSummaryData;
    const largest = d.categories[0];
    const max = Math.max(1, ...d.categories.map((c) => c.amount));

    return (
        <section className="overflow-hidden rounded-xl border border-black/10 bg-white">
            <ReportHeader report={report} query={query} />

            <div className="grid grid-cols-3 divide-x divide-black/10 border-b border-black/10 bg-cream/40">
                <Stat label="Total cost" value={money(d.total)} note={`${d.count} ${d.count === 1 ? 'expense' : 'expenses'}`} />
                <Stat label="Projects" value={String(d.projectCount)} note="with costs this period" />
                <Stat label="Largest category" value={d.total > 0 && largest ? largest.label : '—'} note={d.total > 0 && largest ? `${largest.share}% of costs` : 'No costs yet'} />
            </div>

            {d.count === 0 ? (
                <p className="px-6 py-12 text-center text-sm text-ink-soft">No expenses in this period.</p>
            ) : (
                <div className="grid lg:grid-cols-[minmax(0,1fr)_minmax(0,1.6fr)] lg:divide-x lg:divide-black/10">
                    <div className="p-4 sm:p-5">
                        <p className="text-sm font-bold text-ink">By category</p>
                        <ul className="mt-3 space-y-3">
                            {d.categories.map((c) => (
                                <li key={c.label}>
                                    <div className="flex items-baseline justify-between gap-2 text-sm">
                                        <span className="font-semibold text-ink">{c.label}</span>
                                        <span>
                                            <span className="font-bold text-ink">{money(c.amount)}</span> <span className="text-xs text-ink-soft">{c.share}%</span>
                                        </span>
                                    </div>
                                    <div className="mt-1 h-2 rounded-full bg-black/[0.06]">
                                        <div className={cx('h-2 rounded-full', BAR[c.label] ?? 'bg-gold')} style={{ width: `${(c.amount / max) * 100}%` }} />
                                    </div>
                                </li>
                            ))}
                            <li className="flex justify-between border-t border-black/10 pt-3 text-sm font-bold text-ink">
                                <span>Total</span>
                                <span>{money(d.total)}</span>
                            </li>
                        </ul>
                    </div>

                    <div className="border-t border-black/10 p-4 sm:p-5 lg:border-t-0">
                        <p className="text-sm font-bold text-ink">By project</p>
                        <ul className="mt-3 divide-y divide-black/10 rounded-lg border border-black/10">
                            {d.projects.map((p, i) => (
                                <li key={p.code}>
                                    <details open={i === 0} className="group">
                                        <summary className="flex cursor-pointer list-none items-center gap-3 px-4 py-3 hover:bg-black/[0.02] [&::-webkit-details-marker]:hidden">
                                            <ChevronRight className="size-4 shrink-0 text-ink-soft transition group-open:rotate-90" />
                                            <span className="min-w-0 flex-1">
                                                <span className="block truncate text-sm font-bold text-ink">{p.title}</span>
                                                <span className="mt-0.5 flex flex-wrap items-center gap-1.5 text-xs text-ink-soft">
                                                    {p.code}
                                                    <Pill tone={projectStatusTone[p.status as ProjectStatus] ?? 'gray'} className="px-1.5! py-0! text-[10px]!">
                                                        {p.status}
                                                    </Pill>
                                                </span>
                                            </span>
                                            <span className="font-bold whitespace-nowrap text-ink">{money(p.total)}</span>
                                        </summary>
                                        <ul className="space-y-1.5 border-t border-black/10 bg-black/[0.02] px-4 py-3 pl-11 text-sm">
                                            {p.categories
                                                .filter((c) => c.amount > 0)
                                                .map((c) => (
                                                    <li key={c.label} className="flex justify-between gap-2">
                                                        <span className="text-ink-soft">{c.label}</span>
                                                        <span className="text-ink">{money(c.amount)}</span>
                                                    </li>
                                                ))}
                                        </ul>
                                    </details>
                                </li>
                            ))}
                            <li className="flex justify-between px-4 py-3 text-sm font-bold text-ink">
                                <span>
                                    Total, {d.projectCount} {d.projectCount === 1 ? 'project' : 'projects'}
                                </span>
                                <span>{money(d.total)}</span>
                            </li>
                        </ul>
                    </div>
                </div>
            )}
        </section>
    );
}
