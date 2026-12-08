import { router } from '@inertiajs/react';
import { CalendarClock, Loader2 } from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { toast } from 'sonner';
import DatePicker from '@/components/customer/date-picker';
import { addDaysISO, formatDate, fromISO } from '@/components/customer/project-types';
import { cx, inputClass, textareaClass } from '@/components/dashboard/ui';
import { PROJECTS_URL } from '@/components/project-manager/steps/step-ui';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import type { EventCalendar, Project } from '@/data/project-manager/projects';
import { eventTimeProblem } from '@/lib/event-times';

/*
 * Project Manager > a project > Move event date.
 *
 * For causes beyond either party's control (a typhoon, government restrictions, the venue
 * closing). The new date is agreed with the customer first; only later dates can be picked,
 * and a day that already has the most events the business takes on one day is greyed out.
 * Saving records the move with its reason; the signed contract stays as it is.
 */

const REASON_MAX = 500;

type Errors = Partial<Record<'startDate' | 'endDate' | 'startTime' | 'endTime' | 'reason' | 'date', string>>;

type Props = { open: boolean; onClose: () => void; project: Project; usingSample: boolean };

/** Days between two 'YYYY-MM-DD' dates. */
const daysBetween = (a: string, b: string) => Math.round((fromISO(b).getTime() - fromISO(a).getTime()) / 86_400_000);

const range = (start: string, end: string) => (end && end !== start ? `${formatDate(start)} – ${formatDate(end)}` : formatDate(start));

export default function MoveEventDialog({ open, onClose, project, usingSample }: Props) {
    const custom = project.requestType === 'custom';
    const currentEnd = project.endDate ?? project.eventDate;
    const length = Math.max(0, daysBetween(project.eventDate, currentEnd));

    const [start, setStart] = useState('');
    const [end, setEnd] = useState('');
    const [startTime, setStartTime] = useState(project.startTime ?? '');
    const [endTime, setEndTime] = useState(project.endTime ?? '');
    const [reason, setReason] = useState('');
    const [errors, setErrors] = useState<Errors>({});
    const [saving, setSaving] = useState(false);
    const calendar = useEventCalendar(open && !usingSample);

    useEffect(() => {
        if (!open) return;
        setStart('');
        setEnd('');
        setStartTime(project.startTime ?? '');
        setEndTime(project.endTime ?? '');
        setReason('');
        setErrors({});
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open]);

    // A standard event can't move to a day at the limit; other days with events, and custom
    // projects' target days, show a dot. A custom project's dates are a target: nothing blocks it.
    const { full, markers } = useMemo(() => {
        const full: Record<string, string> = {};
        const markers: Record<string, string> = {};
        if (calendar.data) {
            const blocks = calendar.data.blocks !== false;
            const note = (day: string, text: string) => (markers[day] = markers[day] ? `${markers[day]} · ${text}` : text);
            for (const [day, count] of Object.entries(calendar.data.days)) {
                const text = count === 1 ? '1 other event' : `${count} other events`;
                if (blocks && count >= calendar.data.perDay) full[day] = `Fully booked (${count} events)`;
                else note(day, text);
            }
            for (const [day, count] of Object.entries(calendar.data.customDays ?? {})) {
                if (!full[day]) note(day, count === 1 ? '1 custom project target' : `${count} custom project targets`);
            }
        }
        return { full, markers };
    }, [calendar.data]);

    // A standard event keeps its number of days.
    const newEnd = custom ? end : start ? addDaysISO(start, length) : '';

    const contract = project.contract;
    const installation = project.execution?.installation;
    const changes: string[] = [
        'The event date on the project and the calendar.',
        contract?.finalBill || project.billings.length ? 'The final bill is due by the new last day of the event.' : '',
        contract?.status === 'issued' ? 'The unsigned contract is reissued with the new date.' : '',
        contract && ['signed', 'verified'].includes(contract.status) ? 'The signed contract stays as it is; this move and its reason are kept with the project.' : '',
        installation && installation.state !== 'done' ? 'The installation is flagged until you reschedule it for the new date.' : '',
        'The customer is emailed the new date and the reason.',
    ].filter(Boolean);

    const submit = () => {
        const e: Errors = {};
        if (!start) e.startDate = 'Choose the new event date.';
        if (custom && start && !end) e.endDate = 'Choose the last day of the event.';
        if (!custom && !startTime) e.startTime = 'Choose the start time.';
        if (!custom && !endTime) e.endTime = 'Choose the end time.';
        if (!custom && startTime && endTime && eventTimeProblem(startTime, endTime)) e.endTime = eventTimeProblem(startTime, endTime) ?? undefined;
        if (custom && start && end) {
            for (let d = start; d <= end; d = addDaysISO(d, 1)) {
                if (full[d]) {
                    e.endDate = `${formatDate(d)} is fully booked. Pick other dates.`;
                    break;
                }
            }
        }
        if (!reason.trim()) e.reason = 'Give the reason for moving the event.';
        setErrors(e);
        if (Object.keys(e).length) return;

        if (usingSample) {
            toast.info('Moving the event date works with the real data.');
            return;
        }

        router.patch(
            `${PROJECTS_URL}/${project.id}/event-date`,
            { startDate: start, endDate: custom ? end : null, startTime: custom ? null : startTime, endTime: custom ? null : endTime, reason: reason.trim() },
            {
                preserveScroll: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
                onSuccess: () => {
                    onClose();
                    toast.success(`Event moved to ${range(start, newEnd)}. The customer was emailed the new date.`);
                },
                onError: (err) => {
                    setErrors(err as Errors);
                    if (err.date) toast.error(err.date);
                },
            },
        );
    };

    const earliest = calendar.data?.earliest ?? addDaysISO(project.eventDate, 1);

    return (
        <Dialog open={open} onOpenChange={(o) => !saving && !o && onClose()}>
            <DialogContent className="max-h-[94vh] gap-0 overflow-y-auto p-0 sm:max-w-2xl">
                <DialogHeader className="border-b border-black/10 px-5 py-4 pr-12 text-left">
                    <DialogTitle>Move event date</DialogTitle>
                    <DialogDescription>
                        Now {range(project.eventDate, currentEnd)}. For causes beyond either party's control; agree on the new date with the customer first.
                    </DialogDescription>
                </DialogHeader>

                <div className="grid gap-4 px-5 py-4">
                    <Field id="move-event-date" label={custom ? 'New dates' : 'New event date'} error={errors.startDate ?? errors.endDate ?? errors.date}>
                        {calendar.loading && !calendar.data ? (
                            <p className="flex items-center gap-2 rounded-lg border border-black/10 px-3 py-6 text-sm text-ink-soft">
                                <Loader2 className="size-4 animate-spin" /> Loading the other events…
                            </p>
                        ) : (
                            <DatePicker
                                id="move-event-date"
                                mode={custom ? 'range' : 'single'}
                                value={start}
                                endValue={end}
                                onChange={(d) => {
                                    setStart(d);
                                    setErrors({});
                                }}
                                onRangeChange={(s, e) => {
                                    setStart(s);
                                    setEnd(e);
                                    setErrors({});
                                }}
                                minDate={earliest}
                                maxDate={calendar.data?.latest}
                                afterMaxText="Up to a year after the current date."
                                tooSoonText="Only later dates can be picked."
                                disabledDates={[]}
                                unavailableDates={full}
                                markers={markers}
                                markerLabel="Other events that day"
                                eventDate={project.eventDate}
                                hint={
                                    !calendar.data
                                        ? 'Only later dates can be picked.'
                                        : calendar.data.blocks === false
                                          ? 'A custom project\'s dates are a target: dots show other events and custom projects to weigh.'
                                          : `Days with ${calendar.data.perDay} events are fully booked. Custom project targets show as dots.`
                                }
                                hasError={Boolean(errors.startDate || errors.endDate || errors.date)}
                            />
                        )}
                    </Field>

                    {!custom && (
                        <div className="grid gap-3 sm:grid-cols-2">
                            <Field id="move-event-start" label="Event starts" error={errors.startTime}>
                                <input
                                    id="move-event-start"
                                    type="time"
                                    value={startTime}
                                    onChange={(e) => {
                                        setStartTime(e.target.value);
                                        setErrors((x) => ({ ...x, startTime: undefined }));
                                    }}
                                    className={cx(inputClass, errors.startTime && 'border-red-500')}
                                />
                            </Field>
                            <Field id="move-event-end" label="Event ends" error={errors.endTime}>
                                <input
                                    id="move-event-end"
                                    type="time"
                                    value={endTime}
                                    onChange={(e) => {
                                        setEndTime(e.target.value);
                                        setErrors((x) => ({ ...x, endTime: undefined }));
                                    }}
                                    className={cx(inputClass, errors.endTime && 'border-red-500')}
                                />
                            </Field>
                        </div>
                    )}

                    <Field id="move-event-reason" label="Reason" error={errors.reason}>
                        <textarea
                            id="move-event-reason"
                            maxLength={REASON_MAX}
                            value={reason}
                            onChange={(e) => {
                                setReason(e.target.value);
                                setErrors((x) => ({ ...x, reason: undefined }));
                            }}
                            placeholder="Typhoon signal no. 3 was raised over the venue's area on the event day."
                            className={cx(textareaClass, 'min-h-20', errors.reason && 'border-red-500')}
                        />
                    </Field>

                    <div className="rounded-lg border border-black/10 bg-neutral-50 px-4 py-3">
                        <p className="text-sm font-bold text-ink">{start ? `Moving to ${range(start, newEnd)}` : 'What changes'}</p>
                        <ul className="mt-1.5 grid gap-1 text-sm text-ink-soft">
                            {changes.map((c) => (
                                <li key={c} className="flex gap-2">
                                    <span className="mt-2 size-1 shrink-0 rounded-full bg-ink-soft" aria-hidden />
                                    {c}
                                </li>
                            ))}
                        </ul>
                    </div>
                </div>

                <DialogFooter className="gap-2 border-t border-black/10 px-5 py-3 sm:gap-2">
                    <button
                        type="button"
                        onClick={onClose}
                        disabled={saving}
                        className="inline-flex items-center justify-center gap-1.5 rounded-lg border border-black/15 bg-white px-3 py-2 text-sm font-bold text-ink hover:border-gold disabled:opacity-60"
                    >
                        Cancel
                    </button>
                    <button
                        type="button"
                        onClick={submit}
                        disabled={saving}
                        className="inline-flex items-center justify-center gap-1.5 rounded-lg bg-gold px-4 py-2 text-sm font-bold text-white hover:bg-gold-dark disabled:opacity-70"
                    >
                        {saving ? <Loader2 className="size-4 animate-spin" /> : <CalendarClock className="size-4" />} {saving ? 'Saving…' : 'Move event'}
                    </button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

/** The other events per day, loaded once when the dialog first opens. */
function useEventCalendar(enabled: boolean) {
    const [data, setData] = useState<EventCalendar | null>(null);
    const [loading, setLoading] = useState(false);
    const busy = useRef(false);

    useEffect(() => {
        if (!enabled || data || busy.current) return;
        busy.current = true;
        router.reload({
            only: ['eventCalendar'],
            onStart: () => setLoading(true),
            onSuccess: (page) => setData((page.props as { eventCalendar?: EventCalendar }).eventCalendar ?? null),
            onFinish: () => {
                busy.current = false;
                setLoading(false);
            },
        });
    }, [enabled, data]);

    return { data, loading };
}

function Field({ id, label, error, children }: { id: string; label: string; error?: string; children: ReactNode }) {
    return (
        <div>
            <label htmlFor={id} className="mb-1 block text-sm font-semibold text-ink">
                {label}
            </label>
            {children}
            {error && <p className="mt-1 text-xs text-red-600">{error}</p>}
        </div>
    );
}
