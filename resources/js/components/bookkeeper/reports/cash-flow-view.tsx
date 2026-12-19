import { router } from '@inertiajs/react';
import { ListPager } from '@/components/customer/list-parts';
import { formatDate } from '@/components/customer/project-types';
import { Pill } from '@/components/dashboard/ui';
import { money } from '../types';
import ReportHeader, { Stat } from './report-header';
import { REPORTS_URL } from './types';
import type { CashFlowData, Report, ReportQuery } from './types';

/*
 * The cash flow statement on screen: cash in (verified payments), cash out (active
 * expenses) and the net, then the transactions, one page at a time.
 */

const plural = (n: number, one: string, many: string) => `${n} ${n === 1 ? one : many}`;

export default function CashFlowView({ report, query }: { report: Report; query: ReportQuery }) {
    const d = report.data as CashFlowData;
    const t = d.transactions;

    const goTo = (page: number) =>
        router.get(
            REPORTS_URL,
            { report: query.report, period_type: query.period_type, period: query.period, ...(query.project ? { project: query.project } : {}), page },
            { only: ['report'], preserveState: true, preserveScroll: true, replace: true },
        );

    const signed = (r: CashFlowData['transactions']['rows'][number]) => `${r.direction === 'in' ? '+' : '−'}${money(r.amount)}`;

    return (
        <section className="overflow-hidden rounded-xl border border-black/10 bg-white">
            <ReportHeader report={report} query={query} />

            <div className="grid grid-cols-3 divide-x divide-black/10 border-b border-black/10 bg-cream/40">
                <Stat label="Cash in" value={money(d.cashIn)} note={plural(d.inCount, 'verified payment', 'verified payments')} valueClass="text-green-800" />
                <Stat label="Cash out" value={money(d.cashOut)} note={plural(d.outCount, 'expense', 'expenses')} valueClass="text-red-800" />
                <Stat label="Net cash flow" value={`${d.net < 0 ? '−' : ''}${money(Math.abs(d.net))}`} note="In minus out" />
            </div>

            <div className="flex flex-wrap items-center justify-between gap-1 px-4 pt-4 sm:px-5">
                <p className="text-sm font-bold text-ink">Transactions</p>
                {t.total > t.pageSize && <p className="text-xs text-ink-soft">The export has all {t.total} of them.</p>}
            </div>

            {t.total === 0 ? (
                <p className="px-6 py-12 text-center text-sm text-ink-soft">No verified payments or expenses in this period.</p>
            ) : (
                <>
                    <table className="mt-3 hidden w-full text-left text-sm md:table">
                        <thead className="bg-black/[0.03] text-xs tracking-wide text-ink-soft uppercase">
                            <tr>
                                <th className="px-4 py-3 pl-5 font-semibold">Date</th>
                                <th className="px-4 py-3 font-semibold">Description</th>
                                <th className="px-4 py-3 font-semibold">Project</th>
                                <th className="px-4 py-3 font-semibold">Type</th>
                                <th className="px-4 py-3 pr-5 text-right font-semibold">Amount</th>
                            </tr>
                        </thead>
                        <tbody>
                            {t.rows.map((r, i) => (
                                <tr key={i} className="border-t border-black/10">
                                    <td className="px-4 py-3 pl-5 whitespace-nowrap text-ink">{formatDate(r.date)}</td>
                                    <td className="px-4 py-3 break-words text-ink">{r.description}</td>
                                    <td className="px-4 py-3 whitespace-nowrap text-ink-soft">{r.code}</td>
                                    <td className="px-4 py-3">
                                        <Pill tone={r.direction === 'in' ? 'green' : 'red'} className="whitespace-nowrap">
                                            {r.direction === 'in' ? 'Cash in' : 'Cash out'}
                                        </Pill>
                                    </td>
                                    <td className={`px-4 py-3 pr-5 text-right font-semibold whitespace-nowrap ${r.direction === 'in' ? 'text-green-800' : 'text-red-800'}`}>{signed(r)}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>

                    <ul className="mt-3 divide-y divide-black/10 border-t border-black/10 md:hidden">
                        {t.rows.map((r, i) => (
                            <li key={i} className="px-4 py-3">
                                <div className="flex items-start justify-between gap-2">
                                    <span className="text-xs text-ink-soft">
                                        {formatDate(r.date)} · {r.code}
                                    </span>
                                    <span className={`font-bold whitespace-nowrap ${r.direction === 'in' ? 'text-green-800' : 'text-red-800'}`}>{signed(r)}</span>
                                </div>
                                <p className="mt-0.5 text-sm break-words text-ink">{r.description}</p>
                            </li>
                        ))}
                    </ul>

                    <ListPager page={t.page} pageSize={t.pageSize} total={t.total} onPage={goTo} />
                </>
            )}
        </section>
    );
}
