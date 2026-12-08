import { Link } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';
import { formatDate } from '@/components/customer/project-types';
import { Pill, cx } from '@/components/dashboard/ui';
import type { PillTone } from '@/components/dashboard/ui';

/*
 * Pieces shared by the Project Manager's Billing & Payments pages and the bill cards on
 * the project page.
 */

export const BILLING_URL = '/project-manager/billing-payments';

/** A bill's state (Billings::state on the server). */
export type BillState = 'unpaid' | 'under_review' | 'disputed' | 'paid' | 'overdue';

export type BillKind = 'reservation_fee' | 'final_bill' | 'additional_charge';

const STATE: Record<BillState, { label: string; tone: PillTone }> = {
    under_review: { label: 'To verify', tone: 'yellow' },
    disputed: { label: 'Disputed', tone: 'red' },
    unpaid: { label: 'Unpaid', tone: 'gray' },
    overdue: { label: 'Overdue', tone: 'red' },
    paid: { label: 'Paid', tone: 'green' },
};

export function BillStatePill({ state, className }: { state: BillState; className?: string }) {
    return (
        <Pill tone={STATE[state].tone} className={cx('whitespace-nowrap', className)}>
            {STATE[state].label}
        </Pill>
    );
}

export const peso = (n: number) => `₱${n.toLocaleString('en-PH', { minimumFractionDigits: 0, maximumFractionDigits: 2 })}`;

export type BillCardData = {
    id: number;
    title: string;
    kind: BillKind;
    amount: number;
    dueDate: string;
    state: BillState;
    url: string;
};

/** "Payment to verify", "Due Dec 19", "Paid"… under a bill's amount. */
export function billLine(b: Pick<BillCardData, 'state' | 'dueDate'>) {
    switch (b.state) {
        case 'under_review':
            return 'A payment is waiting for your verification';
        case 'disputed':
            return 'Disputed by the customer';
        case 'paid':
            return 'Paid';
        case 'overdue':
            return `Was due ${formatDate(b.dueDate)}`;
        default:
            return `Due ${formatDate(b.dueDate)}`;
    }
}

/** A bill as a row-like card that opens its page in Billing & Payments (used on the project page). */
export function BillLinkCard({ bill }: { bill: BillCardData }) {
    const attention = bill.state === 'under_review' || bill.state === 'disputed';

    return (
        <Link
            href={bill.url}
            className={cx(
                'group flex min-w-0 flex-col gap-2 rounded-xl border px-4 py-3 transition sm:flex-row sm:items-center sm:gap-4',
                attention ? 'border-gold/60 bg-gold/5 hover:bg-gold/10' : 'border-black/10 bg-white hover:border-gold',
            )}
        >
            <div className="min-w-0 flex-1">
                <p className="flex flex-wrap items-center gap-2">
                    <span className="font-bold break-words text-ink">{bill.title}</span>
                    <BillStatePill state={bill.state} />
                </p>
                <p className={cx('mt-0.5 text-sm', attention ? 'font-semibold text-gold-dark' : 'text-ink-soft')}>{billLine(bill)}</p>
            </div>
            <div className="flex items-center justify-between gap-4 sm:justify-end">
                <span className="text-lg font-bold text-ink">{peso(bill.amount)}</span>
                <span className="inline-flex items-center gap-1 text-sm font-bold whitespace-nowrap text-gold-dark group-hover:underline">
                    Open bill <ArrowRight className="size-4" />
                </span>
            </div>
        </Link>
    );
}
