import { Info } from 'lucide-react';
import { formatDate } from '@/components/customer/project-types';
import { Pill } from '@/components/dashboard/ui';
import type { PillTone } from '@/components/dashboard/ui';
import { BillStatePill } from '@/components/project-manager/billing/billing-parts';
import { Skeleton } from '@/components/ui/skeleton';
import { money } from './types';
import type { Bill, BillPayment } from './types';

/*
 * The project's bills and payments, view only: the Project Manager issues the bills and
 * verifies the payments.
 */

const PAYMENT_STATUS: Record<BillPayment['status'], { label: string; tone: PillTone }> = {
    submitted: { label: 'To verify', tone: 'yellow' },
    verified: { label: 'Verified', tone: 'green' },
    rejected: { label: 'Rejected', tone: 'red' },
};

function paymentLabel(p: BillPayment) {
    if (p.method === 'Cash') return 'Cash';
    if (p.method === 'Cheque') return `Cheque · No. ${p.reference ?? '—'}`;
    return `QR Ph · Ref ${p.reference ?? '—'}`;
}

function dueLine(b: Bill) {
    if (b.state === 'paid') return `Was due ${formatDate(b.dueDate)}`;
    if (b.state === 'overdue') return `Overdue since ${formatDate(b.dueDate)}`;
    return `Due ${formatDate(b.dueDate)}`;
}

export function BillsSkeleton() {
    return (
        <div className="grid gap-3">
            {[0, 1].map((i) => (
                <div key={i} className="grid gap-2 rounded-xl border border-black/10 p-4">
                    <Skeleton className="h-4 w-40" />
                    <Skeleton className="h-3 w-56" />
                </div>
            ))}
        </div>
    );
}

export default function BillsPanel({ bills }: { bills: Bill[] }) {
    return (
        <div className="grid gap-4">
            <p className="flex items-start gap-2 rounded-lg border border-black/10 bg-black/[0.02] p-3 text-xs text-ink-soft">
                <Info className="mt-0.5 size-4 shrink-0" />
                View only. The Project Manager issues the bills and verifies the payments.
            </p>

            {bills.length === 0 ? (
                <p className="py-8 text-center text-sm text-ink-soft">No bills issued for this project yet.</p>
            ) : (
                <div className="grid gap-3">
                    {bills.map((b) => (
                        <section key={b.id} className="overflow-hidden rounded-xl border border-black/10">
                            <div className="flex flex-wrap items-start justify-between gap-2 p-4">
                                <div className="min-w-0">
                                    <p className="font-bold break-words text-ink">{b.title}</p>
                                    <p className="text-xs text-ink-soft">{dueLine(b)}</p>
                                </div>
                                <div className="text-right">
                                    <p className="font-bold text-ink">{money(b.amount)}</p>
                                    <BillStatePill state={b.state} className="mt-1" />
                                </div>
                            </div>

                            {b.payments.length === 0 ? (
                                <p className="border-t border-black/10 px-4 py-2.5 text-xs text-ink-soft">No payments yet.</p>
                            ) : (
                                <ul className="divide-y divide-black/10 border-t border-black/10 bg-black/[0.02] text-sm">
                                    {b.payments.map((p) => (
                                        <li key={p.id} className="flex flex-wrap items-center justify-between gap-2 px-4 py-2.5">
                                            <span className="min-w-0">
                                                <span className="block font-semibold break-all text-ink">{paymentLabel(p)}</span>
                                                <span className="block text-xs text-ink-soft">
                                                    Paid {formatDate(p.paidOn)}
                                                    {p.receiptUrl && (
                                                        <>
                                                            {' · '}
                                                            <a href={p.receiptUrl} target="_blank" rel="noreferrer" className="font-semibold text-gold-dark hover:underline">
                                                                Receipt
                                                            </a>
                                                        </>
                                                    )}
                                                </span>
                                            </span>
                                            <span className="text-right">
                                                <span className="block font-semibold text-ink">{money(p.amount)}</span>
                                                <Pill tone={PAYMENT_STATUS[p.status].tone} className="whitespace-nowrap">
                                                    {PAYMENT_STATUS[p.status].label}
                                                </Pill>
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </section>
                    ))}
                </div>
            )}
        </div>
    );
}
