import { Head, Link, router } from '@inertiajs/react';
import { FolderOpen, Loader2, Plus, ReceiptText } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { Breadcrumbs } from '@/components/customer/billing-project';
import { formatDate } from '@/components/customer/project-types';
import { Field, Pill, cx, inputClass, textareaClass } from '@/components/dashboard/ui';
import { BILLING_URL, BillStatePill, peso } from '@/components/project-manager/billing/billing-parts';
import type { BillKind, BillState } from '@/components/project-manager/billing/billing-parts';
import { PROJECTS_URL } from '@/components/project-manager/steps/step-ui';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';

/*
 * Project Manager > Billing & Payments > one project, like the customer's: three figures
 * (contract price, paid, remaining) and its bills, oldest first. A row opens the bill,
 * where payments are verified or recorded and disputes are handled. Additional charge
 * (once the contract is verified) issues a new bill for a cost outside the approved
 * quotation.
 */

export type ProjectBilling = {
    id: number;
    code: string;
    title: string;
    customer: string;
    projectStatus: string;
    contractPrice: number | null;
    paid: number;
    remaining: number;
    bills: { id: number; title: string; kind: BillKind; amount: number; issuedAt: string; dueDate: string; state: BillState; url: string }[];
    canAddCharge: boolean;
    chargeBlockedReason: string | null;
};

export default function BillingProject({ project: p }: { project: ProjectBilling }) {
    const [charging, setCharging] = useState(false);

    return (
        <div className="mx-auto w-full max-w-[1150px]">
            <Head title={`${p.code} · Billing & Payments`} />
            <Breadcrumbs items={[{ label: 'Billing & Payments', href: BILLING_URL }, { label: p.title }]} />

            <section className="overflow-hidden rounded-2xl border border-black/10 bg-white shadow-sm">
                <div className="flex flex-col gap-3 px-4 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-5 lg:px-6">
                    <div className="min-w-0">
                        <p className="truncate text-xs font-semibold tracking-wide text-ink-soft uppercase">
                            {p.code} · {p.customer}
                        </p>
                        <h1 className="mt-1 flex flex-wrap items-center gap-2 text-xl font-bold break-words text-ink sm:text-2xl">
                            {p.title}
                            <Pill tone="blue" className="text-xs whitespace-nowrap">
                                {p.projectStatus}
                            </Pill>
                        </h1>
                    </div>
                    <div className="grid grid-cols-2 gap-2 sm:flex">
                        <Link
                            href={`${PROJECTS_URL}/${p.id}`}
                            className="inline-flex items-center justify-center gap-1.5 rounded-lg border border-gold bg-white px-3 py-2 text-sm font-bold whitespace-nowrap text-ink hover:bg-gold/10 sm:py-1.5"
                        >
                            <FolderOpen className="size-4" /> Open project
                        </Link>
                        <button
                            type="button"
                            onClick={() => setCharging(true)}
                            disabled={!p.canAddCharge}
                            title={p.chargeBlockedReason ?? undefined}
                            className="inline-flex items-center justify-center gap-1.5 rounded-lg border border-gold bg-white px-3 py-2 text-sm font-bold whitespace-nowrap text-ink hover:bg-gold/10 disabled:cursor-not-allowed disabled:border-black/10 disabled:text-ink-soft disabled:hover:bg-white sm:py-1.5"
                        >
                            <Plus className="size-4" /> Additional charge
                        </button>
                    </div>
                </div>

                {/* Three short figures: one row on every screen. */}
                <dl className="grid grid-cols-3 gap-3 border-y border-black/10 bg-black/[0.015] px-4 py-4 text-sm sm:gap-4 sm:px-5 lg:px-6">
                    <div>
                        <dt className="text-xs text-ink-soft">Contract price</dt>
                        <dd className="text-base font-bold text-ink sm:text-xl">{p.contractPrice !== null ? peso(p.contractPrice) : '—'}</dd>
                    </div>
                    <div>
                        <dt className="text-xs text-ink-soft">Paid</dt>
                        <dd className="text-base font-bold text-ink sm:text-xl">{peso(p.paid)}</dd>
                    </div>
                    <div>
                        <dt className="text-xs text-ink-soft">Remaining</dt>
                        <dd className="text-base font-bold text-ink sm:text-xl">{peso(p.remaining)}</dd>
                    </div>
                </dl>

                {/* Bills: a table from tablets up, cards on phones. */}
                <table className="hidden w-full text-left text-sm md:table">
                    <thead className="bg-black/[0.03] text-xs tracking-wide text-ink-soft uppercase">
                        <tr>
                            <th className="px-4 py-3 pl-5 font-semibold lg:pl-6">Bill</th>
                            <th className="px-4 py-3 font-semibold">Issued</th>
                            <th className="px-4 py-3 font-semibold">Due</th>
                            <th className="px-4 py-3 text-right font-semibold">Amount</th>
                            <th className="px-4 py-3 pr-5 font-semibold lg:pr-6">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        {p.bills.map((b) => (
                            <tr key={b.id} className="cursor-pointer border-t border-black/10 transition hover:bg-gold/5" onClick={() => router.visit(b.url)}>
                                <td className="px-4 py-3 pl-5 lg:pl-6">
                                    <Link href={b.url} onClick={(e) => e.stopPropagation()} className="font-bold text-ink hover:underline">
                                        {b.title}
                                    </Link>
                                </td>
                                <td className="px-4 py-3 whitespace-nowrap text-ink-soft">{formatDate(b.issuedAt)}</td>
                                <td className="px-4 py-3 whitespace-nowrap text-ink">{b.state === 'paid' ? '—' : b.state === 'disputed' ? 'On hold' : formatDate(b.dueDate)}</td>
                                <td className="px-4 py-3 text-right font-semibold whitespace-nowrap text-ink">{peso(b.amount)}</td>
                                <td className="px-4 py-3 pr-5 lg:pr-6">
                                    <BillStatePill state={b.state} />
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
                <ul className="divide-y divide-black/10 border-t border-black/10 md:hidden">
                    {p.bills.map((b) => (
                        <li key={b.id}>
                            <Link href={b.url} className="flex items-center gap-3 px-4 py-3 active:bg-gold/5">
                                <div className="min-w-0 flex-1">
                                    <p className="font-bold break-words text-ink">{b.title}</p>
                                    <p className="text-xs text-ink-soft">
                                        {b.state === 'paid' ? 'Paid' : b.state === 'disputed' ? 'On hold' : `Due ${formatDate(b.dueDate)}`} · {peso(b.amount)}
                                    </p>
                                </div>
                                <BillStatePill state={b.state} />
                            </Link>
                        </li>
                    ))}
                </ul>

                {p.bills.length < 2 && (
                    <p className="flex items-start gap-2 border-t border-black/10 px-4 py-3 text-xs text-ink-soft sm:px-5 lg:px-6">
                        <ReceiptText className="mt-px size-3.5 shrink-0" />
                        The final bill is issued when the customer signs the contract. Additional charges can be added once the contract is verified.
                    </p>
                )}
            </section>

            <ChargeDialog projectId={p.id} open={charging} onOpenChange={setCharging} />
        </div>
    );
}

/** A cost outside the approved quotation, billed as an additional charge (due 7 days later). */
function ChargeDialog({ projectId, open, onOpenChange }: { projectId: number; open: boolean; onOpenChange: (open: boolean) => void }) {
    const [details, setDetails] = useState('');
    const [amount, setAmount] = useState('');
    const [reason, setReason] = useState('');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [saving, setSaving] = useState(false);

    const submit = () => {
        const e: Record<string, string> = {};
        if (!(Number(amount) > 0)) e.amount = 'Enter the amount of the additional charge.';
        if (!reason.trim()) e.reason = 'Give the reason for the additional charge.';
        setErrors(e);
        if (Object.keys(e).length) return;

        router.post(
            `${PROJECTS_URL}/${projectId}/additional-charges`,
            { description: details.trim() || null, amount: Number(amount), reason: reason.trim() },
            {
                preserveScroll: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
                onSuccess: () => {
                    onOpenChange(false);
                    setDetails('');
                    setAmount('');
                    setReason('');
                    toast.success('Additional charge issued to the customer.');
                },
                onError: (err) => setErrors(err as Record<string, string>),
            },
        );
    };

    return (
        <Dialog open={open} onOpenChange={(next) => !saving && onOpenChange(next)}>
            <DialogContent className="gap-0 overflow-hidden p-0 sm:max-w-md max-sm:inset-0 max-sm:h-dvh max-sm:max-w-none max-sm:translate-x-0 max-sm:translate-y-0 max-sm:rounded-none">
                <DialogHeader className="border-b border-black/10 px-5 py-4 pr-12 text-left">
                    <DialogTitle>Add an additional charge</DialogTitle>
                    <DialogDescription>For a cost outside the approved quotation. The customer is billed right away, due in 7 days.</DialogDescription>
                </DialogHeader>
                <form
                    noValidate
                    onSubmit={(e) => {
                        e.preventDefault();
                        submit();
                    }}
                    className="flex min-h-0 flex-1 flex-col"
                >
                    <div className="grid gap-3 overflow-y-auto px-5 py-4">
                        <Field label="What it's for (optional)" htmlFor="charge-details">
                            <input id="charge-details" maxLength={100} value={details} onChange={(e) => setDetails(e.target.value)} placeholder="e.g. Extra uplights" className={inputClass} />
                        </Field>
                        <Field label="Amount (₱)" htmlFor="charge-amount" required error={errors.amount}>
                            <input
                                id="charge-amount"
                                type="number"
                                inputMode="decimal"
                                min={0}
                                step="0.01"
                                value={amount}
                                onChange={(e) => setAmount(e.target.value)}
                                className={cx(inputClass, errors.amount && 'border-red-500')}
                            />
                        </Field>
                        <Field label="Reason" htmlFor="charge-reason" required error={errors.reason}>
                            <textarea
                                id="charge-reason"
                                maxLength={140}
                                value={reason}
                                onChange={(e) => setReason(e.target.value)}
                                placeholder="e.g. The customer asked for 4 more uplights on the day."
                                className={cx(textareaClass, 'min-h-20', errors.reason && 'border-red-500')}
                            />
                        </Field>
                    </div>
                    <DialogFooter className="mt-auto gap-2 border-t border-black/10 px-5 py-3 sm:gap-2">
                        <button
                            type="button"
                            onClick={() => onOpenChange(false)}
                            disabled={saving}
                            className="inline-flex items-center justify-center rounded-lg border border-black/15 bg-white px-4 py-2 text-sm font-bold text-ink hover:bg-black/[0.03] disabled:opacity-50"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            disabled={saving}
                            className="inline-flex items-center justify-center gap-1.5 rounded-lg bg-gold px-4 py-2 text-sm font-bold text-white hover:bg-gold-dark disabled:opacity-60"
                        >
                            {saving && <Loader2 className="size-4 animate-spin" />}
                            {saving ? 'Issuing…' : 'Issue charge'}
                        </button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
