import type { BillKind, BillState } from '@/components/project-manager/billing/billing-parts';

export const PROJECTS_URL = '/bookkeeper/projects';

export type ProjectFilter = 'all' | 'planning' | 'execution' | 'completed' | 'cancelled';

export type ProjectRow = {
    id: number;
    code: string;
    title: string;
    customer: string;
    status: string;
    expenses: number;
    expenseCount: number;
};

export type ProjectPage = {
    rows: ProjectRow[];
    page: number;
    total: number;
    pageSize: number;
};

export type FolderProject = {
    id: number;
    code: string;
    title: string;
    customer: string;
    status: string;
    startDate: string | null;
    endDate: string | null;
    summary: {
        billed: number;
        billCount: number;
        collected: number;
        balance: number;
    };
};

export type Category = 'materials' | 'fabrication' | 'equipment_rental' | 'labor' | 'transportation';

export type Expense = {
    id: number;
    date: string;
    category: Category;
    categoryLabel: string;
    amount: number;
    description: string;
    receipt: { name: string; url: string } | null;
    recordedAt: string;
    recordedBy: string;
    archived: boolean;
};

export type BillPayment = {
    id: number;
    method: 'QR Ph' | 'Cash' | 'Cheque';
    reference: string | null;
    amount: number;
    paidOn: string;
    status: 'submitted' | 'verified' | 'rejected';
    receiptUrl: string | null;
};

export type Bill = {
    id: number;
    title: string;
    kind: BillKind;
    amount: number;
    dueDate: string;
    state: BillState;
    payments: BillPayment[];
};

export type HistoryEntry = {
    action: string;
    label: string;
    by: string;
    at: string;
    changes: { field: string; old: string | null; new: string | null }[];
};

export type ReceiptRules = { maxMb: number; types: string[] };

/** "₱14,250.00" */
export const money = (n: number) => `₱${n.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
