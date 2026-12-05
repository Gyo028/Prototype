import { Head, Link, router } from '@inertiajs/react';
import {
    AlertCircle,
    AlertTriangle,
    Ban,
    Banknote,
    Check,
    CheckCircle2,
    ChevronDown,
    Clock,
    Download,
    ExternalLink,
    FileText,
    FolderOpen,
    Gavel,
    History,
    ImageIcon,
    Loader2,
    Paperclip,
    Search,
    X,
    XCircle,
} from 'lucide-react';
import { useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { toast } from 'sonner';
import { Breadcrumbs } from '@/components/customer/billing-project';
import { formatDate } from '@/components/customer/project-types';
import { Field, Pill, cx, inputClass, textareaClass } from '@/components/dashboard/ui';
import { BILLING_URL, BillStatePill, peso } from '@/components/project-manager/billing/billing-parts';
import type { BillKind, BillState } from '@/components/project-manager/billing/billing-parts';
import { formatDateTime } from '@/components/project-manager/request-details';
import { PROJECTS_URL } from '@/components/project-manager/steps/step-ui';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';

/*
 * Project Manager > Billing & Payments > one bill. One container, like the customer's bill
 * page:
 *  - header: the bill, what its amount is based on and its status; beside it a band with
 *    what to do now
 *  - a payment waiting for verification: its details and receipt, with Reject and Verify
 *    in a bar that stays in view. Verify needs a valid receipt; Reject needs remarks and
 *    emails them to the customer.
 *  - a dispute: Start review, then the resolution (decision, corrected amount, new due
 *    date, remarks)
 *  - an unpaid bill: Record cash or cheque, for the full amount (a cheque also needs its
 *    number and a photo)
 *  - earlier payments, folded at the bottom
 */

type PaymentData = {
    id: number;
    code: string;
    amount: number;
    method: 'QR Ph' | 'Cash' | 'Cheque';
    reference: string | null;
    paidOn: string;
    submittedAt: string;
    status: 'submitted' | 'verified' | 'rejected';
    remarks: string | null;
    recordedBy: string | null;
    decidedAt: string | null;
    receipt: { name: string; url: string; isImage: boolean; valid: boolean } | null;
};

type DisputeData = {
    id: number;
    code: string;
    billingId: number;
    currentAmount: number;
    reason: string;
    submittedAt: string;
    status: 'Submitted' | 'Reviewed' | 'Resolved';
    proof: { name: string; url: string } | null;
    resolution: { decision: 'Upheld' | 'Rejected' | 'Adjusted'; remarks: string | null; newAmount: number; resolvedAt: string; dueDate?: string } | null;
};

export type BillPageProps = {
    project: {
        id: number;
        code: string;
        title: string;
        customer: { name: string; firstName: string; email: string | null; phone: string | null };
        projectStatus: string;
        billingUrl: string;
    };
    bill: {
        id: number;
        title: string;
        kind: BillKind;
        amount: number;
        issuedAt: string;
        dueDate: string;
        state: BillState;
        pastDue: boolean;
        basis: string | null;
        details: string | null;
        reason: string | null;
        paidOn: string | null;
    };
    pending: PaymentData | null;
    canDecide: boolean;
    history: PaymentData[];
    dispute: DisputeData | null;
    record: { canRecord: boolean; blockedReason: string | null; photo: { maxMb: number; types: string[] } };
};

export default function BillingBill({ project, bill, pending, canDecide, history, dispute, record }: BillPageProps) {
    const [rejecting, setRejecting] = useState(false);
    const [recording, setRecording] = useState(false);
    const [verifying, setVerifying] = useState(false);
    const base = `${PROJECTS_URL}/${project.id}`;
    const receiptOk = !!pending?.receipt?.valid;

    const verify = () => {
        if (!pending || verifying) return;
        router.patch(
            `${base}/payments/${pending.id}/verify`,
            {},
            {
                preserveScroll: true,
                onStart: () => setVerifying(true),
                onFinish: () => setVerifying(false),
                onSuccess: () => toast.success(`${pending.code} verified. ${project.customer.firstName} was emailed a payment confirmation.`),
                onError: (err) => toast.error(err.receipt ?? err.remarks ?? 'The payment could not be verified.'),
            },
        );
    };

    return (
        <div className="mx-auto w-full max-w-[1150px]">
            <Head title={`${bill.title} · ${project.code}`} />
            <Breadcrumbs items={[{ label: 'Billing & Payments', href: BILLING_URL }, { label: project.title, href: project.billingUrl }, { label: bill.title }]} />

            {/* overflow-clip, not overflow-hidden: the action bar is sticky. */}
            <section className="overflow-clip rounded-2xl border border-black/10 bg-white shadow-sm">
                <div className="flex flex-col border-b border-black/10 md:flex-row md:items-stretch">
                    <div className="flex min-w-0 flex-col gap-3 px-4 py-4 sm:flex-row sm:items-center sm:justify-between sm:gap-4 sm:px-5 md:w-1/2 md:shrink-0 lg:px-6">
                        <div className="min-w-0">
                            <p className="truncate text-xs font-semibold tracking-wide text-ink-soft uppercase">
                                {project.code} · {project.title}
                            </p>
                            <h1 className="mt-1 text-xl font-bold break-words text-ink sm:text-2xl">
                                {bill.title} · {peso(bill.amount)}
                            </h1>
                            <p className="mt-0.5 text-sm text-ink-soft">
                                Issued {formatDate(bill.issuedAt)}
                                {bill.state !== 'paid' && bill.state !== 'disputed' && ` · due ${formatDate(bill.dueDate)}`}
                            </p>
                            {bill.basis && <p className="text-sm text-ink-soft">{bill.basis}</p>}
                            <div className="mt-2">
                                <BillStatePill state={bill.state} />
                            </div>
                        </div>
                        <Link
                            href={`${PROJECTS_URL}/${project.id}`}
                            className="inline-flex w-full shrink-0 items-center justify-center gap-1.5 rounded-lg border border-gold bg-white px-3 py-2 text-sm font-bold whitespace-nowrap text-ink hover:bg-gold/10 sm:w-auto sm:py-1.5"
                        >
                            <FolderOpen className="size-4" /> Open project
                        </Link>
                    </div>
                    <Band bill={bill} pending={pending} dispute={dispute} firstName={project.customer.firstName} canRecord={record.canRecord} />
                </div>

                {bill.kind === 'additional_charge' && (bill.details || bill.reason) && (
                    <div className="grid gap-3 border-b border-black/10 px-4 py-3.5 sm:grid-cols-2 sm:px-5 lg:px-6">
                        {bill.details && <Fact label="What it's for" value={bill.details} />}
                        {bill.reason && <Fact label="Reason" value={bill.reason} />}
                    </div>
                )}

                {pending && (
                    <>
                        <div className="px-4 py-4 sm:px-5 lg:px-6">
                            <h2 className="mb-3 text-xs font-bold tracking-wide text-ink-soft uppercase">Payment to verify · {pending.code}</h2>
                            <div className="grid gap-4 md:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
                                <Receipt receipt={pending.receipt} />
                                <div className="grid grid-cols-2 content-start gap-x-4 gap-y-3 md:order-first">
                                    <Fact label="Amount" value={peso(pending.amount)} />
                                    <Fact label="Method" value={pending.method} />
                                    <Fact label="Reference no." value={pending.reference ?? '—'} />
                                    <Fact label="Date paid" value={formatDate(pending.paidOn)} />
                                    <Fact label="Sent" value={formatDateTime(pending.submittedAt)} wide />
                                </div>
                            </div>
                        </div>

                        {canDecide && (
                            <div className="sticky bottom-0 z-10 flex flex-col gap-3 border-t border-black/10 bg-[#fcfcfc]/95 px-4 py-3 backdrop-blur sm:flex-row sm:items-center sm:px-5 lg:px-6">
                                <p className={cx('flex-1 text-sm', receiptOk ? 'text-ink-soft' : 'font-semibold text-red-700')}>
                                    {receiptOk
                                        ? bill.kind === 'reservation_fee'
                                            ? `Verifying emails ${project.customer.firstName} a confirmation, confirms the event date and lets them book the ocular visit.`
                                            : `Verifying emails ${project.customer.firstName} a payment confirmation.`
                                        : 'No valid receipt (an image or a PDF), so it cannot be verified. Reject it so the customer can send a new one.'}
                                </p>
                                <div className="grid grid-cols-2 gap-2 sm:flex">
                                    <button
                                        type="button"
                                        onClick={() => setRejecting(true)}
                                        disabled={verifying}
                                        className="inline-flex items-center justify-center gap-1.5 rounded-lg border border-red-400 bg-white px-4 py-2 text-sm font-bold text-red-700 transition-colors hover:bg-red-50 disabled:opacity-50"
                                    >
                                        <Ban className="size-4" /> Reject payment
                                    </button>
                                    <button
                                        type="button"
                                        onClick={verify}
                                        disabled={!receiptOk || verifying}
                                        className="inline-flex items-center justify-center gap-1.5 rounded-lg bg-gold px-4 py-2 text-sm font-bold text-white transition-colors hover:bg-gold-dark disabled:cursor-not-allowed disabled:opacity-50"
                                    >
                                        {verifying ? <Loader2 className="size-4 animate-spin" /> : <Check className="size-4" />}
                                        {verifying ? 'Verifying…' : 'Verify payment'}
                                    </button>
                                </div>
                            </div>
                        )}
                    </>
                )}

                {dispute && <DisputePanel dispute={dispute} base={base} />}

                {record.canRecord && (
                    <div className="flex flex-col gap-3 border-t border-black/10 bg-[#fcfcfc] px-4 py-3 first:border-t-0 sm:flex-row sm:items-center sm:px-5 lg:px-6">
                        <p className="flex-1 text-sm text-ink-soft">Paid in person? Record it here for the full {peso(bill.amount)}. It is saved as verified and the customer gets a confirmation.</p>
                        <button
                            type="button"
                            onClick={() => setRecording(true)}
                            className="inline-flex w-full items-center justify-center gap-1.5 rounded-lg bg-gold px-4 py-2 text-sm font-bold text-white hover:bg-gold-dark sm:w-auto"
                        >
                            <Banknote className="size-4" /> Record cash or cheque
                        </button>
                    </div>
                )}

                <HistoryFold payments={history} />
            </section>

            {pending && <RejectDialog open={rejecting} onOpenChange={setRejecting} payment={pending} base={base} firstName={project.customer.firstName} />}
            {record.canRecord && <RecordDialog open={recording} onOpenChange={setRecording} bill={bill} projectId={project.id} photo={record.photo} />}
        </div>
    );
}

/* ---------------- Header band ---------------- */

function Band({
    bill,
    pending,
    dispute,
    firstName,
    canRecord,
}: {
    bill: BillPageProps['bill'];
    pending: PaymentData | null;
    dispute: DisputeData | null;
    firstName: string;
    canRecord: boolean;
}) {
    let tone = 'border-black/15 bg-black/[0.03]';
    let Icon = Clock;
    let label = 'Where things stand';
    let title: string;
    let detail: string;

    if (bill.state === 'paid') {
        tone = 'border-green-300 bg-green-50';
        Icon = CheckCircle2;
        title = bill.paidOn ? `Paid on ${formatDate(bill.paidOn)}` : 'Paid';
        detail = 'Nothing more to do on this bill.';
    } else if (pending) {
        tone = 'border-gold bg-gold/10';
        Icon = AlertCircle;
        label = 'What to do now';
        title = `Verify the payment ${firstName} sent`;
        detail = 'Check the receipt against the amount and the reference number, then verify or reject it below.';
    } else if (dispute && dispute.status !== 'Resolved') {
        tone = 'border-gold bg-gold/10';
        Icon = AlertCircle;
        label = 'What to do now';
        title = dispute.status === 'Submitted' ? `Review ${firstName}'s dispute` : 'Resolve the dispute';
        detail = 'The bill is on hold and cannot go overdue until the dispute is resolved.';
    } else if (bill.state === 'overdue') {
        tone = 'border-red-300 bg-red-50';
        Icon = XCircle;
        title = 'This bill is overdue';
        detail = bill.kind === 'reservation_fee' ? 'The reservation fee was not paid by its due date, so the project was cancelled.' : `It was due ${formatDate(bill.dueDate)}.`;
    } else {
        title = `Waiting for ${firstName} to pay by ${formatDate(bill.dueDate)}`;
        detail = canRecord ? 'Paid in person? Record the cash or cheque payment below.' : 'Nothing to do until a payment arrives.';
    }

    return (
        <div className={cx('flex min-w-0 flex-1 items-start gap-3 border-t-[3px] px-4 py-3 sm:px-5 md:items-center md:border-t-0 md:border-l-[3px] lg:px-6', tone)}>
            <Icon className={cx('mt-0.5 size-5 shrink-0 md:mt-0', bill.state === 'paid' ? 'text-green-700' : label === 'What to do now' ? 'text-gold-dark' : bill.state === 'overdue' ? 'text-red-600' : 'text-ink-soft')} />
            <div className="min-w-0">
                <p className="text-[11px] font-bold tracking-wide text-ink-soft uppercase">{label}</p>
                <p className="font-bold break-words text-ink">{title}</p>
                <p className="text-sm text-ink-soft">{detail}</p>
            </div>
        </div>
    );
}

/* ---------------- Small pieces ---------------- */

function Fact({ label, value, wide = false }: { label: string; value: ReactNode; wide?: boolean }) {
    return (
        <div className={cx('min-w-0', wide && 'col-span-2')}>
            <p className="text-xs text-ink-soft">{label}</p>
            <p className="text-sm font-semibold break-words text-ink">{value}</p>
        </div>
    );
}

/** The receipt: a large thumbnail for an image, a file tile for a PDF. */
function Receipt({ receipt }: { receipt: PaymentData['receipt'] }) {
    if (!receipt) {
        return (
            <p className="flex items-start gap-2 rounded-xl border border-dashed border-red-300 bg-red-50 p-4 text-sm text-red-800">
                <AlertTriangle className="mt-0.5 size-4 shrink-0" /> No receipt was uploaded.
            </p>
        );
    }

    return (
        <a href={receipt.url} target="_blank" rel="noopener" className={cx('group block overflow-hidden rounded-xl border', receipt.valid ? 'border-black/10 hover:border-gold' : 'border-red-300')}>
            {receipt.isImage ? (
                <img src={receipt.url} alt={`Receipt: ${receipt.name}`} loading="lazy" className="max-h-80 w-full bg-black/5 object-contain" />
            ) : (
                <div className="flex h-32 items-center justify-center bg-black/[0.03]">
                    <FileText className="size-10 text-ink-soft" />
                </div>
            )}
            <span className="flex items-center gap-2 border-t border-black/10 px-3 py-2 text-sm">
                {receipt.isImage ? <ImageIcon className="size-4 shrink-0 text-gold-dark" /> : <FileText className="size-4 shrink-0 text-gold-dark" />}
                <span className="min-w-0 flex-1 truncate font-semibold text-ink">{receipt.name}</span>
                <span className="inline-flex items-center gap-1 text-xs font-bold text-gold-dark group-hover:underline">
                    Open <ExternalLink className="size-3.5" />
                </span>
            </span>
            {!receipt.valid && <span className="block bg-red-50 px-3 py-1.5 text-xs text-red-800">This file is not an image or a PDF.</span>}
        </a>
    );
}

const STATUS_PILL = {
    verified: { label: 'Verified', tone: 'green' },
    rejected: { label: 'Rejected', tone: 'red' },
    submitted: { label: 'To verify', tone: 'yellow' },
} as const;

function HistoryFold({ payments }: { payments: PaymentData[] }) {
    const [open, setOpen] = useState(false);
    if (payments.length === 0) return null;

    return (
        <div className="border-t border-black/10 bg-neutral-50">
            <button
                type="button"
                onClick={() => setOpen((v) => !v)}
                aria-expanded={open}
                className="flex w-full items-center gap-2 px-4 py-2.5 text-left text-sm font-semibold text-ink-soft hover:text-ink sm:px-5 lg:px-6"
            >
                <History className="size-4" /> Payments ({payments.length})
                <ChevronDown className={cx('ml-auto size-4 transition', open && 'rotate-180')} />
            </button>
            {open && (
                <ul className="grid gap-2 px-4 pb-4 sm:px-5 lg:px-6">
                    {payments.map((p) => (
                        <li key={p.id} className="rounded-lg border border-black/10 bg-white px-3 py-2.5 text-sm">
                            <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                                <span className="font-bold text-ink">{p.code}</span>
                                <Pill tone={STATUS_PILL[p.status].tone}>{STATUS_PILL[p.status].label}</Pill>
                                <span className="ml-auto font-semibold text-ink">{peso(p.amount)}</span>
                            </div>
                            <p className="mt-1 text-ink-soft">
                                {p.method}
                                {p.reference && ` · ${p.method === 'Cheque' ? 'Cheque no.' : 'Ref.'} ${p.reference}`} · paid {formatDate(p.paidOn)}
                                {p.recordedBy && ` · recorded by ${p.recordedBy}`}
                            </p>
                            {p.remarks && <p className="mt-0.5 break-words text-ink">Remarks: {p.remarks}</p>}
                            {p.receipt && (
                                <a href={p.receipt.url} target="_blank" rel="noopener" className="mt-1 inline-flex items-center gap-1 text-xs font-bold text-gold-dark hover:underline">
                                    <Paperclip className="size-3.5" /> {p.method === 'Cheque' ? 'Cheque photo' : 'Receipt'}: {p.receipt.name}
                                </a>
                            )}
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}

/* ---------------- Dispute ---------------- */

const DECISION_HELP = {
    Upheld: 'The customer is right. Enter the corrected bill amount.',
    Adjusted: 'The bill is partly corrected. Enter the new bill amount.',
    Rejected: 'The dispute is not accepted. The bill amount stays the same.',
} as const;

const todayISO = () => new Date().toLocaleDateString('en-CA', { timeZone: 'Asia/Manila' });
const inDays = (n: number) => {
    const [y, m, d] = todayISO().split('-').map(Number);
    return new Date(Date.UTC(y, m - 1, d + n)).toISOString().slice(0, 10);
};

function DisputePanel({ dispute: d, base }: { dispute: DisputeData; base: string }) {
    const [decision, setDecision] = useState<'Upheld' | 'Adjusted' | 'Rejected' | ''>('');
    const [newAmount, setNewAmount] = useState('');
    const [remarks, setRemarks] = useState('');
    const [dueDate, setDueDate] = useState(() => inDays(7));
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [saving, setSaving] = useState(false);
    const needsAmount = decision === 'Upheld' || decision === 'Adjusted';

    const startReview = () =>
        router.patch(`${base}/disputes/${d.billingId}/review`, {}, { preserveScroll: true, onSuccess: () => toast.success('Review started.') });

    const resolve = () => {
        const e: Record<string, string> = {};
        if (!decision) e.decision = 'Select a decision before resolving the dispute.';
        if (needsAmount && !(Number(newAmount) >= 0 && newAmount.trim() !== '')) e.newAmount = 'Enter the corrected bill amount.';
        if (!remarks.trim()) e.remarks = 'Give your remarks to the customer.';
        if (!dueDate || dueDate < todayISO()) e.dueDate = 'Choose a new due date from today on.';
        setErrors(e);
        if (Object.keys(e).length) return;

        router.patch(
            `${base}/disputes/${d.billingId}/resolve`,
            { decision, newAmount: needsAmount ? Number(newAmount) : null, remarks: remarks.trim(), dueDate },
            {
                preserveScroll: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
                onSuccess: () => toast.success(`${d.code} resolved. The customer was emailed the result.`),
                onError: (err) => setErrors(err as Record<string, string>),
            },
        );
    };

    const tone = d.status === 'Resolved' ? 'green' : d.status === 'Reviewed' ? 'blue' : 'yellow';

    return (
        <div className="border-t border-black/10 px-4 py-4 first:border-t-0 sm:px-5 lg:px-6">
            <div className="mb-3 flex flex-wrap items-center gap-2">
                <h2 className="text-xs font-bold tracking-wide text-ink-soft uppercase">Dispute · {d.code}</h2>
                <Pill tone={tone}>{d.status}</Pill>
                <span className="text-xs text-ink-soft">Sent {formatDateTime(d.submittedAt)}</span>
            </div>
            <p className="text-sm whitespace-pre-line text-ink">{d.reason}</p>
            {d.proof && (
                <a href={d.proof.url} target="_blank" rel="noopener" className="mt-2 inline-flex items-center gap-1.5 text-sm font-bold text-gold-dark hover:underline">
                    <FileText className="size-4" /> Customer's proof: {d.proof.name}
                </a>
            )}

            {d.status === 'Submitted' && (
                <div className="mt-3 flex justify-end">
                    <button
                        type="button"
                        onClick={startReview}
                        className="inline-flex w-full items-center justify-center gap-1.5 rounded-lg bg-gold px-4 py-2 text-sm font-bold text-white hover:bg-gold-dark sm:w-auto"
                    >
                        <Search className="size-4" /> Start review
                    </button>
                </div>
            )}

            {d.status === 'Reviewed' && (
                <form
                    noValidate
                    onSubmit={(e) => {
                        e.preventDefault();
                        resolve();
                    }}
                    className="mt-4 grid gap-3 rounded-xl border border-gold/40 bg-gold/5 p-4"
                >
                    <div>
                        <div role="radiogroup" aria-label="Decision" className="flex flex-wrap gap-2">
                            {(['Upheld', 'Adjusted', 'Rejected'] as const).map((x) => (
                                <button
                                    key={x}
                                    type="button"
                                    role="radio"
                                    aria-checked={decision === x}
                                    onClick={() => setDecision(x)}
                                    className={cx(
                                        'min-h-9 rounded-lg border px-3.5 py-1.5 text-sm font-semibold transition',
                                        decision === x ? 'border-gold bg-gold text-white' : cx('bg-white text-ink hover:bg-gold/10', errors.decision ? 'border-red-500' : 'border-black/15'),
                                    )}
                                >
                                    {x}
                                </button>
                            ))}
                        </div>
                        {decision && <p className="mt-1.5 text-xs text-ink-soft">{DECISION_HELP[decision]}</p>}
                        {errors.decision && <p className="mt-1.5 text-xs text-red-600">{errors.decision}</p>}
                    </div>
                    <div className="grid gap-3 sm:grid-cols-2">
                        {needsAmount && (
                            <Field label={`Corrected amount (₱), now ${peso(d.currentAmount)}`} htmlFor="dsp-amount" required error={errors.newAmount}>
                                <input
                                    id="dsp-amount"
                                    type="number"
                                    inputMode="decimal"
                                    min={0}
                                    step="0.01"
                                    value={newAmount}
                                    onChange={(e) => setNewAmount(e.target.value)}
                                    className={cx(inputClass, errors.newAmount && 'border-red-500')}
                                />
                            </Field>
                        )}
                        <Field label="New due date" htmlFor="dsp-due" required error={errors.dueDate}>
                            <input id="dsp-due" type="date" min={todayISO()} value={dueDate} onChange={(e) => setDueDate(e.target.value)} className={cx(inputClass, errors.dueDate && 'border-red-500')} />
                        </Field>
                    </div>
                    <Field label="Remarks to the customer" htmlFor="dsp-remarks" required error={errors.remarks}>
                        <textarea
                            id="dsp-remarks"
                            maxLength={1000}
                            value={remarks}
                            onChange={(e) => setRemarks(e.target.value)}
                            placeholder="e.g. Only 2 uplights were added, so the charge was corrected to ₱3,000."
                            className={cx(textareaClass, 'min-h-20', errors.remarks && 'border-red-500')}
                        />
                    </Field>
                    <div className="flex justify-end">
                        <button
                            type="submit"
                            disabled={saving}
                            className="inline-flex w-full items-center justify-center gap-1.5 rounded-lg bg-gold px-4 py-2 text-sm font-bold text-white hover:bg-gold-dark disabled:opacity-60 sm:w-auto"
                        >
                            {saving ? <Loader2 className="size-4 animate-spin" /> : <Gavel className="size-4" />}
                            {saving ? 'Saving…' : 'Resolve dispute'}
                        </button>
                    </div>
                </form>
            )}

            {d.resolution && (
                <div className="mt-3 rounded-xl border border-green-300 bg-green-50 p-3 text-sm text-green-950">
                    <p className="font-bold">
                        {d.resolution.decision} · {formatDateTime(d.resolution.resolvedAt)}
                    </p>
                    <p>
                        Bill amount {peso(d.resolution.newAmount)}
                        {d.resolution.dueDate && `, due ${formatDate(d.resolution.dueDate)}`}.
                    </p>
                    {d.resolution.remarks && <p className="mt-0.5 whitespace-pre-line">Remarks: {d.resolution.remarks}</p>}
                </div>
            )}
        </div>
    );
}

/* ---------------- Reject pop-up ---------------- */

const REJECT_MAX = 255;

function RejectDialog({ open, onOpenChange, payment, base, firstName }: { open: boolean; onOpenChange: (o: boolean) => void; payment: PaymentData; base: string; firstName: string }) {
    const [remarks, setRemarks] = useState('');
    const [error, setError] = useState('');
    const [saving, setSaving] = useState(false);

    const submit = () => {
        if (!remarks.trim()) {
            setError('Enter the remarks first. The customer will read them.');
            return;
        }
        router.patch(
            `${base}/payments/${payment.id}/reject`,
            { remarks: remarks.trim() },
            {
                preserveScroll: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
                onSuccess: () => {
                    onOpenChange(false);
                    toast.success(`${payment.code} rejected. ${firstName} was emailed the remarks.`);
                },
                onError: (err) => setError(err.remarks ?? 'The payment could not be rejected.'),
            },
        );
    };

    return (
        <Dialog open={open} onOpenChange={(next) => !saving && onOpenChange(next)}>
            <DialogContent className="gap-0 overflow-hidden p-0 sm:max-w-md">
                <DialogHeader className="flex-row items-start gap-3 space-y-0 border-b border-black/10 px-5 py-4 pr-12 text-left">
                    <span className="inline-flex size-9 shrink-0 items-center justify-center rounded-lg bg-red-100 text-red-700">
                        <Ban className="size-5" />
                    </span>
                    <div className="min-w-0">
                        <DialogTitle>Reject {payment.code}?</DialogTitle>
                        <DialogDescription className="mt-1">
                            {firstName} will be emailed these remarks and asked to send a new payment by the due date.
                        </DialogDescription>
                    </div>
                </DialogHeader>
                <form
                    noValidate
                    onSubmit={(e) => {
                        e.preventDefault();
                        submit();
                    }}
                >
                    <div className="px-5 py-4">
                        <label htmlFor="reject-remarks" className="mb-1 block text-sm font-semibold text-ink">
                            Remarks for the customer <span className="text-red-600">*</span>
                        </label>
                        <textarea
                            id="reject-remarks"
                            autoFocus
                            maxLength={REJECT_MAX}
                            value={remarks}
                            onChange={(e) => {
                                setRemarks(e.target.value);
                                if (error) setError('');
                            }}
                            placeholder="e.g. The amount on the receipt is ₱5,000, not ₱8,550."
                            className={cx(textareaClass, 'min-h-24', error && 'border-red-500')}
                        />
                        <div className="mt-1 flex justify-between gap-3 text-xs">
                            <span className="text-red-600">{error}</span>
                            <span className="shrink-0 text-ink-soft">
                                {remarks.length} / {REJECT_MAX}
                            </span>
                        </div>
                    </div>
                    <DialogFooter className="gap-2 border-t border-black/10 px-5 py-3 sm:gap-2">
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
                            className="inline-flex items-center justify-center gap-1.5 rounded-lg bg-red-600 px-4 py-2 text-sm font-bold text-white hover:bg-red-700 disabled:opacity-60"
                        >
                            {saving ? <Loader2 className="size-4 animate-spin" /> : <Ban className="size-4" />}
                            {saving ? 'Rejecting…' : 'Reject payment'}
                        </button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

/* ---------------- Record cash or cheque pop-up ---------------- */

function RecordDialog({
    open,
    onOpenChange,
    bill,
    projectId,
    photo,
}: {
    open: boolean;
    onOpenChange: (o: boolean) => void;
    bill: BillPageProps['bill'];
    projectId: number;
    photo: { maxMb: number; types: string[] };
}) {
    const [method, setMethod] = useState<'Cash' | 'Cheque' | ''>('');
    const [paidOn, setPaidOn] = useState(todayISO);
    const [chequeNo, setChequeNo] = useState('');
    const [file, setFile] = useState<File | null>(null);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [saving, setSaving] = useState(false);
    const input = useRef<HTMLInputElement>(null);
    const cheque = method === 'Cheque';

    const submit = () => {
        const e: Record<string, string> = {};
        if (!method) e.method = 'Select the payment method.';
        if (!paidOn) e.paidOn = 'Enter the date the payment was received.';
        else if (paidOn > todayISO()) e.paidOn = 'The payment date cannot be in the future.';
        if (cheque && !chequeNo.trim()) e.chequeNo = 'Enter the cheque number.';
        if (cheque && !file) e.chequePhoto = 'Upload a photo of the cheque.';
        if (cheque && file) {
            const ext = file.name.split('.').pop()?.toLowerCase() ?? '';
            if (!photo.types.includes(ext)) e.chequePhoto = 'The cheque photo must be a JPG, PNG or PDF file.';
            else if (file.size > photo.maxMb * 1024 * 1024) e.chequePhoto = `The cheque photo must be ${photo.maxMb} MB or smaller.`;
        }
        setErrors(e);
        if (Object.keys(e).length) return;

        router.post(
            `${PROJECTS_URL}/${projectId}/payments`,
            {
                billingId: bill.id,
                method,
                paidOn,
                chequeNo: cheque ? chequeNo.trim() : null,
                ...(cheque && file ? { chequePhoto: file } : {}),
            },
            {
                preserveScroll: true,
                forceFormData: cheque,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
                onSuccess: () => {
                    onOpenChange(false);
                    toast.success(`${method} payment recorded. The customer was emailed a confirmation.`);
                },
                onError: (err) => setErrors(err as Record<string, string>),
            },
        );
    };

    const choice = (active: boolean) =>
        cx('min-h-9 rounded-lg border px-4 py-1.5 text-sm font-semibold transition', active ? 'border-gold bg-gold text-white' : cx('bg-white text-ink hover:bg-gold/10', errors.method ? 'border-red-500' : 'border-black/15'));

    return (
        <Dialog open={open} onOpenChange={(next) => !saving && onOpenChange(next)}>
            <DialogContent className="gap-0 overflow-hidden p-0 sm:max-w-md max-sm:inset-0 max-sm:h-dvh max-sm:max-w-none max-sm:translate-x-0 max-sm:translate-y-0 max-sm:rounded-none">
                <DialogHeader className="border-b border-black/10 px-5 py-4 pr-12 text-left">
                    <DialogTitle>Record a cash or cheque payment</DialogTitle>
                    <DialogDescription>
                        {bill.title} · paid in full. It is saved as verified and the customer is emailed a confirmation.
                    </DialogDescription>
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
                        {errors.target && (
                            <p role="alert" className="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">
                                {errors.target}
                            </p>
                        )}
                        <div>
                            <p className="mb-1.5 text-sm text-ink">
                                Method <span className="text-red-600">*</span>
                            </p>
                            <div role="radiogroup" aria-label="Method" className="flex gap-2">
                                {(['Cash', 'Cheque'] as const).map((m) => (
                                    <button key={m} type="button" role="radio" aria-checked={method === m} onClick={() => setMethod(m)} className={choice(method === m)}>
                                        {m}
                                    </button>
                                ))}
                            </div>
                            {errors.method && <p className="mt-1.5 text-xs text-red-600">{errors.method}</p>}
                        </div>
                        <div className="grid gap-3 sm:grid-cols-2">
                            <div>
                                <p className="text-xs text-ink-soft">Amount received</p>
                                <p className="mt-1 text-lg font-bold text-ink">{peso(bill.amount)}</p>
                                <p className="text-xs text-ink-soft">The full amount of this bill.</p>
                            </div>
                            <Field label="Date received" htmlFor="rec-date" required error={errors.paidOn}>
                                <input id="rec-date" type="date" max={todayISO()} value={paidOn} onChange={(e) => setPaidOn(e.target.value)} className={cx(inputClass, errors.paidOn && 'border-red-500')} />
                            </Field>
                        </div>
                        {cheque && (
                            <>
                                <Field label="Cheque number" htmlFor="rec-cheque" required error={errors.chequeNo}>
                                    <input
                                        id="rec-cheque"
                                        maxLength={100}
                                        value={chequeNo}
                                        onChange={(e) => setChequeNo(e.target.value)}
                                        placeholder="e.g. BDO 004512"
                                        className={cx(inputClass, errors.chequeNo && 'border-red-500')}
                                    />
                                </Field>
                                <div>
                                    <p className="mb-1 text-sm text-ink">
                                        Photo of the cheque <span className="text-red-600">*</span>
                                    </p>
                                    {file ? (
                                        <div className="flex min-w-0 items-center gap-2 rounded-lg border border-gold/50 bg-gold/5 px-3 py-2 text-sm">
                                            <ImageIcon className="size-4 shrink-0 text-gold-dark" />
                                            <span className="min-w-0 flex-1 truncate">{file.name}</span>
                                            <button
                                                type="button"
                                                aria-label="Remove the photo"
                                                onClick={() => {
                                                    setFile(null);
                                                    if (input.current) input.current.value = '';
                                                }}
                                                className="rounded p-0.5 text-ink-soft hover:bg-black/5"
                                            >
                                                <X className="size-4" />
                                            </button>
                                        </div>
                                    ) : (
                                        <label
                                            className={cx(
                                                'flex cursor-pointer items-center justify-center gap-1.5 rounded-lg border border-dashed px-3 py-3 text-sm font-semibold text-ink hover:border-gold hover:bg-gold/5',
                                                errors.chequePhoto ? 'border-red-500' : 'border-black/20',
                                            )}
                                        >
                                            <Download className="size-4 rotate-180 text-gold-dark" /> Upload or take a photo
                                            <input
                                                ref={input}
                                                type="file"
                                                accept="image/jpeg,image/png,application/pdf"
                                                capture="environment"
                                                className="sr-only"
                                                onChange={(e) => setFile(e.target.files?.[0] ?? null)}
                                            />
                                        </label>
                                    )}
                                    <p className={cx('mt-1 text-xs', errors.chequePhoto ? 'text-red-600' : 'text-ink-soft')}>
                                        {errors.chequePhoto ?? `JPG, PNG or PDF, up to ${photo.maxMb} MB.`}
                                    </p>
                                </div>
                            </>
                        )}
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
                            {saving ? <Loader2 className="size-4 animate-spin" /> : <Banknote className="size-4" />}
                            {saving ? 'Recording…' : 'Record payment'}
                        </button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
