import { Deferred, Link } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowLeft,
    ArrowRight,
    Banknote,
    CalendarDays,
    Clock,
    Download,
    ExternalLink,
    Eye,
    FileSignature,
    FileText,
    Hammer,
    Info,
    LayoutTemplate,
    Lock,
    MapPin,
    MessagesSquare,
    Palette,
    Paperclip,
    Receipt,
    Wrench,
    XCircle,
} from 'lucide-react';
import { useState } from 'react';
import type { ComponentType, ReactNode } from 'react';
import LayoutPreview from '@/components/customer/layout-preview';
import { budgetLabel, formatDate, formatTime, formatWhen, peso, statusText, statusTone } from '@/components/customer/project-types';
import type {
    ProjectRecordData,
    ProjectStatusInfo,
    RecordBlock,
    RecordFile,
    RecordPill,
    RecordRow,
    RequestDetail,
    RequestLayout,
} from '@/components/customer/project-types';
import { Pill, cx } from '@/components/dashboard/ui';
import type { PillTone } from '@/components/dashboard/ui';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Skeleton } from '@/components/ui/skeleton';

/*
 * Customer > My Projects > Request Details / Project Details. View-only.
 *
 * One container, like the project page:
 *  - Header: code, title, submitted date and status, with "Project progress"
 *    once approved; beside it a band ("at a glance", or the review status
 *    before approval).
 *  - Your request: one row each (Event · Venue and budget · Layout and
 *    quotation; custom: Project · Venue and budget · Reference files), each
 *    with three key facts. "Details" opens everything else in a pop-up.
 *  - Project record (once approved): the finished, approved and in-progress
 *    steps and bills from App\Services\ProjectRecord, in the same rows.
 *    Steps that haven't started aren't listed; the note under the rows says
 *    what comes next.
 *
 * Phones: each row is its name and "Details" on top with the facts on one
 * line below; pop-ups open full screen. Every action stays on the project
 * progress page.
 */

type Props = {
    request: RequestDetail;
    layout: RequestLayout | null;
    project: { id: number; code: string; status: ProjectStatusInfo } | null;
    // Deferred: undefined until it arrives right after the page (null before approval).
    record?: ProjectRecordData | null;
};

type Fact = { label: string; value: string; pill?: RecordPill | null };

type LayoutItem = RequestLayout['items'][number];

/** "₱45 per guest", "₱350 each · 1 per 10 guests", "₱8,000" */
function assetUnit(item: LayoutItem) {
    if (item.unitPrice === null) return 'To be priced';
    if (!item.perGuest) return peso(item.unitPrice);
    const per = item.guestsPerUnit ?? 1;
    return per === 1 ? `${peso(item.unitPrice)} per guest` : `${peso(item.unitPrice)} each · 1 per ${per} guests`;
}

/** Days from the first to the last day, counting both. */
function spanDays(start: string, end: string) {
    const [ys, ms, ds] = start.split('-').map(Number);
    const [ye, me, de] = end.split('-').map(Number);
    return Math.round((Date.UTC(ye, me - 1, de) - Date.UTC(ys, ms - 1, ds)) / 86_400_000) + 1;
}

const PILL: Record<RecordPill, PillTone> = { green: 'green', gold: 'yellow', blue: 'blue', red: 'red', gray: 'gray' };

const RECORD_ICONS: Record<RecordRow['icon'], ComponentType<{ className?: string }>> = {
    messages: MessagesSquare,
    'map-pin': MapPin,
    palette: Palette,
    'file-certificate': FileSignature,
    receipt: Receipt,
    cash: Banknote,
    hammer: Hammer,
    tools: Wrench,
};

/** Icon square colours: gold for the request, green done, blue in progress, gold when it waits on the customer. */
const ICON_TONES = {
    request: 'bg-gold/15 text-gold-dark',
    done: 'bg-green-100 text-green-700',
    current: 'bg-sky-100 text-blue-800',
    attention: 'bg-gold/15 text-gold-dark',
    skipped: 'bg-black/5 text-ink-soft',
} as const;

export default function RequestDetails({ request: r, layout, project, record }: Props) {
    const custom = r.requestType === 'custom';
    const statusItem = { requestStatus: r.requestStatus, status: project?.status ?? null };

    return (
        <div className="mx-auto w-full max-w-[1150px]">
            <Link href="/customer/projects" className="mb-4 inline-flex items-center gap-1.5 text-sm font-bold text-gold-dark hover:underline">
                <ArrowLeft className="size-4" /> My Projects
            </Link>

            <section className="overflow-hidden rounded-2xl border border-black/10 bg-white shadow-sm">
                {/* Header: details and Project progress on the left; the band fills the rest of the row. Phones: the band runs under. */}
                <div className="flex flex-col border-b border-black/10 md:flex-row md:items-stretch">
                    <div className="flex min-w-0 flex-col gap-3 px-4 py-4 sm:flex-row sm:items-center sm:justify-between sm:gap-4 sm:px-5 md:w-1/2 md:shrink-0 lg:px-6">
                        <div className="min-w-0">
                            <p className="text-xs font-semibold tracking-wide text-ink-soft uppercase">
                                {project ? `${project.code} · ${r.code}` : r.code} · {custom ? 'Custom' : 'Standard'}
                            </p>
                            <h1 className="mt-1 text-xl font-bold break-words text-ink sm:text-2xl">{r.title}</h1>
                            <p className="mt-0.5 text-sm text-ink-soft">Submitted {formatDate(r.requestDate)}</p>
                            <div className="mt-2">
                                {/* "On hold · …" is part of the status text when it applies. */}
                                <Pill tone={statusTone(statusItem)} className="whitespace-nowrap">
                                    {statusText(statusItem)}
                                </Pill>
                            </div>
                        </div>
                        {project && (
                            <Link
                                href={`/customer/projects/${project.id}`}
                                className="inline-flex w-full shrink-0 items-center justify-center gap-1.5 rounded-lg bg-gold px-3 py-2 text-sm font-bold whitespace-nowrap text-white hover:bg-gold-dark sm:w-auto sm:py-1.5"
                            >
                                Project progress <ArrowRight className="size-4" />
                            </Link>
                        )}
                    </div>
                    <HeaderBand request={r} isProject={!!project} />
                </div>

                <SectionHead title="Your request" aside={`Sent ${formatDate(r.requestDate)}`} first />
                <div className="px-4 pb-2 sm:px-5 lg:px-6">
                    {custom ? <CustomRequestRows request={r} /> : <StandardRequestRows request={r} layout={layout} />}
                </div>

                {/* The record reads every step and bill, so it comes right after the page (skeleton until then). */}
                {project && (
                    <>
                        <SectionHead title="Project record" aside="Finished, approved and in-progress steps" />
                        <div className="px-4 pb-2 sm:px-5 lg:px-6">
                            <Deferred data="record" fallback={<RecordSkeleton />}>
                                {() =>
                                    record ? (
                                        <>
                                            {record.rows.map((row) => (
                                                <RecordRowView key={row.key} row={row} />
                                            ))}
                                            {record.note && (
                                                <p className="flex items-start gap-1.5 border-t border-black/10 py-3 text-xs text-ink-soft">
                                                    <Lock className="mt-px size-3.5 shrink-0" />
                                                    {record.note}
                                                </p>
                                            )}
                                        </>
                                    ) : null
                                }
                            </Deferred>
                        </div>
                    </>
                )}
            </section>
        </div>
    );
}

/** Beside the header: "at a glance" once approved; the review status before. */
function HeaderBand({ request: r, isProject }: { request: RequestDetail; isProject: boolean }) {
    const rejected = r.requestStatus === 'rejected';
    const pending = r.requestStatus === 'pending';
    const Icon = rejected ? XCircle : pending ? Clock : FileText;

    return (
        <div
            className={cx(
                'flex min-w-0 flex-1 items-start gap-3 border-t-[3px] px-4 py-3 sm:px-5 md:items-center md:border-t-0 md:border-l-[3px] lg:px-6',
                rejected ? 'border-red-300 bg-red-50' : 'border-black/15 bg-black/[0.03]',
            )}
        >
            <Icon className={cx('mt-0.5 size-5 shrink-0 md:mt-0', rejected ? 'text-red-600' : 'text-ink-soft')} />
            <div className="min-w-0">
                <p className="text-[11px] font-bold tracking-wide text-ink-soft uppercase">{isProject ? 'Project details' : 'Request details'}</p>
                {rejected ? (
                    <>
                        <p className="font-bold text-ink">This request was not approved</p>
                        {r.pmRemarks && <p className="text-sm break-words text-ink-soft">Remarks: {r.pmRemarks}</p>}
                    </>
                ) : pending ? (
                    <>
                        <p className="font-bold text-ink">Waiting for review</p>
                        <p className="text-sm text-ink-soft">Our Project Manager is reviewing your request. You'll be notified once there's a decision.</p>
                    </>
                ) : (
                    <>
                        <p className="font-bold text-ink">Everything about your project, at a glance</p>
                        <p className="text-sm text-ink-soft">Open Details on any row for the full information.</p>
                    </>
                )}
            </div>
        </div>
    );
}

/* ---------------- Your request: Standard Event Styling ---------------- */

function StandardRequestRows({ request: r, layout }: { request: RequestDetail; layout: RequestLayout | null }) {
    const time = r.startTime && r.endTime ? ` · ${formatTime(r.startTime)} – ${formatTime(r.endTime)}` : '';
    const total = layout?.total ?? r.servicesTotal;
    const itemCount = r.services.length + (layout?.items.length ?? 0);

    return (
        <>
            <InfoRow
                icon={CalendarDays}
                tone="request"
                label="Event"
                facts={[
                    { label: 'Type', value: r.eventType ?? '—' },
                    { label: 'Date and time', value: formatDate(r.startDate) + time },
                    { label: 'Guests', value: r.guests === null ? '—' : String(r.guests) },
                ]}
                dialogTitle="Event"
                dialogDescription="What you told us about your event."
            >
                <Block title={null}>
                    <Pairs
                        rows={[
                            ['Event type', r.eventType ?? '—'],
                            ['Date', formatDate(r.startDate)],
                            ...(r.startTime && r.endTime ? ([['Time', `${formatTime(r.startTime)} – ${formatTime(r.endTime)}`]] as [string, string][]) : []),
                            ['Guests', r.guests === null ? '—' : String(r.guests)],
                        ]}
                    />
                </Block>
                <Block title="Description">
                    <Description text={r.description} />
                </Block>
                <Block title={`Reference files (${r.files.length})`}>
                    <RequestFiles files={r.files} />
                </Block>
            </InfoRow>

            <VenueRow request={r} />

            <InfoRow
                icon={LayoutTemplate}
                tone="request"
                label="Layout and quotation"
                facts={[
                    { label: 'Theme', value: layout?.theme?.name ?? 'None chosen' },
                    { label: 'Initial total', value: peso(total) },
                    { label: 'Items', value: String(itemCount) },
                ]}
                dialogTitle="Initial layout and quotation"
                dialogDescription={`Prices as of ${formatDate(r.requestDate)}, the day you sent the request.`}
                wide
            >
                <LayoutAndQuotation request={r} layout={layout} />
            </InfoRow>
        </>
    );
}

/** The layout pop-up: the "initial only" notice, the canvas, the theme and assets, then the full list. */
function LayoutAndQuotation({ request: r, layout }: { request: RequestDetail; layout: RequestLayout | null }) {
    const items = layout?.items ?? [];
    const toBePriced = layout?.toBePriced ?? 0;
    const total = layout?.total ?? r.servicesTotal;
    const t = layout?.theme ?? null;
    const others = items.filter((it) => it.isCustom);

    const previewItems = [
        // The Event Styling fee is the whole job, not a spot in the room.
        ...r.services
            .filter((s) => s.category !== 'Styling')
            .map((s, i) => ({ key: `service-${i}`, name: s.name, category: s.category ?? '', kind: 'service' as const })),
        ...items.map((it) => ({ key: `item-${it.id}`, name: it.name, category: it.category, kind: 'asset' as const })),
    ];

    return (
        <>
            <div className="flex items-start gap-2 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">
                <AlertTriangle className="mt-0.5 size-4 shrink-0" />
                <p>
                    <span className="font-bold">Initial estimate only.</span> Your final design and quotation come with the design proposal.
                </p>
            </div>

            {layout ? (
                <div className="flex h-56 flex-col sm:h-64">
                    <LayoutPreview themeName={t?.name ?? null} items={previewItems} expandable />
                </div>
            ) : (
                <p className="rounded-lg border border-dashed border-black/15 p-4 text-center text-sm text-ink-soft">No layout was saved with this request.</p>
            )}

            {layout && (
                <Block title="Theme and layout assets">
                    <p className="text-sm text-ink">
                        {t ? (
                            <>
                                <span className="font-semibold">{t.name}</span>
                                <span className="text-ink-soft">
                                    {' '}
                                    · {t.venue.charAt(0).toUpperCase() + t.venue.slice(1)} · {t.style} ·{' '}
                                    {t.minGuests ? `${t.minGuests}–${t.maxGuests}` : `up to ${t.maxGuests}`} guests
                                </span>
                            </>
                        ) : (
                            <span className="text-ink-soft">No theme was chosen. Our team will suggest one.</span>
                        )}
                    </p>
                    {items.length > 0 && (
                        <ul className="mt-2 flex flex-wrap gap-1.5">
                            {items.map((it) => (
                                <li key={it.id} className="rounded-full bg-cream px-2.5 py-0.5 text-xs font-semibold text-gold-dark">
                                    {it.name}
                                    {it.isDefault && <span className="font-normal text-ink-soft"> · default</span>}
                                    {it.isCustom && <span className="font-normal text-ink-soft"> · other</span>}
                                </li>
                            ))}
                        </ul>
                    )}
                    {others.length > 0 && (
                        <ul className="mt-2 space-y-0.5 text-xs text-ink-soft">
                            {others.map((it) => (
                                <li key={it.id}>
                                    <span className="font-semibold text-ink">{it.name}</span> ({it.category}): {it.description}
                                </li>
                            ))}
                        </ul>
                    )}
                </Block>
            )}

            <Block title="Initial quotation">
                <ItemTable
                    groups={[
                        {
                            label: 'Services',
                            items: r.services.map((s, i) => ({
                                key: `s-${i}`,
                                name: s.name,
                                note: `${peso(s.unitPrice)}${s.unit ? ` / ${s.unit}` : ''}`,
                                qty: s.unit ? `${s.quantity} ${s.unit}` : String(s.quantity),
                                amount: peso(s.subtotal),
                            })),
                        },
                        {
                            label: 'Design assets',
                            items: items.map((it) => ({
                                key: `a-${it.id}`,
                                name: it.name,
                                note: it.isCustom ? (it.description ?? 'Other item') : assetUnit(it),
                                qty: String(it.quantity),
                                amount: it.subtotal === null ? 'To be priced' : peso(it.subtotal),
                            })),
                        },
                    ]}
                    total={{
                        label: 'Total',
                        value: peso(total),
                        note: toBePriced > 0 ? `Plus ${toBePriced} ${toBePriced === 1 ? 'item' : 'items'} to be priced` : null,
                    }}
                />
            </Block>
        </>
    );
}

/* ---------------- Your request: Custom Project ---------------- */

function CustomRequestRows({ request: r }: { request: RequestDetail }) {
    const days = spanDays(r.startDate, r.endDate);
    const images = r.files.filter((f) => f.isImage).length;

    return (
        <>
            <InfoRow
                icon={CalendarDays}
                tone="request"
                label="Project"
                facts={[
                    { label: 'Title', value: r.projectTitle ?? '—' },
                    { label: 'Dates', value: formatWhen(r) },
                    { label: 'Length', value: `${days} ${days === 1 ? 'day' : 'days'}` },
                ]}
                dialogTitle="Project"
                dialogDescription="What you told us about your project."
            >
                <Block title={null}>
                    <Pairs
                        rows={[
                            ['Project title', r.projectTitle ?? '—'],
                            ['Project dates', formatWhen(r)],
                            ['Length', `${days} ${days === 1 ? 'day' : 'days'}`],
                        ]}
                    />
                </Block>
                <Block title="Description">
                    <Description text={r.description} />
                </Block>
            </InfoRow>

            <VenueRow request={r} />

            <InfoRow
                icon={Paperclip}
                tone="request"
                label="Reference files"
                facts={[
                    { label: 'Files', value: String(r.files.length) },
                    { label: 'Images', value: String(images) },
                    { label: 'Quotation', value: 'With the proposal' },
                ]}
                dialogTitle="Reference files"
                dialogDescription="The files you sent with your request. Your quotation comes with the design proposal."
                wide
            >
                <RequestFiles files={r.files} />
            </InfoRow>
        </>
    );
}

function VenueRow({ request: r }: { request: RequestDetail }) {
    const custom = r.requestType === 'custom';

    return (
        <InfoRow
            icon={MapPin}
            tone="request"
            label="Venue and budget"
            facts={[
                { label: custom ? 'Venue or mall' : 'Venue', value: r.venue },
                { label: r.exactBudget ? 'Budget' : 'Budget range', value: budgetLabel(r.budgetMin, r.budgetMax) },
                { label: 'Reservation fee', value: peso(r.reservationFee) },
            ]}
            dialogTitle="Venue and budget"
        >
            <Block title={null}>
                <Pairs
                    rows={[
                        [custom ? 'Venue or mall location' : 'Venue', r.venue],
                        [r.exactBudget ? 'Budget' : 'Budget range', budgetLabel(r.budgetMin, r.budgetMax)],
                        ['Reservation fee', peso(r.reservationFee)],
                    ]}
                />
            </Block>
            <p className="text-xs text-ink-soft">
                The reservation fee is 10% of {r.reservationFeeBasis}, billed after your consultation once you decide to proceed. It reserves your date
                and is deducted from your final bill.
            </p>
        </InfoRow>
    );
}

/* ---------------- Project record ---------------- */

/** Grey rows shaped like the record's rows (icon, name, three facts, Details), while it loads. */
function RecordSkeleton() {
    return (
        <div aria-busy="true" aria-label="Loading the project record">
            {[0, 1, 2, 3].map((i) => (
                <div key={i} className="border-t border-black/10 py-3 first:border-t-0">
                    <div className="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-4 gap-y-1.5 md:grid-cols-[13rem_repeat(3,minmax(0,1fr))_auto]">
                        <div className="flex min-w-0 items-center gap-3">
                            <Skeleton className="size-8 shrink-0 rounded-lg" />
                            <Skeleton className="h-4 w-28" />
                        </div>
                        <Skeleton className="h-4 w-12 md:hidden" />
                        <Skeleton className="col-span-2 ml-11 h-3 w-2/3 md:hidden" />
                        {[0, 1, 2].map((f) => (
                            <div key={f} className="hidden space-y-1.5 md:block">
                                <Skeleton className="h-3 w-16" />
                                <Skeleton className="h-4 w-24" />
                            </div>
                        ))}
                        <Skeleton className="hidden h-4 w-12 md:block" />
                    </div>
                </div>
            ))}
        </div>
    );
}

function RecordRowView({ row }: { row: RecordRow }) {
    return (
        <InfoRow icon={RECORD_ICONS[row.icon]} tone={row.tone} label={row.label} facts={row.facts} dialogTitle={row.label} wide={row.details.some((b) => b.type === 'table')}>
            {row.details.map((block, i) => (
                <RecordBlockView key={i} block={block} />
            ))}
        </InfoRow>
    );
}

function RecordBlockView({ block }: { block: RecordBlock }) {
    switch (block.type) {
        case 'rows':
            return (
                <Block title={block.title}>
                    <Pairs rows={block.rows.map((r) => [r.label, r.value])} />
                </Block>
            );
        case 'text':
            return (
                <Block title={block.title}>
                    <p className="text-sm whitespace-pre-line text-ink">{block.text}</p>
                </Block>
            );
        case 'files':
            return (
                <Block title={block.title}>
                    <FileList files={block.files} />
                </Block>
            );
        case 'table':
            return (
                <Block title={block.title}>
                    <ItemTable
                        groups={[{ label: null, items: block.items.map((it, i) => ({ key: String(i), ...it })) }]}
                        total={{ ...block.total, note: null }}
                    />
                </Block>
            );
    }
}

/* ---------------- Rows and pop-ups ---------------- */

/**
 * A row: icon and name, three facts, "Details" on the right.
 * Phones: name and Details on top, the facts on one line below.
 */
function InfoRow({
    icon: Icon,
    tone,
    label,
    facts,
    dialogTitle,
    dialogDescription,
    wide = false,
    children,
}: {
    icon: ComponentType<{ className?: string }>;
    tone: keyof typeof ICON_TONES;
    label: string;
    facts: Fact[];
    dialogTitle: string;
    dialogDescription?: string;
    /** A wider pop-up (tables, the layout). */
    wide?: boolean;
    children: ReactNode;
}) {
    const [open, setOpen] = useState(false);

    const details = (
        <button type="button" onClick={() => setOpen(true)} className="text-sm font-bold whitespace-nowrap text-gold-dark hover:underline">
            Details
        </button>
    );

    return (
        <div className="border-t border-black/10 py-3 first:border-t-0">
            <div className="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-4 gap-y-1.5 md:grid-cols-[13rem_repeat(3,minmax(0,1fr))_auto]">
                <div className="flex min-w-0 items-center gap-3">
                    <span className={cx('inline-flex size-8 shrink-0 items-center justify-center rounded-lg', ICON_TONES[tone])}>
                        <Icon className="size-4" />
                    </span>
                    <span className="truncate font-bold text-ink">{label}</span>
                </div>

                <div className="md:hidden">{details}</div>

                {/* Phones: one line under the name. */}
                <p className="col-span-2 flex flex-wrap items-center gap-x-1.5 gap-y-1 pl-11 text-sm text-ink-soft md:hidden">
                    {facts.map((f, i) => (
                        <span key={f.label} className="inline-flex items-center gap-1.5">
                            {i > 0 && <span aria-hidden>·</span>}
                            <FactValue fact={f} />
                        </span>
                    ))}
                </p>

                {/* Medium screens and up: a column each. */}
                {[0, 1, 2].map((i) => {
                    const f = facts[i];
                    return (
                        <div key={i} className="hidden min-w-0 md:block">
                            {f && (
                                <>
                                    <span className="block text-xs text-ink-soft">{f.label}</span>
                                    <span className="block truncate text-sm font-semibold text-ink" title={f.value}>
                                        <FactValue fact={f} />
                                    </span>
                                </>
                            )}
                        </div>
                    );
                })}

                <div className="hidden text-right md:block">{details}</div>
            </div>

            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent
                    className={cx(
                        'flex max-h-[90vh] flex-col gap-0 p-0',
                        wide ? 'sm:max-w-2xl' : 'sm:max-w-lg',
                        // Phones: a full-screen sheet.
                        'max-sm:top-0 max-sm:left-0 max-sm:h-dvh max-sm:max-h-none max-sm:max-w-none max-sm:translate-x-0 max-sm:translate-y-0 max-sm:rounded-none max-sm:border-0',
                    )}
                >
                    <DialogHeader className="border-b border-black/10 px-4 py-4 pr-12 text-left sm:px-6">
                        <DialogTitle className="flex items-center gap-2.5">
                            <span className={cx('inline-flex size-7 shrink-0 items-center justify-center rounded-lg', ICON_TONES[tone])}>
                                <Icon className="size-4" />
                            </span>
                            {dialogTitle}
                        </DialogTitle>
                        {dialogDescription && <DialogDescription>{dialogDescription}</DialogDescription>}
                    </DialogHeader>
                    <div className="grid min-h-0 flex-1 content-start gap-5 overflow-y-auto px-4 py-4 sm:px-6 sm:py-5">{children}</div>
                </DialogContent>
            </Dialog>
        </div>
    );
}

function FactValue({ fact }: { fact: Fact }) {
    return fact.pill ? (
        <Pill tone={PILL[fact.pill]} className="px-2 whitespace-nowrap">
            {fact.value}
        </Pill>
    ) : (
        <>{fact.value}</>
    );
}

function SectionHead({ title, aside, first = false }: { title: string; aside: string; first?: boolean }) {
    return (
        <div
            className={cx(
                'flex flex-wrap items-baseline justify-between gap-x-4 gap-y-0.5 px-4 pt-4 pb-1 sm:px-5 lg:px-6',
                !first && 'border-t border-black/10',
            )}
        >
            <h2 className="text-base font-bold text-ink">{title}</h2>
            <span className="text-xs text-ink-soft">{aside}</span>
        </div>
    );
}

/** A titled part of a pop-up. */
function Block({ title, children }: { title: string | null; children: ReactNode }) {
    return (
        <div className="min-w-0">
            {title && <h3 className="mb-2 text-xs font-bold tracking-wide text-ink-soft uppercase">{title}</h3>}
            {children}
        </div>
    );
}

/** Label/value pairs, two columns (one on phones). */
function Pairs({ rows }: { rows: [string, string][] }) {
    return (
        <dl className="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
            {rows.map(([label, value], i) => (
                <div key={`${label}-${i}`} className="min-w-0">
                    <dt className="text-xs text-ink-soft">{label}</dt>
                    <dd className="mt-0.5 font-semibold break-words text-ink">{value}</dd>
                </div>
            ))}
        </dl>
    );
}

type TableItem = { key: string; name: string; note: string | null; qty: string; amount: string };

function ItemTable({
    groups,
    total,
}: {
    groups: { label: string | null; items: TableItem[] }[];
    total: { label: string; value: string; note: string | null };
}) {
    return (
        <table className="w-full text-left text-sm">
            <thead className="text-xs text-ink-soft uppercase">
                <tr>
                    <th className="py-2 pr-3 font-semibold">Item</th>
                    <th className="py-2 pr-3 font-semibold">Qty</th>
                    <th className="py-2 text-right font-semibold">Subtotal</th>
                </tr>
            </thead>
            {groups
                .filter((g) => g.items.length > 0)
                .map((g, gi) => (
                    <tbody key={gi}>
                        {g.label && (
                            <tr>
                                <td colSpan={3} className="pt-3 pb-1 text-xs font-bold text-gold-dark">
                                    {g.label}
                                </td>
                            </tr>
                        )}
                        {g.items.map((it) => (
                            <tr key={it.key} className="border-t border-black/10 align-top">
                                <td className="py-2 pr-3">
                                    <div className="font-semibold text-ink">{it.name}</div>
                                    {it.note && <div className="text-xs text-ink-soft">{it.note}</div>}
                                </td>
                                <td className="py-2 pr-3 whitespace-nowrap text-ink">{it.qty}</td>
                                <td className="py-2 text-right font-semibold whitespace-nowrap text-ink">{it.amount}</td>
                            </tr>
                        ))}
                    </tbody>
                ))}
            <tfoot>
                <tr className="border-t-2 border-black/15">
                    <td colSpan={2} className="py-3 pr-3 font-bold text-ink">
                        {total.label}
                        {total.note && <span className="block text-xs font-normal text-ink-soft">{total.note}</span>}
                    </td>
                    <td className="py-3 text-right text-base font-bold whitespace-nowrap text-ink">{total.value}</td>
                </tr>
            </tfoot>
        </table>
    );
}

/** The request's own files: images as thumbnails, other files as tiles; each with View and Download. */
function RequestFiles({ files }: { files: RequestDetail['files'] }) {
    if (files.length === 0) return <p className="text-sm text-ink-soft">No files were attached.</p>;

    return (
        <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3">
            {files.map((f) => (
                <li key={f.id} className="overflow-hidden rounded-lg border border-black/10">
                    {f.isImage ? (
                        <a href={f.url} target="_blank" rel="noopener">
                            <img src={f.url} alt={f.name} className="h-24 w-full bg-black/5 object-cover" loading="lazy" />
                        </a>
                    ) : (
                        <div className="flex h-24 items-center justify-center bg-black/5">
                            <FileText className="size-8 text-ink-soft" />
                        </div>
                    )}
                    <div className="grid gap-1 p-2">
                        <p className="truncate text-xs font-semibold text-ink" title={f.name}>
                            {f.name}
                        </p>
                        <div className="flex gap-3 text-xs font-bold text-gold-dark">
                            <a href={f.url} target="_blank" rel="noopener" className="inline-flex items-center gap-1 hover:underline">
                                <Eye className="size-3.5" /> View
                            </a>
                            <a href={`${f.url}?download=1`} className="inline-flex items-center gap-1 hover:underline">
                                <Download className="size-3.5" /> Download
                            </a>
                        </div>
                    </div>
                </li>
            ))}
        </ul>
    );
}

/** Record files: photos as a thumbnail grid, documents and links as one line each. */
function FileList({ files }: { files: RecordFile[] }) {
    const images = files.filter((f) => f.isImage && !f.isLink);
    const others = files.filter((f) => !f.isImage || f.isLink);

    return (
        <div className="grid gap-3">
            {others.length > 0 && (
                <ul className="grid gap-2">
                    {others.map((f) => {
                        const internal = f.isLink && f.url.startsWith('/');
                        const Icon = f.isLink ? (internal ? ArrowRight : ExternalLink) : FileText;
                        const className =
                            'flex min-w-0 items-center gap-2 rounded-lg border border-black/10 px-3 py-2 text-sm font-semibold text-ink hover:border-gold hover:bg-gold/5';

                        return (
                            <li key={f.url}>
                                {internal ? (
                                    <Link href={f.url} className={className}>
                                        <Receipt className="size-4 shrink-0 text-gold-dark" />
                                        <span className="min-w-0 flex-1 truncate">{f.name}</span>
                                        <Icon className="size-4 shrink-0 text-gold-dark" />
                                    </Link>
                                ) : (
                                    <a href={f.url} target="_blank" rel="noopener noreferrer" className={className}>
                                        <FileText className="size-4 shrink-0 text-gold-dark" />
                                        <span className="min-w-0 flex-1 truncate" title={f.name}>
                                            {f.name}
                                        </span>
                                        <Icon className="size-4 shrink-0 text-gold-dark" />
                                    </a>
                                )}
                            </li>
                        );
                    })}
                </ul>
            )}
            {images.length > 0 && (
                <ul className="grid grid-cols-3 gap-2 sm:grid-cols-4">
                    {images.map((f) => (
                        <li key={f.url}>
                            <a href={f.url} target="_blank" rel="noopener" title={f.name} className="block overflow-hidden rounded-lg border border-black/10">
                                <img src={f.url} alt={f.name} className="aspect-square w-full bg-black/5 object-cover" loading="lazy" />
                            </a>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}

function Description({ text }: { text: string | null }) {
    return (
        <p className="text-sm whitespace-pre-line text-ink">
            {text || (
                <span className="inline-flex items-center gap-1.5 text-ink-soft">
                    <Info className="size-3.5" /> No description was added.
                </span>
            )}
        </p>
    );
}
