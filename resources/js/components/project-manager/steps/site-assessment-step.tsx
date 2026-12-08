import { router, usePage } from '@inertiajs/react';
import {
    Building2,
    CalendarClock,
    CalendarX2,
    Check,
    CheckCircle2,
    ChevronDown,
    ClipboardList,
    Clock,
    Eye,
    FileText,
    FileUp,
    History,
    Home,
    Loader2,
    MapPin,
    Pencil,
} from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { toast } from 'sonner';
import { EMPTY_SLOT, SlotPicker } from '@/components/customer/appointment-parts';
import type { AppointmentErrors, AppointmentSlot } from '@/components/customer/appointment-parts';
import PhotoViewer from '@/components/customer/photo-viewer';
import { formatDate, formatTime, fromISO } from '@/components/customer/project-types';
import type { AppointmentRules } from '@/components/customer/project-types';
import { Pill, cx, textareaClass } from '@/components/dashboard/ui';
import { formatDateTime } from '@/components/project-manager/request-details';
import SiteAssessmentForm from '@/components/project-manager/site-assessment-form';
import type { SiteAssessmentErrors, SiteAssessmentValues } from '@/components/project-manager/site-assessment-form';
import { CompletedNotice, PROJECTS_URL } from '@/components/project-manager/steps/step-ui';
import type { StepProps } from '@/components/project-manager/steps/step-ui';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { waitingReason } from '@/data/project-manager/projects';
import type { BookingDocument, ClosedBooking, OcularBooking, Project, SiteAssessment } from '@/data/project-manager/projects';
import VenueLink from '@/components/venue-link';

/*
 * Project Manager > Projects > Ocular Visit > the visit and its site assessment, laid out
 * like the customer's card (a date tile, then the details):
 *  - Not booked: waiting for the customer to book.
 *  - Booked: when, whose venue and where. At a rented or third-party venue, the two site
 *    access documents side by side with Confirm documents and Request re-upload. Reschedule
 *    moves the visit to a free slot. Record site assessment opens at the visit's start time.
 *  - Held: the notes beside the report, then the venue photos (opening the photo viewer).
 * Earlier bookings that were closed fold up at the bottom.
 */

type Tone = 'gold' | 'amber' | 'green' | 'gray';

const TILE: Record<Tone, string> = {
    gold: 'border-gold/40 bg-gold/10 text-gold-dark',
    amber: 'border-amber-200 bg-amber-50 text-amber-800',
    green: 'border-green-200 bg-green-50 text-green-800',
    gray: 'border-black/10 bg-black/[0.03] text-ink-soft',
};

export default function SiteAssessmentStep({ project, usingSample }: StepProps) {
    const booking = project.ocularBooking ?? null;
    const assessment = project.siteAssessment;
    const ocularRequired = project.consultation?.ocularVisit.required ?? true;
    // The assessment can be changed until a Design Specialist is assigned.
    const canUpdate = usingSample || project.statusName === 'Ocular Visit';

    const [editing, setEditing] = useState(false);
    const [errors, setErrors] = useState<SiteAssessmentErrors>({});
    const [saving, setSaving] = useState(false);

    const fold = <HistoryFold history={project.ocularHistory ?? []} />;

    if (!ocularRequired) {
        return (
            <CompletedNotice>
                <b>No ocular visit needed.</b> The consultation recorded that this custom project does not need one.
            </CompletedNotice>
        );
    }

    const save = (v: SiteAssessmentValues) => {
        if (usingSample) {
            toast.info('Saving works with the real data.');
            return;
        }
        const data =
            v.held === 'no'
                ? { held: 'no', reason: v.reason, note: v.note }
                : {
                      held: 'yes',
                      findings: v.findings.trim() || null,
                      report: v.reportFile,
                      keepPhotoIds: v.keptPhotos.map((p) => p.id),
                      photos: v.newPhotos.map((p) => p.file),
                  };

        router.post(`${PROJECTS_URL}/${project.id}/site-assessment`, data, {
            forceFormData: v.held === 'yes',
            preserveScroll: true,
            onStart: () => setSaving(true),
            onFinish: () => setSaving(false),
            onSuccess: () => {
                if (v.held === 'yes') v.newPhotos.forEach((p) => URL.revokeObjectURL(p.preview));
                toast.success(v.held === 'no' ? 'Booking closed. The customer was asked to book a new visit.' : 'Site assessment saved.');
                setEditing(false);
            },
            onError: (err) => {
                const photo = Object.entries(err).find(([k]) => k.startsWith('photos'))?.[1] as string | undefined;
                setErrors({ report: err.report, photos: photo, visit: err.visit, reason: err.reason, note: err.note });
            },
        });
    };

    const openForm = () => {
        setErrors({});
        setEditing(true);
    };

    if (editing) {
        const when = assessment
            ? `${formatDate(assessment.assessedOn)}${assessment.startTime ? `, ${formatTime(assessment.startTime)}` : ''}`
            : booking
              ? `${formatDate(booking.date)}, ${formatTime(booking.startTime)}`
              : '';
        return (
            <SiteAssessmentForm
                project={project}
                heading={`${when} · ${booking?.venue ?? project.venue}`}
                updating={assessment !== null}
                saving={saving}
                serverErrors={errors}
                onCancel={() => setEditing(false)}
                onSave={save}
            />
        );
    }

    if (assessment) {
        return (
            <HeldCard project={project} assessment={assessment} onUpdate={canUpdate ? openForm : null}>
                {fold}
            </HeldCard>
        );
    }

    if (booking) {
        return (
            <BookedCard project={project} booking={booking} onRecord={openForm}>
                {fold}
            </BookedCard>
        );
    }

    return (
        <section className="overflow-hidden rounded-xl border border-black/10 bg-white">
            <div className="flex items-stretch">
                <Tile tone="gray" icon={<CalendarX2 className="size-6" />} caption="Not booked" />
                <div className="min-w-0 flex-1 px-4 py-3.5">
                    <p className="text-base font-bold text-ink sm:text-lg">Waiting for the customer to book</p>
                    <p className="mt-0.5 text-sm text-ink-soft">
                        {waitingReason(project, 'siteAssessment') ??
                            'They pick a 2-hour slot at least 7 days ahead, Monday to Saturday. You will be emailed once it is booked.'}
                    </p>
                </div>
            </div>
            {fold}
        </section>
    );
}

/* ---------------- Pieces ---------------- */

function Tile({ date, tone, icon, caption }: { date?: string; tone: Tone; icon?: ReactNode; caption?: string }) {
    const d = date ? fromISO(date) : null;
    return (
        <div className={cx('flex w-20 shrink-0 flex-col items-center justify-center border-r px-2 py-3 text-center sm:w-24', TILE[tone])}>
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

/** The venue; older bookings also say whose venue it was (no longer asked). */
function VenueLine({ ownership, venue, mapUrl }: { ownership: string | null | undefined; venue: string; mapUrl?: string | null }) {
    const Icon = ownership === 'own_property' ? Home : ownership === 'third_party' ? Building2 : MapPin;
    const label = ownership === 'own_property' ? "Customer's own property · " : ownership === 'third_party' ? 'Rented venue · ' : '';
    return (
        <span className="inline-flex min-w-0 items-start gap-1.5">
            <Icon className="mt-0.5 size-4 shrink-0" />
            <span className="min-w-0 break-words">
                {label}
                <VenueLink venue={venue} mapUrl={mapUrl} />
            </span>
        </span>
    );
}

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

/* ---------------- Booked ---------------- */

const DOC_STATUS = {
    submitted: { label: 'To check', tone: 'yellow' },
    approved: { label: 'Confirmed', tone: 'green' },
    rejected: { label: 'New file requested', tone: 'red' },
} as const;

function BookedCard({ project, booking, onRecord, children }: { project: Project; booking: OcularBooking; onRecord: () => void; children: ReactNode }) {
    const [requesting, setRequesting] = useState(false);
    const [rescheduling, setRescheduling] = useState(false);
    const [confirming, setConfirming] = useState(false);

    const pending = booking.status === 'pending';
    const docs = booking.documents;
    const toCheck = docs.some((d) => d.file?.status === 'submitted');
    // Asked for by our team: a missing document, or a file that was not accepted.
    const waitingForFile = docs.some((d) => d.requested !== null || d.file?.status === 'rejected');
    // What can still be asked for: anything not already waiting for the customer.
    const canRequest = docs.some((d) => d.requested === null && d.file?.status !== 'rejected');
    // Every booking waits for the PM; a confirmed visit can also have new files to check.
    const canConfirm = (pending || toCheck) && !waitingForFile;

    const opensAt = new Date(booking.recordFrom);
    const canRecord = Date.now() >= opensAt.getTime() || booking.recordEarly;

    const confirm = () =>
        router.patch(
            `${PROJECTS_URL}/${project.id}/ocular-visit/confirm`,
            {},
            {
                preserveScroll: true,
                onStart: () => setConfirming(true),
                onFinish: () => setConfirming(false),
                onSuccess: () => toast.success(pending ? 'Visit confirmed. The customer was emailed.' : 'Documents confirmed.'),
                onError: (err) => toast.error(err.documents ?? 'The visit could not be confirmed.'),
            },
        );

    return (
        <section className="overflow-hidden rounded-xl border border-black/10 bg-white">
            <div className="flex items-stretch">
                <Tile date={booking.date} tone={pending ? 'amber' : 'gold'} />
                <div className="min-w-0 flex-1 px-4 py-3.5">
                    <p className="flex flex-wrap items-center gap-x-2 gap-y-1 text-base font-bold text-ink sm:text-lg">
                        Ocular visit booked
                        <Pill tone={pending ? 'yellow' : 'green'}>{pending ? 'Waiting for your review' : 'Confirmed'}</Pill>
                    </p>
                    <div className="mt-0.5 flex flex-wrap gap-x-3 gap-y-1 text-sm text-ink-soft">
                        <span className="inline-flex items-center gap-1.5">
                            <Clock className="size-4" /> {formatTime(booking.startTime)} – {formatTime(booking.endTime)}
                        </span>
                        <VenueLine ownership={booking.ownership} venue={booking.venue} mapUrl={project.venueMap} />
                    </div>
                </div>
            </div>

            {/* Site access documents (optional), then confirming the visit. */}
            <div className="border-t border-black/10 px-4 py-4 sm:px-5">
                <h3 className="mb-2.5 text-xs font-bold tracking-wide text-ink-soft uppercase">Site access documents (optional)</h3>
                {/* Side by side from tablets up. */}
                <div className="grid gap-3 sm:grid-cols-2">
                    {docs.map((d) => (
                        <DocumentCard key={d.type} doc={d} />
                    ))}
                </div>
            </div>
            {(toCheck || pending || waitingForFile) && (
                <div className="flex flex-col gap-3 border-t border-black/10 bg-[#fcfcfc] px-4 py-3 sm:flex-row sm:items-center sm:px-5">
                    <p className="flex-1 text-sm text-ink-soft">
                        {waitingForFile
                            ? 'Waiting for the customer to upload the documents you asked for. The visit is confirmed once they are in.'
                            : pending
                              ? toCheck
                                  ? 'Check the date and the documents sent, then confirm the visit. Move it if the date does not work.'
                                  : 'Check the date, then confirm the visit. Move it if the date does not work.'
                              : 'New files to check: confirm them, or ask for a new upload.'}
                    </p>
                    <div className="grid grid-cols-2 gap-2 sm:flex">
                        <button
                            type="button"
                            onClick={() => setRequesting(true)}
                            disabled={!canRequest || confirming}
                            className="inline-flex items-center justify-center gap-1.5 rounded-lg border border-red-400 bg-white px-3 py-2 text-sm font-bold text-red-700 hover:bg-red-50 disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            <FileUp className="size-4" /> Request documents
                        </button>
                        <button
                            type="button"
                            onClick={confirm}
                            disabled={!canConfirm || confirming}
                            className="inline-flex items-center justify-center gap-1.5 rounded-lg bg-gold px-3 py-2 text-sm font-bold text-white hover:bg-gold-dark disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            {confirming ? <Loader2 className="size-4 animate-spin" /> : <Check className="size-4" />} {pending ? 'Confirm visit' : 'Confirm documents'}
                        </button>
                    </div>
                </div>
            )}

            <div className="flex flex-col gap-3 border-t border-black/10 bg-[#fcfcfc] px-4 py-3 sm:flex-row sm:items-center sm:px-5">
                <p className="flex-1 text-sm text-ink-soft">
                    {canRecord
                        ? 'After the visit, upload the report and the venue photos for the designer.'
                        : `You can record the site assessment from ${formatDateTime(booking.recordFrom)}, when the visit starts.`}
                </p>
                <div className="grid grid-cols-1 gap-2 sm:flex">
                    <button
                        type="button"
                        onClick={() => setRescheduling(true)}
                        className="inline-flex items-center justify-center gap-1.5 rounded-lg border border-black/15 bg-white px-3 py-2 text-sm font-bold text-ink hover:border-gold"
                    >
                        <CalendarClock className="size-4" /> Reschedule visit
                    </button>
                    <button
                        type="button"
                        onClick={onRecord}
                        disabled={!canRecord}
                        className="inline-flex items-center justify-center gap-1.5 rounded-lg bg-gold px-4 py-2 text-sm font-bold text-white hover:bg-gold-dark disabled:cursor-not-allowed disabled:bg-black/10 disabled:text-ink-soft"
                    >
                        <ClipboardList className="size-4" /> {canRecord ? 'Record site assessment' : `Available from ${formatDateTime(booking.recordFrom)}`}
                    </button>
                </div>
            </div>
            {children}

            <RequestDocumentsDialog open={requesting} onOpenChange={setRequesting} projectId={project.id} docs={docs} />
            <RescheduleDialog open={rescheduling} onOpenChange={setRescheduling} projectId={project.id} booking={booking} />
        </section>
    );
}

function DocumentCard({ doc }: { doc: BookingDocument }) {
    const f = doc.file;

    if (!f) {
        return (
            <div
                className={cx(
                    'flex min-h-36 flex-col items-center justify-center gap-1 rounded-xl border border-dashed p-4 text-center',
                    doc.requested !== null ? 'border-red-300 bg-red-50/40' : 'border-black/20',
                )}
            >
                <FileText className="size-6 text-ink-soft" />
                <p className="text-sm font-bold text-ink">{doc.label}</p>
                {doc.requested !== null ? (
                    <>
                        <Pill tone="red">Requested · waiting for customer</Pill>
                        {doc.requested && <p className="text-xs break-words text-red-700">Reason: {doc.requested}</p>}
                    </>
                ) : (
                    <Pill tone="gray">Not sent (optional)</Pill>
                )}
            </div>
        );
    }

    return (
        <div className="flex min-w-0 flex-col overflow-hidden rounded-xl border border-black/10">
            <a href={f.url} target="_blank" rel="noopener" className="flex h-24 items-center justify-center bg-black/[0.03]">
                {f.isImage ? <img src={f.url} alt={doc.label} loading="lazy" className="size-full object-cover" /> : <FileText className="size-8 text-ink-soft" />}
            </a>
            <div className="grid gap-1.5 p-3">
                <div className="flex flex-wrap items-center gap-2">
                    <span className="text-sm font-bold text-ink">{doc.label}</span>
                    <Pill tone={DOC_STATUS[f.status].tone}>{DOC_STATUS[f.status].label}</Pill>
                </div>
                <p className="truncate text-xs text-ink-soft" title={f.name}>
                    {f.name}
                    {f.uploadedAt && ` · sent ${formatDate(f.uploadedAt.slice(0, 10))}`}
                </p>
                {f.status === 'rejected' && f.remarks && <p className="text-xs break-words text-red-700">Reason: {f.remarks}</p>}
                <a
                    href={f.url}
                    target="_blank"
                    rel="noopener"
                    className="inline-flex w-full items-center justify-center gap-1.5 rounded-lg border border-black/15 px-3 py-1.5 text-sm font-bold text-ink hover:border-gold sm:w-auto sm:justify-self-start"
                >
                    <Eye className="size-4" /> View
                </a>
            </div>
        </div>
    );
}

/* ---------------- Request documents ---------------- */

function RequestDocumentsDialog({ open, onOpenChange, projectId, docs }: { open: boolean; onOpenChange: (o: boolean) => void; projectId: number; docs: BookingDocument[] }) {
    const [picked, setPicked] = useState<string[]>([]);
    const [reason, setReason] = useState('');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [saving, setSaving] = useState(false);
    // Missing or sent, but not already asked for.
    const choices = docs.filter((d) => d.requested === null && d.file?.status !== 'rejected');

    const toggle = (type: string) => setPicked((list) => (list.includes(type) ? list.filter((t) => t !== type) : [...list, type]));

    const submit = () => {
        const e: Record<string, string> = {};
        if (picked.length === 0) e.types = 'Pick the document or documents you need.';
        if (!reason.trim()) e.reason = 'Give the reason. The customer will read it.';
        setErrors(e);
        if (Object.keys(e).length) return;

        router.patch(
            `${PROJECTS_URL}/${projectId}/site-access-documents/request`,
            { types: picked, reason: reason.trim() },
            {
                preserveScroll: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
                onSuccess: () => {
                    onOpenChange(false);
                    setPicked([]);
                    setReason('');
                    toast.success('Request sent. The customer was emailed.');
                },
                onError: (err) => setErrors(err as Record<string, string>),
            },
        );
    };

    return (
        <Dialog open={open} onOpenChange={(next) => !saving && onOpenChange(next)}>
            <DialogContent className="gap-0 overflow-hidden p-0 sm:max-w-lg">
                <DialogHeader className="border-b border-black/10 px-5 py-4 pr-12 text-left">
                    <DialogTitle>Request documents</DialogTitle>
                    <DialogDescription>
                        Ask for a document the customer hasn't sent, or a new file for a wrong one. The customer is emailed your reason, and the
                        visit can't be confirmed until they send it.
                    </DialogDescription>
                </DialogHeader>
                <div className="grid gap-4 px-5 py-4">
                    <div>
                        <p className="mb-2 text-sm text-ink">
                            Which do you need? <span className="text-red-600">*</span>
                        </p>
                        {/* Side by side; a picked file turns red. */}
                        <div className="grid gap-2 sm:grid-cols-2">
                            {choices.map((d) => {
                                const on = picked.includes(d.type);
                                return (
                                    <button
                                        key={d.type}
                                        type="button"
                                        role="checkbox"
                                        aria-checked={on}
                                        onClick={() => toggle(d.type)}
                                        className={cx(
                                            'flex min-w-0 items-start gap-2.5 rounded-xl border px-3 py-2.5 text-left transition',
                                            on ? 'border-red-500 bg-red-50' : cx('bg-white hover:border-red-300', errors.types ? 'border-red-400' : 'border-black/15'),
                                        )}
                                    >
                                        <span
                                            className={cx(
                                                'mt-0.5 flex size-4 shrink-0 items-center justify-center rounded border-[1.5px] text-white',
                                                on ? 'border-red-600 bg-red-600' : 'border-black/30',
                                            )}
                                        >
                                            {on && <Check className="size-3" />}
                                        </span>
                                        <span className="min-w-0">
                                            <span className="block text-sm font-bold text-ink">{d.label}</span>
                                            <span className="block truncate text-xs text-ink-soft">{d.file ? `Replace ${d.file.name}` : 'Not sent yet'}</span>
                                        </span>
                                    </button>
                                );
                            })}
                        </div>
                        {errors.types && <p className="mt-1.5 text-xs text-red-600">{errors.types}</p>}
                    </div>
                    <div>
                        <label htmlFor="request-reason" className="mb-1 block text-sm font-semibold text-ink">
                            Reason for the customer <span className="text-red-600">*</span>
                        </label>
                        <textarea
                            id="request-reason"
                            maxLength={255}
                            value={reason}
                            onChange={(e) => setReason(e.target.value)}
                            placeholder="e.g. SMX needs a venue permit for outside contractors. Please upload it by Dec 16."
                            className={cx(textareaClass, 'min-h-20', errors.reason && 'border-red-500')}
                        />
                        {errors.reason && <p className="mt-1 text-xs text-red-600">{errors.reason}</p>}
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
                        type="button"
                        onClick={submit}
                        disabled={saving}
                        className="inline-flex items-center justify-center gap-1.5 rounded-lg bg-red-600 px-4 py-2 text-sm font-bold text-white hover:bg-red-700 disabled:opacity-60"
                    >
                        {saving ? <Loader2 className="size-4 animate-spin" /> : <FileUp className="size-4" />}
                        {saving ? 'Sending…' : 'Send request'}
                    </button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

/* ---------------- Reschedule ---------------- */

type SlotsProp = { slots: Record<string, string[]>; rules: AppointmentRules } | undefined;

function RescheduleDialog({ open, onOpenChange, projectId, booking }: { open: boolean; onOpenChange: (o: boolean) => void; projectId: number; booking: OcularBooking }) {
    const page = usePage<{ ocularSlots?: SlotsProp }>();
    const data = page.props.ocularSlots;
    const [slot, setSlot] = useState<AppointmentSlot>(EMPTY_SLOT);
    const [reason, setReason] = useState('');
    const [errors, setErrors] = useState<AppointmentErrors>({});
    const [loading, setLoading] = useState(false);
    const [saving, setSaving] = useState(false);

    // The free slots load only when the pop-up opens.
    const load = () =>
        router.reload({ only: ['ocularSlots'], onStart: () => setLoading(true), onFinish: () => setLoading(false) });

    const submit = () => {
        const e: AppointmentErrors = {};
        if (!slot.date) e.date = 'Pick the new date.';
        if (!slot.time) e.time = 'Pick the new time.';
        if (!reason.trim()) e.reason = 'Give the reason. The customer will read it.';
        setErrors(e);
        if (Object.keys(e).length) return;

        router.patch(
            `${PROJECTS_URL}/${projectId}/ocular-visit/reschedule`,
            { date: slot.date, time: slot.time, reason: reason.trim() },
            {
                preserveScroll: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
                onSuccess: () => {
                    onOpenChange(false);
                    setSlot(EMPTY_SLOT);
                    setReason('');
                    toast.success('Visit moved. The customer was emailed the new date.');
                },
                onError: (err) => setErrors(err as AppointmentErrors),
            },
        );
    };

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                if (saving) return;
                if (next) load();
                onOpenChange(next);
            }}
        >
            <DialogContent className="max-h-[90vh] gap-0 overflow-y-auto p-0 sm:max-w-3xl max-sm:inset-0 max-sm:h-dvh max-sm:max-h-none max-sm:max-w-none max-sm:translate-x-0 max-sm:translate-y-0 max-sm:rounded-none">
                <DialogHeader className="border-b border-black/10 px-5 py-4 pr-12 text-left">
                    <DialogTitle>Reschedule the ocular visit</DialogTitle>
                    <DialogDescription>
                        Now {formatDate(booking.date)}, {formatTime(booking.startTime)}. Same rules as the customer's booking: Monday to Saturday, 2-hour slots, free slots only.
                    </DialogDescription>
                </DialogHeader>
                <div className="grid gap-4 px-5 py-4">
                    {loading || !data ? (
                        <p className="flex items-center gap-2 py-10 text-sm text-ink-soft">
                            <Loader2 className="size-4 animate-spin" /> Loading the free slots…
                        </p>
                    ) : (
                        <SlotPicker
                            noun="ocular visit"
                            slot={slot}
                            setSlot={setSlot}
                            errors={errors}
                            availableSlots={data.slots}
                            rules={{ ...data.rules, reasonMax: 500 }}
                        />
                    )}
                    <div>
                        <label htmlFor="resched-reason" className="mb-1 block text-sm font-semibold text-ink">
                            Reason for the customer <span className="text-red-600">*</span>
                        </label>
                        <textarea
                            id="resched-reason"
                            maxLength={500}
                            value={reason}
                            onChange={(e) => setReason(e.target.value)}
                            placeholder="e.g. The venue permit has not arrived yet."
                            className={cx(textareaClass, 'min-h-20', errors.reason && 'border-red-500')}
                        />
                        {errors.reason && <p className="mt-1 text-xs text-red-600">{errors.reason}</p>}
                        {errors.ocularVisit && <p className="mt-1 text-xs text-red-600">{errors.ocularVisit}</p>}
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
                        type="button"
                        onClick={submit}
                        disabled={saving || loading || !data}
                        className="inline-flex items-center justify-center gap-1.5 rounded-lg bg-gold px-4 py-2 text-sm font-bold text-white hover:bg-gold-dark disabled:opacity-60"
                    >
                        {saving ? <Loader2 className="size-4 animate-spin" /> : <CalendarClock className="size-4" />}
                        {saving ? 'Moving…' : 'Move visit'}
                    </button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

/* ---------------- Held ---------------- */

function HeldCard({ project, assessment: a, onUpdate, children }: { project: Project; assessment: SiteAssessment; onUpdate: (() => void) | null; children: ReactNode }) {
    const [photo, setPhoto] = useState<number | null>(null);

    return (
        <section className="overflow-hidden rounded-xl border border-black/10 bg-white">
            <div className="flex items-stretch">
                <Tile date={a.assessedOn} tone="green" />
                <div className="min-w-0 flex-1 px-4 py-3.5">
                    <p className="flex flex-wrap items-center gap-x-2 gap-y-1 text-base font-bold text-ink sm:text-lg">
                        Ocular visit held
                        <Pill tone="green">Assessment recorded</Pill>
                    </p>
                    <div className="mt-0.5 flex flex-wrap gap-x-3 gap-y-1 text-sm text-ink-soft">
                        {a.startTime && a.endTime && (
                            <span className="inline-flex items-center gap-1.5">
                                <Clock className="size-4" /> {formatTime(a.startTime)} – {formatTime(a.endTime)}
                            </span>
                        )}
                        {a.ownership !== undefined && <VenueLine ownership={a.ownership} venue={project.venue} mapUrl={project.venueMap} />}
                        <span>
                            Recorded by {a.recordedBy}, {formatDateTime(a.recordedAt)}
                        </span>
                    </div>
                </div>
            </div>

            <div className="grid gap-4 border-t border-black/10 px-4 py-4 sm:px-5 md:grid-cols-2">
                <div className="min-w-0">
                    <h3 className="mb-1.5 text-xs font-bold tracking-wide text-ink-soft uppercase">Notes for the designer</h3>
                    <p className="text-sm whitespace-pre-line text-ink">{a.findings || <span className="text-ink-soft">No notes were added.</span>}</p>
                </div>
                <div className="min-w-0">
                    <h3 className="mb-1.5 text-xs font-bold tracking-wide text-ink-soft uppercase">Report</h3>
                    <a
                        href={a.report.url || undefined}
                        target="_blank"
                        rel="noopener"
                        className="flex min-w-0 items-center gap-3 rounded-lg border border-black/10 px-3 py-2 text-sm hover:border-gold"
                    >
                        <FileText className="size-4 shrink-0 text-gold-dark" />
                        <span className="min-w-0 flex-1 truncate font-semibold text-ink">{a.report.name}</span>
                        <span className="text-xs font-bold text-gold-dark">View</span>
                    </a>
                </div>
            </div>

            {a.photos.length > 0 && (
                <div className="border-t border-black/10 px-4 py-4 sm:px-5">
                    <h3 className="mb-2.5 text-xs font-bold tracking-wide text-ink-soft uppercase">Venue photos · {a.photos.length}</h3>
                    <ul className="grid grid-cols-3 gap-2 sm:grid-cols-5 lg:grid-cols-6">
                        {a.photos.map((p, i) => (
                            <li key={p.id}>
                                <button
                                    type="button"
                                    onClick={() => setPhoto(i)}
                                    aria-label={`Open ${p.name}`}
                                    className="block aspect-square w-full overflow-hidden rounded-lg border border-black/10 bg-neutral-100 hover:border-gold"
                                >
                                    {p.url && <img src={p.url} alt={p.name} loading="lazy" className="size-full object-cover" />}
                                </button>
                            </li>
                        ))}
                    </ul>
                    <PhotoViewer photos={a.photos} index={photo} onIndex={setPhoto} caption={`Ocular visit on ${formatDate(a.assessedOn)}`} />
                </div>
            )}

            {onUpdate && (
                <div className="flex justify-end border-t border-black/10 bg-[#fcfcfc] px-4 py-3 sm:px-5">
                    <button
                        type="button"
                        onClick={onUpdate}
                        className="inline-flex w-full items-center justify-center gap-1.5 rounded-lg border border-black/15 bg-white px-4 py-2 text-sm font-bold text-ink hover:border-gold sm:w-auto"
                    >
                        <Pencil className="size-4" /> Update assessment
                    </button>
                </div>
            )}
            {children}
            {!onUpdate && (
                <p className="flex items-center gap-1.5 border-t border-black/10 px-4 py-2.5 text-xs text-ink-soft sm:px-5">
                    <CheckCircle2 className="size-3.5" /> Shared with the customer and the Design Specialist.
                </p>
            )}
        </section>
    );
}
