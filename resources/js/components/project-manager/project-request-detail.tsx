import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, ArrowRight, Ban, CalendarDays, Check, CheckCircle2, Clock, LayoutGrid, Loader2, Mail, Paperclip, Phone, User, XCircle } from 'lucide-react';
import { useState } from 'react';
import type { ComponentType, ReactNode } from 'react';
import { toast } from 'sonner';
import { budgetLabel, formatDate, formatTime, formatWhen, peso, requestedNote } from '@/components/customer/project-types';
import type { RequestDetail, RequestLayout } from '@/components/customer/project-types';
import { Description, LayoutAndQuotation, Pairs, RequestFiles, spanDays } from '@/components/customer/request-details';
import { Pill, cx } from '@/components/dashboard/ui';
import { REQUESTS_URL } from '@/components/project-manager/project-request-review';
import { formatDateTime } from '@/components/project-manager/request-details';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import VenueLink from '@/components/venue-link';

/*
 * Project Manager > Service Requests > one request.
 *
 * Laid out like the customer's request page: the header (code, title, status,
 * who sent it and how to reach them) with a band beside it, then the request in
 * tabs that follow the customer's request form:
 *   - Standard: Event details · Services and layout · Notes and files
 *   - Custom:   Project details · Notes and files
 *
 * While pending, Approve and Reject sit in a bar under the tabs that stays in
 * view while scrolling. Approve saves at once; Reject opens a pop-up where the
 * remarks for the customer are required. Once decided, the band shows the result.
 */

export type RequestPageProps = {
    request: RequestDetail;
    layout: RequestLayout | null;
    customer: { name: string; email: string; phone: string | null };
    submittedAt: string;
    decision: { status: 'approved' | 'rejected'; remarks: string | null; decidedBy: string | null; decidedAt: string | null } | null;
    project: { id: number; code: string } | null;
    /** The Owner's read-only copy: where the back link goes (their project page) instead of Service Requests. */
    backTo?: { href: string; label: string };
};

type TabKey = 'details' | 'services' | 'notes';

const REMARKS_MAX = 1000;

/** Common reasons; clicking one adds its sentence to the remarks. */
const REJECT_REASONS: { label: string; text: string }[] = [
    { label: 'Venue outside our service area', text: 'The venue is outside our service area.' },
    { label: 'Budget too low for the setup', text: 'The budget does not cover the setup requested for this guest count.' },
    { label: 'Details incomplete or unclear', text: 'Some event details are incomplete or unclear. Please send a new request with the complete details.' },
    { label: 'Requested setup not something we offer', text: 'The requested setup is not one of the services we offer.' },
];

export default function ProjectRequestDetail({ request: r, layout, customer, submittedAt, decision, project, backTo }: RequestPageProps) {
    const custom = r.requestType === 'custom';
    const pending = decision === null;
    const [tab, setTab] = useState<TabKey>('details');
    const [approving, setApproving] = useState(false);
    const [rejectOpen, setRejectOpen] = useState(false);

    const tabs: { key: TabKey; label: string; icon: ComponentType<{ className?: string }> }[] = custom
        ? [
              { key: 'details', label: 'Project details', icon: CalendarDays },
              { key: 'notes', label: `Notes and files (${r.files.length})`, icon: Paperclip },
          ]
        : [
              { key: 'details', label: 'Event details', icon: CalendarDays },
              { key: 'services', label: 'Services and layout', icon: LayoutGrid },
              { key: 'notes', label: `Notes and files (${r.files.length})`, icon: Paperclip },
          ];

    const approve = () => {
        if (approving) return;
        router.patch(
            `${REQUESTS_URL}/${r.id}/approve`,
            { remarks: null },
            {
                preserveScroll: true,
                onStart: () => setApproving(true),
                onFinish: () => setApproving(false),
                onSuccess: (page) => {
                    const code = (page.props as unknown as Partial<RequestPageProps>).project?.code;
                    toast.success(code ? `Request approved. ${code} created.` : 'Request approved.');
                },
                onError: (errors) => toast.error(errors.remarks ?? 'The approval could not be saved. Please try again.'),
            },
        );
    };

    return (
        <div className="mx-auto w-full max-w-[1150px]">
            <Head title={`${r.code} · ${backTo ? 'Project details' : 'Service Requests'}`} />

            <Link href={backTo?.href ?? REQUESTS_URL} className="mb-4 inline-flex items-center gap-1.5 text-sm font-bold text-gold-dark hover:underline">
                <ArrowLeft className="size-4" /> {backTo?.label ?? 'Service Requests'}
            </Link>

            {/* overflow-clip, not overflow-hidden: the action bar is sticky. */}
            <section className="overflow-clip rounded-2xl border border-black/10 bg-white shadow-sm">
                {/* Header on the left, the band beside it (under it on phones). */}
                <div className="flex flex-col border-b border-black/10 md:flex-row md:items-stretch">
                    <div className="min-w-0 px-4 py-4 sm:px-5 md:w-1/2 md:shrink-0 lg:px-6">
                        <p className="text-xs font-semibold tracking-wide text-ink-soft uppercase">
                            {r.code} · {custom ? 'Custom project' : 'Standard event styling'}
                        </p>
                        <div className="mt-1 flex flex-wrap items-center gap-2">
                            <h1 className="text-xl font-bold break-words text-ink sm:text-2xl">{r.title}</h1>
                            <StatusPill status={decision?.status ?? 'pending'} />
                        </div>
                        <p className="mt-1 text-sm text-ink-soft">Submitted {formatDateTime(submittedAt)} by</p>
                        <ul className="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-sm">
                            <li className="inline-flex min-w-0 items-center gap-1.5 font-semibold text-ink">
                                <User className="size-4 shrink-0 text-ink-soft" /> {customer.name}
                            </li>
                            {customer.email && (
                                <li className="min-w-0">
                                    <a href={`mailto:${customer.email}`} className="inline-flex max-w-full items-center gap-1.5 text-gold-dark hover:underline">
                                        <Mail className="size-4 shrink-0" />
                                        <span className="truncate">{customer.email}</span>
                                    </a>
                                </li>
                            )}
                            {customer.phone && (
                                <li>
                                    <a href={`tel:${customer.phone}`} className="inline-flex items-center gap-1.5 text-ink hover:underline">
                                        <Phone className="size-4 shrink-0 text-ink-soft" /> {customer.phone}
                                    </a>
                                </li>
                            )}
                        </ul>
                    </div>
                    <HeaderBand decision={decision} project={backTo ? null : project} submittedAt={submittedAt} />
                </div>

                {/* Tabs, in the order of the customer's request form. */}
                <div role="tablist" aria-label="Request details" className="flex overflow-x-auto border-b border-black/10 px-2 sm:px-3 lg:px-4">
                    {tabs.map((t) => (
                        <button
                            key={t.key}
                            type="button"
                            role="tab"
                            aria-selected={tab === t.key}
                            onClick={() => setTab(t.key)}
                            className={cx(
                                '-mb-px inline-flex shrink-0 items-center gap-1.5 border-b-2 px-3 py-3 text-sm font-bold whitespace-nowrap',
                                tab === t.key ? 'border-gold text-ink' : 'border-transparent text-ink-soft hover:text-ink',
                            )}
                        >
                            <t.icon className="size-4" /> {t.label}
                        </button>
                    ))}
                </div>

                <div role="tabpanel">
                    {tab === 'details' && <DetailsTab request={r} />}
                    {tab === 'services' && !custom && (
                        <Part title="Initial layout and quotation">
                            <div className="grid gap-5">
                                <LayoutAndQuotation request={r} layout={layout} staff />
                            </div>
                        </Part>
                    )}
                    {tab === 'notes' && (
                        <>
                            <Part title="Description">
                                <Description text={r.description} />
                            </Part>
                            <Part title={`Reference files (${r.files.length})`}>
                                <RequestFiles files={r.files} />
                            </Part>
                        </>
                    )}
                </div>

                {/* The decision, under the content; stays in view while scrolling. */}
                {pending && (
                    <div className="sticky bottom-0 z-10 flex flex-col gap-3 border-t border-black/10 bg-[#fcfcfc]/95 px-4 py-3 backdrop-blur sm:flex-row sm:items-center sm:px-5 lg:px-6">
                        <p className="flex-1 text-sm text-ink-soft">
                            Checked {custom ? 'both tabs' : 'all three tabs'}? Approve to start the project, or reject it with remarks for the customer.
                        </p>
                        <div className="grid grid-cols-2 gap-2 sm:flex">
                            <button
                                type="button"
                                onClick={() => setRejectOpen(true)}
                                disabled={approving}
                                className="inline-flex items-center justify-center gap-1.5 rounded-lg border border-red-400 bg-white px-4 py-2 text-sm font-bold text-red-700 transition-colors hover:border-red-500 hover:bg-red-50 focus-visible:ring-2 focus-visible:ring-red-300 focus-visible:outline-none disabled:opacity-50"
                            >
                                <Ban className="size-4" /> Reject request
                            </button>
                            <button
                                type="button"
                                onClick={approve}
                                disabled={approving}
                                className="inline-flex items-center justify-center gap-1.5 rounded-lg bg-gold px-4 py-2 text-sm font-bold text-white transition-colors hover:bg-gold-dark focus-visible:ring-2 focus-visible:ring-gold/50 focus-visible:outline-none disabled:opacity-60"
                            >
                                {approving ? <Loader2 className="size-4 animate-spin" /> : <Check className="size-4" />}
                                {approving ? 'Approving…' : 'Approve request'}
                            </button>
                        </div>
                    </div>
                )}
            </section>

            {pending && <RejectDialog open={rejectOpen} onOpenChange={setRejectOpen} request={r} customerName={customer.name} />}
        </div>
    );
}

/* ---------------- Header ---------------- */

function StatusPill({ status }: { status: 'pending' | 'approved' | 'rejected' }) {
    const tone = status === 'approved' ? 'green' : status === 'rejected' ? 'red' : 'yellow';
    return (
        <Pill tone={tone} className="whitespace-nowrap">
            {status.charAt(0).toUpperCase() + status.slice(1)}
        </Pill>
    );
}

/** "today", "yesterday" or "3 days ago", from when the request was sent. */
function sentAgo(iso: string) {
    const days = Math.floor((Date.now() - new Date(iso).getTime()) / 86_400_000);
    return days <= 0 ? 'today' : days === 1 ? 'yesterday' : `${days} days ago`;
}

function HeaderBand({ decision, project, submittedAt }: Pick<RequestPageProps, 'decision' | 'project' | 'submittedAt'>) {
    const tone = decision?.status === 'approved' ? 'green' : decision?.status === 'rejected' ? 'red' : 'gold';
    const Icon = tone === 'green' ? CheckCircle2 : tone === 'red' ? XCircle : Clock;
    const when = decision?.decidedAt ? formatDateTime(decision.decidedAt) : null;

    return (
        <div
            className={cx(
                'flex min-w-0 flex-1 items-start gap-3 border-t-[3px] px-4 py-3 sm:px-5 md:items-center md:border-t-0 md:border-l-[3px] lg:px-6',
                tone === 'green' && 'border-green-300 bg-green-50',
                tone === 'red' && 'border-red-300 bg-red-50',
                tone === 'gold' && 'border-gold/60 bg-gold/10',
            )}
        >
            <Icon className={cx('mt-0.5 size-5 shrink-0 md:mt-0', tone === 'green' ? 'text-green-700' : tone === 'red' ? 'text-red-600' : 'text-gold-dark')} />
            <div className="min-w-0">
                {decision === null ? (
                    <>
                        <p className="text-[11px] font-bold tracking-wide text-gold-dark uppercase">What to do now</p>
                        <p className="font-bold text-ink">Review this request</p>
                        <p className="text-sm text-ink-soft">Check the tabs, then approve or reject it at the bottom of the page. Sent {sentAgo(submittedAt)}.</p>
                    </>
                ) : decision.status === 'approved' ? (
                    <>
                        <p className="text-[11px] font-bold tracking-wide text-green-700 uppercase">Approved</p>
                        <p className="font-bold text-ink">
                            Approved{when && ` ${when}`}
                            {decision.decidedBy && ` by ${decision.decidedBy}`}
                        </p>
                        {decision.remarks && <p className="text-sm break-words text-ink-soft">Remarks: {decision.remarks}</p>}
                        {project && (
                            <Link
                                href={`/project-manager/projects/${project.id}`}
                                className="mt-2 inline-flex items-center gap-1.5 rounded-lg bg-gold px-3 py-1.5 text-sm font-bold text-white hover:bg-gold-dark"
                            >
                                Open project {project.code} <ArrowRight className="size-4" />
                            </Link>
                        )}
                    </>
                ) : (
                    <>
                        <p className="text-[11px] font-bold tracking-wide text-red-700 uppercase">Rejected</p>
                        <p className="font-bold text-ink">
                            Rejected{when && ` ${when}`}
                            {decision.decidedBy && ` by ${decision.decidedBy}`}
                        </p>
                        {decision.remarks && <p className="text-sm break-words whitespace-pre-line text-ink-soft">Remarks: {decision.remarks}</p>}
                        <p className="text-xs text-red-800">The customer was emailed these remarks.</p>
                    </>
                )}
            </div>
        </div>
    );
}

/* ---------------- Tabs ---------------- */

/** Event (or Project), then Venue and budget with the reservation fee due if approved. */
function DetailsTab({ request: r }: { request: RequestDetail }) {
    const custom = r.requestType === 'custom';
    const days = spanDays(r.startDate, r.endDate);
    // The basis is worded for the customer ("your budget"); reword it for staff.
    const basis = r.reservationFeeBasis.replace(/^your /, "the customer's ");

    return (
        <>
            {custom ? (
                <Part title="Project">
                    <Pairs
                        rows={[
                            ['Project title', r.projectTitle ?? '—'],
                            [days === 1 ? 'Date' : 'Dates', formatWhen(r), requestedNote(r, 'date')],
                            ['Length', `${days} ${days === 1 ? 'day' : 'days'}`],
                        ]}
                        columns={3}
                    />
                </Part>
            ) : (
                <Part title="Event">
                    <Pairs
                        rows={[
                            ['Event type', r.eventType ?? '—'],
                            ['Date', formatDate(r.startDate), requestedNote(r, 'date')],
                            ['Time', r.startTime && r.endTime ? `${formatTime(r.startTime)} – ${formatTime(r.endTime)}` : '—', requestedNote(r, 'time')],
                            ['Guests', r.guests === null ? '—' : String(r.guests), requestedNote(r, 'guests')],
                        ]}
                        columns={4}
                    />
                </Part>
            )}

            <Part title="Venue and budget">
                <Pairs
                    rows={[
                        [custom ? 'Venue or mall location' : 'Venue', <VenueLink venue={r.venue} mapUrl={r.venueMap} />, requestedNote(r, 'venue')],
                        [r.exactBudget ? 'Budget' : 'Budget range', budgetLabel(r.budgetMin, r.budgetMax), requestedNote(r, 'budget')],
                        ['Reservation fee if approved', peso(r.reservationFee)],
                    ]}
                    columns={3}
                />
                <p className="mt-3 text-xs text-ink-soft">
                    10% of {basis}, billed after the consultation once the customer decides to proceed. It is deducted from the final bill.
                </p>
            </Part>

            {custom && (
                <Part title="Quotation">
                    <p className="text-sm text-ink-soft">Custom projects are quoted with the design proposal.</p>
                </Part>
            )}
        </>
    );
}

function Part({ title, children }: { title: string; children: ReactNode }) {
    return (
        <div className="border-t border-black/10 px-4 py-4 first:border-t-0 sm:px-5 lg:px-6">
            <h2 className="mb-3 text-xs font-bold tracking-wide text-ink-soft uppercase">{title}</h2>
            {children}
        </div>
    );
}

/* ---------------- Reject pop-up ---------------- */

function RejectDialog({
    open,
    onOpenChange,
    request: r,
    customerName,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    request: RequestDetail;
    customerName: string;
}) {
    const [remarks, setRemarks] = useState('');
    const [error, setError] = useState('');
    const [saving, setSaving] = useState(false);

    const addReason = (text: string) => {
        setRemarks((current) => {
            const base = current.trim();
            return (base ? `${base} ${text}` : text).slice(0, REMARKS_MAX);
        });
        setError('');
    };

    const submit = () => {
        const text = remarks.trim();
        if (!text) {
            setError('Enter the remarks first. The customer will read them.');
            return;
        }

        router.patch(
            `${REQUESTS_URL}/${r.id}/reject`,
            { remarks: text },
            {
                preserveScroll: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
                onSuccess: () => {
                    onOpenChange(false);
                    toast.success(`${r.code} rejected. The customer was emailed the remarks.`);
                },
                onError: (errors) => setError(errors.remarks ?? 'The rejection could not be saved. Please try again.'),
            },
        );
    };

    return (
        <Dialog open={open} onOpenChange={(next) => !saving && onOpenChange(next)}>
            <DialogContent className="gap-0 overflow-hidden p-0 sm:max-w-lg">
                <DialogHeader className="flex-row items-start gap-3 space-y-0 border-b border-black/10 px-5 py-4 pr-12 text-left">
                    <span className="inline-flex size-9 shrink-0 items-center justify-center rounded-lg bg-red-100 text-red-700">
                        <Ban className="size-5" />
                    </span>
                    <div className="min-w-0">
                        <DialogTitle>Reject {r.code}?</DialogTitle>
                        <DialogDescription className="mt-1">
                            {customerName} will be emailed these remarks. This can't be undone.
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
                    <div className="grid gap-3 px-5 py-4">
                        <div>
                            <p className="mb-2 text-sm text-ink">
                                Common reasons <span className="text-ink-soft">(adds the sentence below)</span>
                            </p>
                            <div className="flex flex-wrap gap-1.5">
                                {REJECT_REASONS.map((reason) => (
                                    <button
                                        key={reason.label}
                                        type="button"
                                        onClick={() => addReason(reason.text)}
                                        className="rounded-full border border-black/10 bg-black/[0.03] px-3 py-1 text-xs font-semibold text-ink hover:border-red-300 hover:bg-red-50"
                                    >
                                        {reason.label}
                                    </button>
                                ))}
                            </div>
                        </div>

                        <div>
                            <label htmlFor="reject-remarks" className="mb-1 block text-sm font-semibold text-ink">
                                Remarks for the customer <span className="text-red-600">*</span>
                            </label>
                            <textarea
                                id="reject-remarks"
                                autoFocus
                                value={remarks}
                                maxLength={REMARKS_MAX}
                                onChange={(e) => {
                                    setRemarks(e.target.value);
                                    if (error) setError('');
                                }}
                                placeholder="Tell the customer why, and what they can do instead."
                                aria-invalid={!!error}
                                aria-describedby="reject-remarks-help"
                                className={cx(
                                    'min-h-28 w-full resize-y rounded-lg border px-3 py-2 text-sm text-ink focus:ring-2 focus:outline-none',
                                    error ? 'border-red-500 focus:ring-red-200' : 'border-black/15 focus:border-gold focus:ring-gold/30',
                                )}
                            />
                            <div id="reject-remarks-help" className="mt-1 flex justify-between gap-3 text-xs">
                                <span className="text-red-600">{error}</span>
                                <span className="shrink-0 text-ink-soft">
                                    {remarks.length} / {REMARKS_MAX}
                                </span>
                            </div>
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
                            {saving ? 'Rejecting…' : 'Reject request'}
                        </button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
