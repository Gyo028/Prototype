export type PeriodType = 'month' | 'quarter' | 'year';

export type PeriodOption = { value: string; label: string };

export type Period = { type: PeriodType; value: string; label: string };

export type TrendMonth = {
    key: string;
    label: string;
    fullLabel: string;
    cashIn: number;
    cashOut: number;
};

export type Finances = {
    label: string;
    previousLabel: string;
    summary: {
        cashIn: number;
        cashOut: number;
        net: number;
        previousCashIn: number;
        previousCashOut: number;
        /** Whole-number % change from the previous period; null when there is nothing to compare with. */
        cashInChange: number | null;
        cashOutChange: number | null;
    };
    trend: { label: string; months: TrendMonth[] };
    costs: {
        total: number;
        categories: { label: string; amount: number; share: number }[];
        topProjects: { code: string; title: string; total: number }[];
    };
    cashInByBill: { label: string; amount: number }[];
    collection: {
        billed: number;
        collected: number;
        unpaid: number;
        unpaidCount: number;
        overdueCount: number;
        rate: number;
    };
    statements: {
        cashFlow: string;
        costs: string;
        cashIn: string;
        collection: string;
    };
};

export type ProjectStages = {
    stages: {
        label: string;
        count: number;
        phase: 'planning' | 'execution' | 'closed';
    }[];
    ongoing: number;
    completed: number;
    statement: string;
};

export type Feedback = {
    count: number;
    average: number | null;
    breakdown: { stars: number; count: number }[];
    latest: {
        projectId: number;
        title: string;
        rating: number;
        text: string | null;
        reviewedAt: string | null;
    }[];
    statement: string;
};

export const DASHBOARD_URL = '/owner';

/** "₱412,500", or "₱412,500.50" when there are centavos. Same as the statements. */
export const peso = (n: number) => {
    const abs = Math.abs(n);
    const whole = Math.round(abs * 100) % 100 === 0;
    const text = abs.toLocaleString(
        'en-PH',
        whole
            ? { maximumFractionDigits: 0 }
            : { minimumFractionDigits: 2, maximumFractionDigits: 2 },
    );

    return `${n < 0 ? '-' : ''}₱${text}`;
};

/** Axis labels: "₱0", "₱50k", "₱1.2M". */
export const pesoShort = (n: number) => {
    if (n >= 1_000_000) return `₱${+(n / 1_000_000).toFixed(1)}M`;
    if (n >= 1_000) return `₱${+(n / 1_000).toFixed(n >= 10_000 ? 0 : 1)}k`;

    return `₱${Math.round(n)}`;
};
