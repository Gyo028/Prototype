import { Head } from '@inertiajs/react';
import { FileText } from 'lucide-react';
import CashFlowView from '@/components/bookkeeper/reports/cash-flow-view';
import CostSummaryView from '@/components/bookkeeper/reports/cost-summary-view';
import ReportOptions from '@/components/bookkeeper/reports/report-options';
import type { Option, PeriodType, Report, ReportQuery } from '@/components/bookkeeper/reports/types';
import { PageHeader } from '@/components/dashboard/ui';
import BookkeeperLayout from '@/layouts/bookkeeper-layout';

type Props = {
    periods: Record<PeriodType, Option[]>;
    projects: { value: number; label: string }[];
    query: ReportQuery | null;
    report: Report | null;
};

export default function FinancialReports({ periods, projects, query, report }: Props) {
    return (
        <BookkeeperLayout>
            <Head title="Financial Reports" />
            <div className="mx-auto w-full max-w-[1150px]">
                <PageHeader title="Financial Reports" description="Choose a report and a period, generate it, then export it as PDF or Excel." />

                <ReportOptions periods={periods} projects={projects} query={query} />

                <div className="mt-5">
                    {report && query ? (
                        report.type === 'cash_flow' ? (
                            <CashFlowView report={report} query={query} />
                        ) : (
                            <CostSummaryView report={report} query={query} />
                        )
                    ) : (
                        <section className="rounded-xl border border-dashed border-black/20 bg-white px-6 py-16 text-center">
                            <FileText className="mx-auto size-10 text-ink-soft/60" strokeWidth={1.5} />
                            <p className="mt-3 font-bold text-ink">No report yet</p>
                            <p className="mt-1 text-sm text-ink-soft">Pick a report and a period above, then select Generate.</p>
                        </section>
                    )}
                </div>
            </div>
        </BookkeeperLayout>
    );
}
