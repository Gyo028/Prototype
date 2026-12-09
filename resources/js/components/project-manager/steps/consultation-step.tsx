import { router } from '@inertiajs/react';
import {
    Ban,
    CalendarClock,
    CalendarX2,
    Check,
    CheckCircle2,
    ChevronDown,
    ClipboardList,
    Clock,
    Download,
    Eye,
    FileText,
    History,
    Loader2,
    MapPin,
    PauseCircle,
    Video,
    XCircle,
} from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { toast } from 'sonner';
import { formatDate, formatTime, fromISO } from '@/components/customer/project-types';
import { Pill, cx, textareaClass } from '@/components/dashboard/ui';
import ConsultationForm from '@/components/project-manager/consultation-form';
import type { ConsultationErrors, ConsultationValues, NotesFileChange } from '@/components/project-manager/consultation-form';
import MeetingLinkForm from '@/components/project-manager/meeting-link-form';
import { formatDateTime } from '@/components/project-manager/request-details';
import { PROJECTS_URL } from '@/components/project-manager/steps/step-ui';
import type { StepProps } from '@/components/project-manager/steps/step-ui';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import type { Consultation, RequestChanges } from '@/data/project-manager/project-requests';
import type { ClosedBooking, ConsultationBooking, Project } from '@/data/project-manager/projects';
import VenueLink from '@/components/venue-link';

/*
 * Project Manager > Projects > Consultation.
 *
 * One card per state, laid out like the customer's consultation card (a date tile, then
 * the details):
 *  - Not booked: waiting for the customer to book.
 *  - Booked: when and how it is held, the meeting link for online consultations, and
 *    "Record outcome", which opens at the consultation's end time.
 *  - Held: the decision as a coloured band, the agreed details (with "Requested: …"
 *    under anything changed), the summary and the notes file. On hold adds
 *    "Record decision", a small pop-up for the customer's final answer.
 * Earlier bookings that were closed fold up at the bottom.
 */

type Tone = 'gold' | 'green' | 'yellow' | 'red' | 'gray';

const TILE_TONES: Record<Tone, string> = {
    gold: 'border-gold/40 bg-gold/10 text-gold-dark',
    green: 'border-green-200 bg-green-50 text-green-800',
    yellow: 'border-amber-200 bg-amber-50 text-amber-800',
    red: 'border-red-200 bg-red-50 text-red-800',
    gray: 'border-black/10 bg-black/[0.03] text-ink-soft',
};

const peso = (n: number) => `₱${n.toLocaleString('en-PH', { maximumFractionDigits: 2 })}`;

/** Today in the Philippines as 'YYYY-MM-DD'. */
const todayISO = () => new Date().toLocaleDateString('en-CA', { timeZone: 'Asia/Manila' });

/** Whole days from a to b ('YYYY-MM-DD'). */
const daysBetween = (a: string, b: string) => Math.round((fromISO(b).getTime() - fromISO(a).getTime()) / 86_400_000);

export default function ConsultationStep({ project, usingSample, managerName, onSaved }: StepProps) {
    const c = project.consultation;
    const booking = project.consultationBooking ?? null;
    const history = project.consultationHistory ?? [];
    // Sample data has no bookings: treat a missing consultation as booked so the form can be tried.
    const booked = booking !== null || (usingSample && !c);

    const [editing, setEditing] = useState(false);
    const [serverErrors, setServerErrors] = useState<ConsultationErrors>({});
    const [saving, setSaving] = useState(false);
    const [deciding, setDeciding] = useState(false);

    const save = (v: ConsultationValues, notes: NotesFileChange) => {
        const custom = project.requestType === 'custom';
        const held = v.held === 'yes';
        const closing = v.decision === 'Do not proceed';

        const payload: Record<string, string | number | boolean | File | null> = held
            ? {
                  outcome: 'Completed',
                  summary: v.summary.trim(),
                  decision: v.decision,
                  decisionReason: closing ? v.decisionReason.trim() : null,
                  additionalNotes: closing ? null : v.additionalNotes.trim() || null,
                  ocularVisitRequired: closing ? null : custom ? v.ocularVisitRequired === 'yes' : true,
                  detailsChanged: !closing && v.detailsChanged,
                  ...(!closing && v.detailsChanged
                      ? {
                            eventDate: v.eventDate,
                            endDate: custom ? v.endDate : v.eventDate,
                            startTime: custom ? null : v.startTime,
                            endTime: custom ? null : v.endTime,
                            venue: v.venue.trim(),
                            guests: project.guests === null ? null : Number(v.guests),
                            budget: v.budget,
                            budgetExact: v.budget === 'exact' ? v.budgetExact : null,
                        }
                      : {}),
                  ...(notes.file ? { notesFile: notes.file } : {}),
                  removeNotesFile: notes.remove,
              }
            : { outcome: v.notHeldReason, summary: v.summary.trim() };

        const done = () => {
            if (!held) toast.success(`Booking closed for ${project.code}. The customer can book a new consultation.`);
            else if (v.decision === 'Proceed') toast.success(`Outcome saved. The reservation fee bill was issued and the customer was emailed.`);
            else if (v.decision === 'On hold') toast.success('Outcome saved. The project is on hold while the customer decides.');
            else toast.success('Outcome saved. The project will not proceed.');
            setEditing(false);
        };

        if (usingSample) {
            onSaved(sampleUpdate(project, v, managerName));
            done();
            return;
        }

        // POST with _method so a notes file can be uploaded (Laravel treats it as PATCH).
        router.post(
            `${PROJECTS_URL}/${project.id}/consultation`,
            { ...payload, _method: 'patch' },
            {
                preserveScroll: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
                onSuccess: done,
                onError: (errors) => setServerErrors(errors as ConsultationErrors),
            },
        );
    };

    const fold = <HistoryFold history={history} />;

    if (c) {
        return (
            <>
                <HeldCard project={project} consultation={c} onDecide={() => setDeciding(true)} canDecide={!usingSample && c.decision === 'On hold'}>
                    {fold}
                </HeldCard>
                {c.decision === 'On hold' && <DecisionDialog project={project} open={deciding} onOpenChange={setDeciding} />}
            </>
        );
    }

    if (!booked) {
        return (
            <Card tile={<Tile tone="gray" icon={<CalendarX2 className="size-6" />} caption="Not booked" />} title="Waiting for the customer to book" footer={fold}>
                <p className="text-sm text-ink-soft">
                    They pick a date at least 7 days ahead, Monday to Saturday, 9:00 AM – 5:00 PM. You'll be emailed once it's booked.
                </p>
            </Card>
        );
    }

    if (editing) {
        return (
            <ConsultationForm
                project={project}
                consultationDate={booking?.date}
                heading={booking ? `${formatDate(booking.date)}, ${formatTime(booking.startTime)} · ${modeText(booking.mode, booking.place)}` : 'Sample consultation'}
                saving={saving}
                serverErrors={serverErrors}
                onCancel={() => {
                    setEditing(false);
                    setServerErrors({});
                }}
                onSave={save}
            />
        );
    }

    return (
        <BookedCard
            project={project}
            booking={booking}
            onRecord={() => {
                setServerErrors({});
                setEditing(true);
            }}
        >
            {fold}
        </BookedCard>
    );
}

/* ---------------- Cards ---------------- */

function Card({ tile, title, pill, sub, children, footer }: { tile: ReactNode; title: string; pill?: ReactNode; sub?: ReactNode; children?: ReactNode; footer?: ReactNode }) {
    return (
        <section className="overflow-hidden rounded-xl border border-black/10 bg-white">
            <div className="flex items-stretch">
                {tile}
                <div className="min-w-0 flex-1 px-4 py-3.5">
                    <p className="flex flex-wrap items-center gap-x-2 gap-y-1 text-base font-bold text-ink sm:text-lg">
                        {title}
                        {pill}
                    </p>
                    {sub && <div className="mt-0.5 text-sm text-ink-soft">{sub}</div>}
                    {children && <div className="mt-2">{children}</div>}
                </div>
            </div>
            {footer}
        </section>
    );
}

/** The date on the left of a card (or an icon when there is no date). */
function Tile({ date, tone, icon, caption }: { date?: string; tone: Tone; icon?: ReactNode; caption?: string }) {
    const d = date ? fromISO(date) : null;

    return (
        <div className={cx('flex w-20 shrink-0 flex-col items-center justify-center border-r px-2 py-3 text-center sm:w-24', TILE_TONES[tone])}>
            {d ? (
                <>
                    <span className="text-[11px] font-bold uppercase">{d.toLocaleDateString('en-US', { month: 'short' })}</span>
                    <span className="text-3xl leading-tight font-bold text-ink">{d.getDate()}</span>
                    <span className="text-[11px] font-semibold uppercase">{d.toLocaleDateString('en-US', { weekday: 'short' })}</span>
                </>
            ) : (
                <>
                    {icon}
                    {caption && <span className="mt-1 text-[11px] font-semibold">{caption}</span>}
                </>
            )}
        </div>
    );
}

function modeText(mode: 'online' | 'face_to_face' | null | undefined, place: string | null | undefined) {
    if (mode === 'online') return 'Online';
    if (mode === 'face_to_face') return place ? `Face to face · ${place}` : 'Face to face';
    return 'Meeting type not set';
}

function ModeLine({ mode, place }: { mode: 'online' | 'face_to_face' | null | undefined; place: string | null | undefined }) {
    const Icon = mode === 'online' ? Video : MapPin;
    return (
        <span className="inline-flex min-w-0 items-start gap-1.5">
            <Icon className="mt-0.5 size-4 shrink-0" />
            <span className="min-w-0 break-words">{modeText(mode, place)}</span>
        </span>
    );
}

/* ---------------- Booked ---------------- */

function BookedCard({ project, booking, onRecord, children }: { project: Project; booking: ConsultationBooking | null; onRecord: () => void; children: ReactNode }) {
    // Recording opens at the end time. The server checks it too.
    const opensAt = booking ? new Date(booking.recordFrom) : null;
    const started = !opensAt || Date.now() >= opensAt.getTime();
    const canRecord = started || booking!.recordEarly;

    const days = booking ? daysBetween(todayISO(), booking.date) : 0;
    const relative = !booking ? null : days < 0 || (days === 0 && started) ? 'Started' : days === 0 ? 'Today' : days === 1 ? 'Tomorrow' : `In ${days} days`;

    return (
        <section className="overflow-hidden rounded-xl border border-black/10 bg-white">
            <div className="flex items-stretch">
                {booking ? <Tile date={booking.date} tone="gold" /> : <Tile tone="gold" icon={<CalendarClock className="size-6" />} caption="Sample" />}
                <div className="min-w-0 flex-1 px-4 py-3.5">
                    <p className="flex flex-wrap items-center gap-x-2 gap-y-1 text-base font-bold text-ink sm:text-lg">
                        Consultation booked
                        {relative && <Pill tone="yellow">{relative}</Pill>}
                    </p>
                    {booking && (
                        <div className="mt-0.5 flex flex-wrap gap-x-3 gap-y-1 text-sm text-ink-soft">
                            <span className="inline-flex items-center gap-1.5">
                                <Clock className="size-4" /> {formatTime(booking.startTime)} – {formatTime(booking.endTime)}
                            </span>
                            <ModeLine mode={booking.mode} place={booking.place} />
                        </div>
                    )}
                </div>
            </div>

            {booking?.mode === 'online' && (
                <div className="border-t border-black/10 px-4 py-3.5 sm:px-5">
                    <MeetingLinkForm projectId={project.id} link={booking.link} sentAt={booking.linkSentAt} />
                </div>
            )}

            <div className="flex flex-col gap-3 border-t border-black/10 bg-[#fcfcfc] px-4 py-3 sm:flex-row sm:items-center sm:px-5">
                <p className="flex-1 text-sm text-ink-soft">
                    {canRecord
                        ? "After the meeting, record what was agreed and the customer's decision."
                        : `You can record the outcome from ${formatDateTime(booking!.recordFrom)}, when the consultation ends.`}
                </p>
                <button
                    type="button"
                    onClick={onRecord}
                    disabled={!canRecord}
                    title={canRecord ? undefined : `Available from ${formatDateTime(booking!.recordFrom)}`}
                    className="inline-flex w-full items-center justify-center gap-1.5 rounded-lg bg-gold px-4 py-2 text-sm font-bold text-white hover:bg-gold-dark disabled:cursor-not-allowed disabled:bg-black/10 disabled:text-ink-soft sm:w-auto"
                >
                    <ClipboardList className="size-4" /> {canRecord ? 'Record outcome' : `Available from ${formatDateTime(booking!.recordFrom)}`}
                </button>
            </div>
            {children}
        </section>
    );
}

/* ---------------- Held ---------------- */

const LABELS = { date: 'Date', time: 'Time', venue: 'Venue', guests: 'Guests', budget: 'Budget' } as const;

/** "Requested: 80" under an agreed value that changed at the consultation. */
function Requested({ changes, keys }: { changes: RequestChanges | null | undefined; keys: (keyof RequestChanges)[] }) {
    const notes = keys.map((k) => changes?.[k]).filter(Boolean);
    if (!changes || notes.length === 0) return null;
    return (
        <span className="mt-0.5 block text-xs font-normal text-gold-dark">
            Requested: {keys.filter((k) => changes[k]).map((k) => (keys.length > 1 ? `${LABELS[k].toLowerCase()} ${changes[k]!.from}` : changes[k]!.from)).join(' · ')}
        </span>
    );
}

function HeldCard({ project: p, consultation: c, onDecide, canDecide, children }: { project: Project; consultation: Consultation; onDecide: () => void; canDecide: boolean; children: ReactNode }) {
    const custom = p.requestType === 'custom';
    const changes = c.requestChanges ?? null;
    const tone: Tone = c.decision === 'Proceed' ? 'green' : c.decision === 'On hold' ? 'yellow' : 'red';
    const pillTone = c.decision === 'Proceed' ? 'green' : c.decision === 'On hold' ? 'yellow' : 'red';
    const waitingDays = Math.max(0, daysBetween(c.recordedAt.slice(0, 10), todayISO()));

    const eventValue = custom
        ? p.endDate && p.endDate !== p.eventDate
            ? `${formatDate(p.eventDate)} – ${formatDate(p.endDate)}`
            : formatDate(p.eventDate)
        : `${formatDate(p.eventDate)} · ${formatTime(p.startTime)} – ${formatTime(p.endTime)}`;

    return (
        <section className="overflow-hidden rounded-xl border border-black/10 bg-white">
            <div className="flex items-stretch">
                {c.date ? <Tile date={c.date} tone={tone} /> : <Tile tone={tone} icon={<CheckCircle2 className="size-6" />} caption="Held" />}
                <div className="min-w-0 flex-1 px-4 py-3.5">
                    <p className="flex flex-wrap items-center gap-x-2 gap-y-1 text-base font-bold text-ink sm:text-lg">
                        Consultation held
                        <Pill tone={pillTone}>{c.decision === 'Do not proceed' ? "Won't proceed" : c.decision}</Pill>
                    </p>
                    <div className="mt-0.5 flex flex-wrap gap-x-3 gap-y-1 text-sm text-ink-soft">
                        {c.startTime && c.endTime && (
                            <span className="inline-flex items-center gap-1.5">
                                <Clock className="size-4" /> {formatTime(c.startTime)} – {formatTime(c.endTime)}
                            </span>
                        )}
                        {c.mode !== undefined && <ModeLine mode={c.mode} place={c.place} />}
                        <span>
                            Recorded by {c.recordedBy}, {formatDateTime(c.recordedAt)}
                        </span>
                    </div>
                </div>
            </div>

            {/* The decision, and what comes next. */}
            {c.decision === 'Proceed' && (
                <p className="flex items-start gap-2 border-t border-green-200 bg-green-50 px-4 py-3 text-sm text-green-900 sm:px-5">
                    <CheckCircle2 className="mt-0.5 size-4 shrink-0" />
                    <span>
                        The customer is going ahead. Reservation fee of {peso(p.reservationFee.amount)} {p.reservationFee.paid ? 'paid' : 'issued'};{' '}
                        {c.ocularVisit.required ? 'the ocular visit is next.' : 'the design is next.'}
                    </span>
                </p>
            )}
            {c.decision === 'On hold' && (
                <div className="flex flex-col gap-3 border-t border-amber-200 bg-amber-50 px-4 py-3 sm:flex-row sm:items-center sm:px-5">
                    <div className="flex flex-1 items-start gap-2 text-sm text-amber-900">
                        <PauseCircle className="mt-0.5 size-4 shrink-0" />
                        <span>
                            <b>The customer is still deciding</b> · {waitingDays === 0 ? 'since today' : `${waitingDays} ${waitingDays === 1 ? 'day' : 'days'} so far`}
                            <span className="block text-xs">
                                Their date isn't reserved until the reservation fee is paid. Record their decision when they get back to you.
                            </span>
                        </span>
                    </div>
                    {canDecide && (
                        <button
                            type="button"
                            onClick={onDecide}
                            className="inline-flex w-full items-center justify-center gap-1.5 rounded-lg bg-gold px-4 py-2 text-sm font-bold text-white hover:bg-gold-dark sm:w-auto"
                        >
                            <Check className="size-4" /> Record decision
                        </button>
                    )}
                </div>
            )}
            {c.decision === 'Do not proceed' && (
                <p className="flex items-start gap-2 border-t border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900 sm:px-5">
                    <XCircle className="mt-0.5 size-4 shrink-0" />
                    <span>
                        <b>The project will not proceed.</b>
                        {c.decisionReason && <span className="block whitespace-pre-line">Reason: {c.decisionReason}</span>}
                    </span>
                </p>
            )}

            <div className="grid grid-cols-2 gap-x-4 gap-y-3 border-t border-black/10 px-4 py-3.5 sm:grid-cols-4 sm:px-5">
                <Fact label="Ocular visit" value={c.decision === 'Do not proceed' ? '—' : c.ocularVisit.required ? 'Required' : 'Not required'} />
                <Fact label={custom ? 'Dates' : 'Event'} value={eventValue} note={<Requested changes={changes} keys={custom ? ['date'] : ['date', 'time']} />} wide />
                <Fact label="Venue" value={<VenueLink venue={p.venue} mapUrl={p.venueMap} />} note={<Requested changes={changes} keys={['venue']} />} />
                {p.guests !== null && <Fact label="Guests" value={String(p.guests)} note={<Requested changes={changes} keys={['guests']} />} />}
                <Fact label="Budget" value={p.budget} note={<Requested changes={changes} keys={['budget']} />} />
            </div>

            <div className="grid gap-4 border-t border-black/10 px-4 py-3.5 sm:px-5">
                <Block title="Summary">
                    <p className="text-sm whitespace-pre-line text-ink">{c.summary}</p>
                </Block>
                {c.additionalNotes && (
                    <Block title="Special requests or changes">
                        <p className="text-sm whitespace-pre-line text-ink">{c.additionalNotes}</p>
                    </Block>
                )}
                {c.notesFile && (
                    <Block title="Consultation notes file">
                        <div className="flex max-w-xl min-w-0 items-center gap-3 rounded-lg border border-black/10 px-3 py-2 text-sm">
                            <FileText className="size-4 shrink-0 text-gold-dark" />
                            <span className="min-w-0 flex-1 truncate text-ink" title={c.notesFile.name}>
                                {c.notesFile.name}
                            </span>
                            {c.notesFile.viewable && (
                                <a href={c.notesFile.url} target="_blank" rel="noopener" className="inline-flex items-center gap-1 text-xs font-bold text-gold-dark hover:underline">
                                    <Eye className="size-3.5" /> View
                                </a>
                            )}
                            <a href={`${c.notesFile.url}?download=1`} className="inline-flex items-center gap-1 text-xs font-bold text-gold-dark hover:underline">
                                <Download className="size-3.5" /> Download
                            </a>
                        </div>
                    </Block>
                )}
            </div>
            {children}
        </section>
    );
}

function Fact({ label, value, note, wide = false }: { label: string; value: ReactNode; note?: ReactNode; wide?: boolean }) {
    return (
        <div className={cx('min-w-0', wide && 'col-span-2')}>
            <p className="text-xs text-ink-soft">{label}</p>
            <p className="text-sm font-semibold break-words text-ink">
                {value}
                {note}
            </p>
        </div>
    );
}

function Block({ title, children }: { title: string; children: ReactNode }) {
    return (
        <div className="min-w-0">
            <h3 className="mb-1.5 text-xs font-bold tracking-wide text-ink-soft uppercase">{title}</h3>
            {children}
        </div>
    );
}

/* ---------------- Earlier bookings ---------------- */

function HistoryFold({ history }: { history: ClosedBooking[] }) {
    const [open, setOpen] = useState(false);
    if (history.length === 0) return null;

    return (
        <div className="border-t border-black/10 bg-neutral-50">
            <button
                type="button"
                onClick={() => setOpen((v) => !v)}
                aria-expanded={open}
                className="flex w-full items-center gap-2 px-4 py-2.5 text-left text-sm font-semibold text-ink-soft hover:text-ink sm:px-5"
            >
                <History className="size-4" /> Earlier bookings ({history.length})
                <ChevronDown className={cx('ml-auto size-4 transition', open && 'rotate-180')} />
            </button>
            {open && (
                <ul className="grid gap-2 px-4 pb-4 sm:px-5">
                    {history.map((b) => (
                        <li key={b.id} className="rounded-lg border border-black/10 bg-white px-3 py-2 text-sm">
                            <p className="font-semibold text-ink">
                                {formatDate(b.date)} · {formatTime(b.startTime)}
                            </p>
                            {b.remarks && <p className="break-words text-ink-soft">{b.remarks}</p>}
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}

/* ---------------- On hold: the final decision ---------------- */

function DecisionDialog({ project: p, open, onOpenChange }: { project: Project; open: boolean; onOpenChange: (open: boolean) => void }) {
    const custom = p.requestType === 'custom';
    const [decision, setDecision] = useState<'Proceed' | 'Do not proceed' | ''>('');
    const [ocular, setOcular] = useState<'yes' | 'no' | ''>(p.consultation?.ocularVisit.required === false ? 'no' : '');
    const [reason, setReason] = useState('');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [saving, setSaving] = useState(false);

    const submit = () => {
        const e: Record<string, string> = {};
        if (!decision) e.decision = "Select the customer's decision.";
        if (decision === 'Proceed' && custom && !ocular) e.ocularVisitRequired = 'Specify whether an ocular visit is required.';
        if (decision === 'Do not proceed' && !reason.trim()) e.decisionReason = 'Give the reason the project will not proceed.';
        setErrors(e);
        if (Object.keys(e).length) return;

        router.patch(
            `${PROJECTS_URL}/${p.id}/consultation/decision`,
            {
                decision,
                ocularVisitRequired: decision === 'Proceed' ? (custom ? ocular === 'yes' : true) : null,
                decisionReason: decision === 'Do not proceed' ? reason.trim() : null,
            },
            {
                preserveScroll: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
                onSuccess: () => {
                    onOpenChange(false);
                    toast.success(decision === 'Proceed' ? 'Saved. The reservation fee bill was issued and the customer was emailed.' : 'Saved. The project will not proceed.');
                },
                onError: (err) => setErrors(err as Record<string, string>),
            },
        );
    };

    const choice = (active: boolean, danger = false) =>
        cx(
            'min-h-9 rounded-lg border px-3.5 py-1.5 text-sm font-semibold transition',
            active ? (danger ? 'border-red-600 bg-red-600 text-white' : 'border-gold bg-gold text-white') : 'border-black/15 bg-white text-ink hover:bg-gold/10',
        );

    return (
        <Dialog open={open} onOpenChange={(next) => !saving && onOpenChange(next)}>
            <DialogContent className="gap-0 overflow-hidden p-0 sm:max-w-md">
                <DialogHeader className="border-b border-black/10 px-5 py-4 pr-12 text-left">
                    <DialogTitle>Record the customer's decision</DialogTitle>
                    <DialogDescription>
                        On hold since {p.consultation ? formatDateTime(p.consultation.recordedAt) : 'the consultation'}. The summary and event details stay as recorded.
                    </DialogDescription>
                </DialogHeader>

                <div className="grid gap-4 px-5 py-4">
                    <div>
                        <div role="radiogroup" aria-label="Customer's decision" className="flex flex-wrap gap-2">
                            <button type="button" role="radio" aria-checked={decision === 'Proceed'} onClick={() => setDecision('Proceed')} className={choice(decision === 'Proceed')}>
                                Proceed
                            </button>
                            <button
                                type="button"
                                role="radio"
                                aria-checked={decision === 'Do not proceed'}
                                onClick={() => setDecision('Do not proceed')}
                                className={choice(decision === 'Do not proceed', true)}
                            >
                                Don't proceed
                            </button>
                        </div>
                        {errors.decision && <p className="mt-1.5 text-xs text-red-600">{errors.decision}</p>}
                    </div>

                    {decision === 'Proceed' && (
                        <div>
                            <p className="mb-1.5 text-xs font-bold tracking-wide text-ink-soft uppercase">Ocular visit</p>
                            {custom ? (
                                <>
                                    <div role="radiogroup" aria-label="Ocular visit" className="flex flex-wrap gap-2">
                                        <button type="button" role="radio" aria-checked={ocular === 'yes'} onClick={() => setOcular('yes')} className={choice(ocular === 'yes')}>
                                            Required
                                        </button>
                                        <button type="button" role="radio" aria-checked={ocular === 'no'} onClick={() => setOcular('no')} className={choice(ocular === 'no')}>
                                            Not required
                                        </button>
                                    </div>
                                    {errors.ocularVisitRequired && <p className="mt-1.5 text-xs text-red-600">{errors.ocularVisitRequired}</p>}
                                </>
                            ) : (
                                <p className="text-sm text-ink">
                                    <b>Required</b> <span className="text-ink-soft">· always for standard events.</span>
                                </p>
                            )}
                            <p className="mt-3 flex items-start gap-1.5 rounded-lg border border-green-200 bg-green-50 px-3 py-2 text-xs text-green-900">
                                <CheckCircle2 className="mt-px size-3.5 shrink-0" /> Saving issues the {peso(p.reservationFee.amount)} reservation fee bill and emails the customer.
                            </p>
                        </div>
                    )}

                    {decision === 'Do not proceed' && (
                        <div>
                            <label htmlFor="decision-reason" className="mb-1 block text-sm font-semibold text-ink">
                                Reason <span className="text-red-600">*</span>
                            </label>
                            <textarea
                                id="decision-reason"
                                maxLength={1000}
                                value={reason}
                                onChange={(e) => setReason(e.target.value)}
                                placeholder="e.g. The customer chose another supplier."
                                className={cx(textareaClass, 'min-h-20', errors.decisionReason && 'border-red-500')}
                            />
                            {errors.decisionReason && <p className="mt-1 text-xs text-red-600">{errors.decisionReason}</p>}
                            <p className="mt-2 text-xs text-ink-soft">The project closes and the customer is emailed the reason.</p>
                        </div>
                    )}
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
                        type="button"
                        onClick={submit}
                        disabled={saving}
                        className={cx(
                            'inline-flex items-center justify-center gap-1.5 rounded-lg px-4 py-2 text-sm font-bold text-white disabled:opacity-60',
                            decision === 'Do not proceed' ? 'bg-red-600 hover:bg-red-700' : 'bg-gold hover:bg-gold-dark',
                        )}
                    >
                        {saving ? <Loader2 className="size-4 animate-spin" /> : decision === 'Do not proceed' ? <Ban className="size-4" /> : <Check className="size-4" />}
                        {saving ? 'Saving…' : 'Save decision'}
                    </button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

/* ---------------- Sample data ---------------- */

/** Sample mode: apply the outcome to the in-memory project. */
function sampleUpdate(project: Project, v: ConsultationValues, managerName: string): Project {
    if (v.held === 'no') {
        return { ...project, consultationAt: null, consultationNote: `${v.notHeldReason}: ${v.summary.trim()}` };
    }

    const custom = project.requestType === 'custom';
    const closing = v.decision === 'Do not proceed';
    const details = !closing && v.detailsChanged;

    return {
        ...project,
        eventDate: details ? v.eventDate : project.eventDate,
        endDate: details && custom ? v.endDate : project.endDate,
        startTime: details && !custom ? v.startTime : project.startTime,
        endTime: details && !custom ? v.endTime : project.endTime,
        venue: details ? v.venue.trim() : project.venue,
        guests: details && project.guests !== null ? Number(v.guests) : project.guests,
        budget: details && v.budget !== 'exact' ? v.budget : project.budget,
        consultation: {
            outcome: 'Completed',
            summary: v.summary.trim(),
            additionalNotes: v.additionalNotes.trim() || null,
            ocularVisit: { required: custom ? v.ocularVisitRequired === 'yes' : true },
            decision: v.decision as Consultation['decision'],
            decisionReason: closing ? v.decisionReason.trim() : null,
            recordedBy: managerName,
            recordedAt: new Date().toISOString(),
        },
    };
}
