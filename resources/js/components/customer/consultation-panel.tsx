import { router } from '@inertiajs/react';
import { CalendarCheck, CalendarClock, CircleCheck, Clock, Copy, Download, ExternalLink, Eye, FileText, MapPin, Receipt, Ruler, Sparkles, Users, Video, X } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import {
    Block,
    BlockHeader,
    BookingGuide,
    DateTile,
    EMPTY_SLOT,
    HistoryFold,
    Notice,
    ReasonField,
    SlotPicker,
    Tip,
    addMinutes,
    durationText,
} from '@/components/customer/appointment-parts';
import type { AppointmentErrors, AppointmentSlot } from '@/components/customer/appointment-parts';
import { addDaysISO, formatDate, formatLongDate, formatTime } from '@/components/customer/project-types';
import type { AppointmentSchedule, ConsultationInfo, ConsultationRules } from '@/components/customer/project-types';
import { DangerButton, GoldButton, OutlineButton, Pill } from '@/components/dashboard/ui';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';

/*
 * Schedule a consultation appointment (Plan Project, step 1).
 *
 * The customer picks a date, a 1-hour slot, and online or face to face.
 * Face to face also needs the place (one line, any address; the customer's
 * choice is final). A day with every slot taken shows as "Booked".
 * Monday to Saturday, 9:00 AM – 5:00 PM, at least 7 days ahead and before
 * the event date. A booking is confirmed right away.
 *
 * The customer can reschedule or cancel, with a reason, until the day before
 * the appointment. Earlier bookings stay in the history with the reason.
 *
 * Layout (same as the ocular visit): booking is one card with a 4-step guide
 * (date · time · how to meet · book), the form, and a summary bar with Book.
 * Booked and held are one card each: a date tile, then before / after (or the
 * decision), with earlier bookings folded at the bottom.
 */

type Props = {
    projectId: number;
    consultation: ConsultationInfo;
    availableSlots: Record<string, string[]>;
    rules: ConsultationRules;
    /** The decision recorded after the consultation (null until then). */
    decision: 'proceed' | 'hold' | 'cancelled' | null;
};

const DECISION_TEXT: Record<'proceed' | 'hold' | 'cancelled', string> = {
    proceed: 'You decided to go ahead with the project.',
    hold: 'You put the project on hold for now.',
    cancelled: 'You decided not to go ahead with the project.',
};

type Slot = AppointmentSlot;
type Errors = AppointmentErrors;

export default function ConsultationPanel({ projectId, consultation, availableSlots, rules, decision }: Props) {
    const base = `/customer/projects/${projectId}/consultation`;
    const { current, history, canBook, bookingBlockedReason, canChange, changeBlockedReason, officeAddress, placeMax } = consultation;
    // The consultation that took place, shown as the summary; the rest stay in History.
    const held = history.find((s) => s.status === 'completed') ?? null;
    const earlier = history.filter((s) => s !== held);

    const [slot, setSlot] = useState<Slot>(EMPTY_SLOT);
    const [errors, setErrors] = useState<Errors>({});
    const [saving, setSaving] = useState(false);
    const [dialog, setDialog] = useState<'reschedule' | 'cancel' | null>(null);
    const [reason, setReason] = useState('');

    const openDialog = (kind: 'reschedule' | 'cancel') => {
        setSlot(
            kind === 'reschedule'
                ? { ...EMPTY_SLOT, meetingMode: current?.meetingMode ?? '', meetingPlace: current?.meetingPlace ?? '' }
                : EMPTY_SLOT,
        );
        setReason('');
        setErrors({});
        setDialog(kind);
    };

    /** Checks the form before sending; the server checks everything again. */
    const checkSlot = (): Errors => {
        const e: Errors = {};
        if (!slot.meetingMode) e.meetingMode = 'Choose online or face to face.';
        else if (slot.meetingMode === 'face_to_face' && !slot.meetingPlace.trim()) e.meetingPlace = 'Tell us where to meet.';
        if (!slot.date) e.date = 'Pick a date.';
        else if (!slot.time) e.time = 'Pick a time.';
        return e;
    };

    const send = (method: 'post' | 'patch', url: string, data: Record<string, string>, done: string) => {
        setSaving(true);
        router[method](url, data, {
            preserveScroll: true,
            onSuccess: (page) => {
                // A rule broken on the server comes back as an error, not a success.
                const serverErrors = (page.props.errors ?? {}) as Errors;
                if (Object.keys(serverErrors).length > 0) {
                    setErrors(serverErrors);
                    return;
                }
                toast.success(done);
                setSlot(EMPTY_SLOT);
                setReason('');
                setDialog(null);
                setErrors({});
            },
            onError: (serverErrors) => setErrors(serverErrors as Errors),
            onFinish: () => setSaving(false),
        });
    };

    const book = () => {
        const e = checkSlot();
        setErrors(e);
        if (Object.keys(e).length === 0) send('post', base, slot, 'Your consultation is booked.');
    };

    const reschedule = () => {
        const e = checkSlot();
        if (!reason.trim()) e.reason = 'Please give a reason.';
        setErrors(e);
        if (Object.keys(e).length === 0) send('patch', `${base}/reschedule`, { ...slot, reason }, 'Your consultation has been moved.');
    };

    const cancel = () => {
        if (!reason.trim()) return setErrors({ reason: 'Please give a reason.' });
        send('patch', `${base}/cancel`, { reason }, 'Your consultation has been cancelled.');
    };

    return (
        <div className="grid gap-4">
            {errors.consultation && !dialog && <Notice tone="error">{errors.consultation}</Notice>}

            {current ? (
                /* Booked: one card. The date and how we meet, then before / after the consultation, then earlier bookings. */
                <section className="overflow-hidden rounded-xl border border-black/10 bg-white">
                    <div className="flex items-stretch">
                        <DateTile date={current.date} tone="gold" />
                        <div className="min-w-0 flex-1 p-4">
                            <p className="text-base font-bold text-ink sm:text-lg">
                                {formatTime(current.startTime)} – {formatTime(current.endTime)}
                                <Pill tone="green" className="ml-2 align-middle">
                                    Confirmed
                                </Pill>
                            </p>
                            <MeetingLine schedule={current} />
                            {current.meetingLink && <MeetingLinkBox link={current.meetingLink} sentAt={current.meetingLinkSentAt ?? null} />}
                            {current.remarks && (
                                <p className="mt-1 text-xs text-ink-soft">
                                    {current.remarks}
                                    {current.changedBy && ` — by ${current.changedBy}`}
                                </p>
                            )}
                        </div>
                    </div>
                    <div className="grid grid-cols-1 divide-y divide-black/10 border-t border-black/10 md:grid-cols-2 md:divide-x md:divide-y-0">
                        <div className="p-4">
                            <h4 className="font-bold text-ink">Before the consultation</h4>
                            <ul className="mt-2 grid gap-2 text-sm text-ink">
                                <Tip icon={Sparkles}>Think about the look you want. Photos you like help a lot.</Tip>
                                <Tip icon={Users}>Have your guest count and budget in mind.</Tip>
                                {current.meetingMode === 'online' ? (
                                    <Tip icon={Video}>
                                        {current.meetingLink
                                            ? `Join with the meeting link above at ${formatTime(current.startTime)}.`
                                            : 'We send the video link before the meeting.'}
                                    </Tip>
                                ) : (
                                    <Tip icon={MapPin}>Please be on time at the place you chose.</Tip>
                                )}
                            </ul>
                            {canChange ? (
                                <div className="mt-4 grid gap-2">
                                    <div className="flex flex-col gap-2 sm:flex-row">
                                        <OutlineButton onClick={() => openDialog('reschedule')} className="w-full sm:w-auto">
                                            <CalendarClock className="size-4" /> Reschedule
                                        </OutlineButton>
                                        <DangerButton onClick={() => openDialog('cancel')} className="w-full sm:w-auto">
                                            <X className="size-4" /> Cancel
                                        </DangerButton>
                                    </div>
                                    <p className="text-xs text-ink-soft">You can change it until {formatDate(addDaysISO(current.date, -rules.changeCutoffDays))}.</p>
                                </div>
                            ) : (
                                changeBlockedReason && <p className="mt-4 text-xs text-ink-soft">{changeBlockedReason}</p>
                            )}
                        </div>
                        <div className="p-4">
                            <h4 className="font-bold text-ink">After the consultation</h4>
                            <ul className="mt-2 grid gap-2 text-sm text-ink">
                                <Tip icon={CircleCheck}>You decide whether to go ahead with the project.</Tip>
                                <Tip icon={Receipt}>If you go ahead, your reservation fee bill comes next. It reserves your date.</Tip>
                                <Tip icon={Ruler}>If your venue needs checking, you then book an ocular visit.</Tip>
                            </ul>
                        </div>
                    </div>
                    <HistoryFold earlier={earlier} />
                </section>
            ) : canBook ? (
                /*
                 * One edge-to-edge card: the 4 booking steps across the top, the form
                 * (calendar left; time and how to meet right) and the summary bar with
                 * the Book button. The "what to do" line is in the page header, so the
                 * card has no title of its own.
                 */
                <section className="overflow-hidden rounded-xl border border-black/10 bg-white">
                    <BookingGuide
                        steps={[
                            {
                                title: 'Pick a date',
                                short: 'Date',
                                hint: rules.bookBy ? `Mon–Sat, by ${formatDate(rules.bookBy)}` : `Mon–Sat, ${rules.leadDays}+ days ahead`,
                                done: !!slot.date,
                            },
                            { title: 'Pick a time', short: 'Time', hint: durationText(rules.slotMinutes), done: !!slot.time },
                            {
                                title: 'Choose how to meet',
                                short: 'Meet',
                                hint: 'Online or in person',
                                done: slot.meetingMode === 'online' || (slot.meetingMode === 'face_to_face' && !!slot.meetingPlace.trim()),
                            },
                            { title: 'Book', short: 'Book', hint: 'Confirmed right away', done: false },
                        ]}
                    />

                    {/* The booking week: past its last day the project is cancelled (ConsultationDeadlines). */}
                    {rules.bookBy && (
                        <p className="flex items-start gap-2 border-b border-amber-300/60 bg-amber-50 px-4 py-2.5 text-sm text-amber-900 sm:px-5">
                            <CalendarClock className="mt-0.5 size-4 shrink-0" />
                            <span>
                                Book by <strong>{formatDate(rules.bookBy)}</strong>
                                {rules.bookByText ? `, ${rules.bookByText}` : ''}, or this project will be cancelled.
                            </span>
                        </p>
                    )}

                    <div className="p-4 sm:p-5">
                        <SlotPicker
                            noun="consultation"
                            withMeetingMode
                            officeAddress={officeAddress}
                            placeMax={placeMax}
                            slot={slot}
                            setSlot={setSlot}
                            errors={errors}
                            availableSlots={availableSlots}
                            rules={rules}
                        />
                    </div>

                    {/* What the customer picked, with the Book button. */}
                    <div className="flex flex-col gap-3 border-t border-gold/40 bg-gold/10 px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                        <div className="min-w-0">
                            <p className="text-[11px] font-bold tracking-wide text-gold-dark uppercase">Your booking</p>
                            <p className="text-sm font-bold break-words text-ink">{bookingSummary(slot, rules.slotMinutes) ?? 'No date, time or meeting type picked yet'}</p>
                            {(errors.date || errors.time || errors.meetingMode || errors.meetingPlace) && (
                                <p className="mt-0.5 text-xs text-red-700" role="alert">
                                    {[errors.date, errors.time, errors.meetingMode, errors.meetingPlace].filter(Boolean).join(' ')}
                                </p>
                            )}
                        </div>
                        <GoldButton onClick={book} disabled={saving} className="w-full shrink-0 sm:w-auto">
                            {saving ? 'Booking…' : 'Book Consultation'}
                        </GoldButton>
                    </div>
                </section>
            ) : held ? (
                /* Held: one card. The date and how we met, then the decision, then earlier bookings. */
                <section className="overflow-hidden rounded-xl border border-black/10 bg-white">
                    <div className="flex items-stretch">
                        <DateTile date={held.date} tone="green" />
                        <div className="min-w-0 flex-1 p-4">
                            <p className="text-base font-bold text-ink sm:text-lg">
                                Consultation held
                                <Pill tone="green" className="ml-2 align-middle">
                                    Done
                                </Pill>
                            </p>
                            <p className="text-sm text-ink-soft">
                                {formatTime(held.startTime)} – {formatTime(held.endTime)}
                            </p>
                            <MeetingLine schedule={held} />
                        </div>
                    </div>
                    <p className="flex items-start gap-2 border-t border-black/10 bg-neutral-50 p-4 text-sm text-ink">
                        {decision ? (
                            <>
                                <CircleCheck className="mt-0.5 size-4 shrink-0 text-green-700" /> {DECISION_TEXT[decision]}
                            </>
                        ) : (
                            <>
                                <Clock className="mt-0.5 size-4 shrink-0 text-ink-soft" /> Our team is recording the outcome of your consultation.
                            </>
                        )}
                    </p>
                    {consultation.notesFile && (
                        <div className="flex min-w-0 flex-wrap items-center gap-x-3 gap-y-1 border-t border-black/10 px-4 py-3 text-sm">
                            <FileText className="size-4 shrink-0 text-gold-dark" />
                            <span className="min-w-0 flex-1 truncate text-ink" title={consultation.notesFile.name}>
                                <span className="text-ink-soft">Consultation notes: </span>
                                {consultation.notesFile.name}
                            </span>
                            {consultation.notesFile.viewable && (
                                <a href={consultation.notesFile.url} target="_blank" rel="noopener" className="inline-flex items-center gap-1 text-xs font-bold text-gold-dark hover:underline">
                                    <Eye className="size-3.5" /> View
                                </a>
                            )}
                            <a href={`${consultation.notesFile.url}?download=1`} className="inline-flex items-center gap-1 text-xs font-bold text-gold-dark hover:underline">
                                <Download className="size-3.5" /> Download
                            </a>
                        </div>
                    )}
                    <HistoryFold earlier={earlier} />
                </section>
            ) : (
                bookingBlockedReason && (
                    <Block>
                        <BlockHeader title="Consultation" icon={<CalendarCheck className="size-5" />} />
                        <Notice>{bookingBlockedReason}</Notice>
                    </Block>
                )
            )}

            <Dialog open={dialog === 'reschedule'} onOpenChange={(open) => !open && setDialog(null)}>
                <DialogContent className="max-h-[90vh] overflow-y-auto p-4 sm:max-w-3xl sm:p-6">
                    <DialogHeader>
                        <DialogTitle>Reschedule consultation</DialogTitle>
                        <DialogDescription>
                            {current && `Currently ${formatLongDate(current.date)}, ${formatTime(current.startTime)}. `}
                            Pick a new date and time, and tell us why.
                        </DialogDescription>
                    </DialogHeader>
                    {errors.consultation && <Notice tone="error">{errors.consultation}</Notice>}
                    <SlotPicker
                        noun="consultation"
                        withMeetingMode
                        officeAddress={officeAddress}
                        placeMax={placeMax}
                        slot={slot}
                        setSlot={setSlot}
                        errors={errors}
                        availableSlots={availableSlots}
                        rules={rules}
                    />
                    <ReasonField id="consultation-reason" value={reason} onChange={setReason} error={errors.reason} max={rules.reasonMax} />
                    <DialogFooter>
                        <OutlineButton onClick={() => setDialog(null)}>Back</OutlineButton>
                        <GoldButton onClick={reschedule} disabled={saving}>
                            {saving ? 'Saving…' : 'Move Consultation'}
                        </GoldButton>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <Dialog open={dialog === 'cancel'} onOpenChange={(open) => !open && setDialog(null)}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Cancel consultation</DialogTitle>
                        <DialogDescription>
                            {current && `${formatLongDate(current.date)}, ${formatTime(current.startTime)}. `}
                            You can book a new one afterwards.
                        </DialogDescription>
                    </DialogHeader>
                    {errors.consultation && <Notice tone="error">{errors.consultation}</Notice>}
                    <ReasonField id="consultation-reason" value={reason} onChange={setReason} error={errors.reason} max={rules.reasonMax} />
                    <DialogFooter>
                        <OutlineButton onClick={() => setDialog(null)}>Keep It</OutlineButton>
                        <DangerButton onClick={cancel} disabled={saving}>
                            {saving ? 'Cancelling…' : 'Cancel Consultation'}
                        </DangerButton>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </div>
    );
}

/** "Online" (with the link box below once sent), "Online · our team sends the meeting link…", or "Face to face · <place>". */
function MeetingLine({ schedule: s }: { schedule: AppointmentSchedule }) {
    if (!s.meetingMode) return null;
    const online = s.meetingMode === 'online';
    const Icon = online ? Video : MapPin;

    return (
        <p className="mt-0.5 flex items-start gap-1.5 text-sm text-ink-soft">
            <Icon className="mt-0.5 size-4 shrink-0" />
            <span className="min-w-0 break-words">
                {online
                    ? s.meetingLink
                        ? 'Online'
                        : 'Online · our team sends the meeting link here and by email before the meeting'
                    : `Face to face · ${s.meetingPlace ?? 'place to be confirmed'}`}
            </span>
        </p>
    );
}

/** "Monday, December 7, 2026 · 10:00 AM – 11:00 AM · Online", or null when nothing is picked. */
function bookingSummary(slot: Slot, slotMinutes: number): string | null {
    const parts: string[] = [];
    if (slot.date) parts.push(formatLongDate(slot.date));
    if (slot.time) parts.push(`${formatTime(slot.time)} – ${formatTime(addMinutes(slot.time, slotMinutes))}`);
    if (slot.meetingMode === 'online') parts.push('Online');
    if (slot.meetingMode === 'face_to_face') parts.push(slot.meetingPlace.trim() ? `Face to face at ${slot.meetingPlace.trim()}` : 'Face to face');
    return parts.length > 0 ? parts.join(' · ') : null;
}

/** The meeting link our team sent, with Copy and Join meeting. */
function MeetingLinkBox({ link, sentAt }: { link: string; sentAt: string | null }) {
    const copy = () =>
        navigator.clipboard?.writeText(link).then(
            () => toast.success('Link copied.'),
            () => toast.error('The link could not be copied.'),
        );
    const sent = sentAt
        ? new Date(sentAt).toLocaleString('en-US', { month: 'short', day: 'numeric', year: 'numeric', hour: 'numeric', minute: '2-digit' })
        : null;

    return (
        <div className="mt-3 flex flex-wrap items-center gap-2 rounded-lg border border-gold/30 bg-gold/5 px-3 py-2.5">
            <div className="min-w-0 flex-1 basis-48">
                <p className="text-[11px] font-bold tracking-wide text-gold-dark uppercase">Meeting link</p>
                <a href={link} target="_blank" rel="noreferrer" className="block truncate text-sm text-ink hover:underline" title={link}>
                    {link}
                </a>
                <p className="text-xs text-ink-soft">{sent ? `Sent ${sent} · also in your email` : 'Also in your email'}</p>
            </div>
            <OutlineButton onClick={copy}>
                <Copy className="size-4" /> Copy
            </OutlineButton>
            <a
                href={link}
                target="_blank"
                rel="noreferrer"
                className="inline-flex items-center gap-1.5 rounded-lg bg-gold px-3.5 py-2 text-sm font-bold text-white hover:bg-gold-dark"
            >
                <ExternalLink className="size-4" /> Join meeting
            </a>
        </div>
    );
}
