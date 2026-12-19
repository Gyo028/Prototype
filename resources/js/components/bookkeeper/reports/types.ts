export const REPORTS_URL = '/bookkeeper/financial-reports';

export type ReportType = 'cash_flow' | 'cost_summary';
export type PeriodType = 'month' | 'quarter' | 'year';
export type Option = { value: string; label: string };

export type ReportQuery = {
    report: ReportType;
    period_type: PeriodType;
    period: string;
    project?: number | null;
};

export type CashFlowData = {
    cashIn: number;
    cashOut: number;
    net: number;
    inCount: number;
    outCount: number;
    transactions: {
        rows: { date: string; description: string; code: string; direction: 'in' | 'out'; amount: number }[];
        page: number;
        total: number;
        pageSize: number;
    };
};

export type CostSummaryData = {
    total: number;
    count: number;
    projectCount: number;
    categories: { label: string; amount: number; share: number }[];
    projects: { code: string; title: string; status: string; total: number; categories: { label: string; amount: number }[] }[];
};

export type Report = {
    type: ReportType;
    title: string;
    period: { label: string; heading: string; dates: string; slug: string };
    projectLabel: string;
    generatedAt: string;
    generatedBy: string;
    data: CashFlowData | CostSummaryData;
};

/** The export link for the report on screen. */
export function exportUrl(format: 'pdf' | 'xlsx', query: ReportQuery) {
    const params = new URLSearchParams({ report: query.report, period_type: query.period_type, period: query.period });
    if (query.project) params.set('project', String(query.project));
    return `${REPORTS_URL}/export/${format}?${params.toString()}`;
}
