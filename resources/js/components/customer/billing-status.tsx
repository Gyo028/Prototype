import { formatDate, peso } from '@/components/customer/project-types';
import { Pill, cx } from '@/components/dashboard/ui';
import type { PillTone } from '@/components/dashboard/ui';

/*
 * Shared by the customer's and the Project Manager's Billing & Payments tables, so both
 * read the same: one billing status per project (Billings::summary on the server), a
 * Balance cell with what is paid so far, and a Due date cell.
 *
 * Pill colours follow the other tables: yellow when it's the viewer's turn, red when
 * overdue or cancelled, green when fully paid, grey while waiting on someone else.
 */

export type BillingStatus = 'unpaid' | 'overdue' | 'under_review' | 'disputed' | 'cancelled' | 'nothing_due' | 'fully_paid';

export const BILLING_STATUS_LABELS: Record<BillingStatus, string> = {
    unpaid: 'Unpaid',
    overdue: 'Overdue',
    under_review: 'Under review',
    disputed: 'Disputed',
    nothing_due: 'Nothing due',
    fully_paid: 'Fully paid',
    cancelled: 'Cancelled',
};

/** The Filter menu of both tables: every status. "Needs action" is the quick chip. */
export const BILLING_STATUS_FILTERS: { value: 'all' | BillingStatus; label: string }[] = [
    { value: 'all', label: 'All' },
    ...(Object.keys(BILLING_STATUS_LABELS) as BillingStatus[]).map((s) => ({ value: s, label: BILLING_STATUS_LABELS[s] })),
];

function tone(status: BillingStatus, attention: boolean): PillTone {
    if (status === 'overdue' || status === 'cancelled') return 'red';
    if (status === 'fully_paid') return 'green';
    return attention ? 'yellow' : 'gray';
}

export function BillingStatusPill({ status, attention }: { status: BillingStatus; attention: boolean }) {
    return (
        <Pill tone={tone(status, attention)} className="whitespace-nowrap">
            {BILLING_STATUS_LABELS[status]}
        </Pill>
    );
}

export type BalanceData = {
    /** The contract price plus additional charges, once the contract is verified. */
    total: number | null;
    paid: number;
    remaining: number;
};

/** What is left to pay, and under it what is paid so far (with a bar once the total is known). */
export function BalanceCell({ total, paid, remaining }: BalanceData) {
    const share = total ? Math.min(100, Math.round((paid / total) * 100)) : 0;

    return (
        <>
            <span className="block font-bold whitespace-nowrap text-ink">{peso(remaining)}</span>
            <span className="block text-xs whitespace-nowrap text-ink-soft">
                {total !== null ? `Paid ${peso(paid)} of ${peso(total)}` : paid > 0 ? `Paid ${peso(paid)} so far` : 'Contract price not set yet'}
            </span>
            {total !== null && (
                <span aria-hidden className="mt-1.5 block h-1 w-full max-w-36 overflow-hidden rounded-full bg-black/10">
                    <span className={cx('block h-full rounded-full', share >= 100 ? 'bg-green-600' : 'bg-gold')} style={{ width: `${share}%` }} />
                </span>
            )}
        </>
    );
}

/** The next bill's due date, red once it has passed; a dash when nothing is due. */
export function DueDateCell({ dueDate, late }: { dueDate: string | null | undefined; late: boolean }) {
    if (!dueDate) return <span className="text-ink-soft">—</span>;

    return <span className={cx('whitespace-nowrap', late ? 'font-semibold text-red-700' : 'text-ink')}>{formatDate(dueDate)}</span>;
}
