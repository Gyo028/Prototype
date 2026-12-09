import { router } from '@inertiajs/react';
import { AlertTriangle, CalendarClock, Check, CircleOff, Download, ExternalLink, FileText, FileUp, Loader2, Lock, Mail, Plus, RefreshCw, Send, Truck, X } from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { toast } from 'sonner';
import DatePicker from '@/components/customer/date-picker';
import PhotoViewer from '@/components/customer/photo-viewer';
import { addDaysISO, formatDate, fromISO, toISO } from '@/components/customer/project-types';
import { Pill, cx, selectClass, textareaClass } from '@/components/dashboard/ui';
import type { PillTone } from '@/components/dashboard/ui';
import { formatDateTime } from '@/components/project-manager/request-details';
import { PhotoTile } from '@/components/project-manager/site-assessment-form';
import { PROJECTS_URL } from '@/components/project-manager/steps/step-ui';
import type { StepProps } from '@/components/project-manager/steps/step-ui';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { INSTRUCTIONS_MAX_MB, INSTRUCTION_TYPES } from '@/data/project-manager/execution';
import type { HeadCalendar, PhaseKey, SetUpHead, Stage } from '@/data/project-manager/execution';
import { PHOTO_EXTENSIONS, PHOTO_MAX_MB, executionStatus } from '@/data/project-manager/projects';
import type { Project, SiteScope } from '@/data/project-manager/projects';

/*
 * Project Manager > Projects > Fabrication and Installation, laid out like the customer's
 * stage card. The activity is the project's title, so there's no field for it.
 *  - Fabrication: the Head, the instructions file, and a due date. The Head plans the work
 *    with the team; it starts the day the work order is sent.
 *  - Installation: open once fabrication has a due date. The Head, the instructions file,
 *    and one set-up day, from the day after fabrication is due to the event day (a custom
 *    project: the first day of the run).
 *  - Egress (pull-out) is the event's last day (a custom project: the last day of the run).
 *    It is not scheduled: it shows under installation and on the Head's work order.
 *  - The date picker marks the Head's other work, this project's other stage and the
 *    event; an overlap is a warning, not a block.
 *  - Saving a stage emails its Head the work order. Then one card per stage: where it
 *    stands, the Head, the work order and its files (or Resend if the email failed), the
 *    latest move of the dates, and once done the photos and note. Reschedule (with a
 *    reason) and Mark as done (1–10 photos) open as pop-ups.
 */

type Props = StepProps & { setUpHeads: SetUpHead[]; phaseKey: PhaseKey };

const TITLE = { fabrication: 'Fabrication', installation: 'Installation' } as const;
const HEAD = { fabrication: 'Fabrication Head', installation: 'Installation Head' } as const;

/**
 * What the team does at the venue. Custom projects choose it with the installation; standard
 * events always set up and pull out. Delivery only calls the installation stage Delivery.
 */
const SCOPES: { value: SiteScope; label: string; hint: string }[] = [
    { value: 'setup_pullout', label: 'Set up and pull out', hint: "Installation day, and egress on the run's last day" },
    { value: 'setup_only', label: 'Set up only', hint: 'Installation day. The decor stays with the client, so no egress' },
    { value: 'delivery', label: 'Delivery only', hint: 'We drop off the fabricated items. No set-up, no egress' },
];
const scopeOf = (project: Project): SiteScope => (project.requestType === 'custom' ? (project.siteScope ?? 'setup_pullout') : 'setup_pullout');
const titleOf = (phase: PhaseKey, scope: SiteScope) => (phase === 'installation' && scope === 'delivery' ? 'Delivery' : TITLE[phase]);
const headOf = (phase: PhaseKey, scope: SiteScope) => (phase === 'installation' && scope === 'delivery' ? 'Delivery Head' : HEAD[phase]);

const today = () => toISO(new Date());
const days = (a: string, b: string) => Math.round((fromISO(b).getTime() - fromISO(a).getTime()) / 86_400_000);
const plural = (n: number, word: string) => `${n} ${word}${n === 1 ? '' : 's'}`;
const longDay = (iso: string) => fromISO(iso).toLocaleDateString('en-US', { weekday: 'short', month: 'short', day: 'numeric', year: 'numeric' });
const range = (start: string, end: string) => (start === end ? longDay(start) : `${longDay(start)} – ${longDay(end)}`);
const withDownload = (url: string) => `${url}${url.includes('?') ? '&' : '?'}download=1`;
/** "Due by Sat, Mar 20, 2027" for fabrication, the set-up days for installation. */
const stageDates = (phase: PhaseKey, stage: Pick<Stage, 'startDate' | 'targetDate'>) =>
    phase === 'fabrication' ? `Due by ${longDay(stage.targetDate)}` : range(stage.startDate, stage.targetDate);

/** Egress (pull-out): the event's last day, or a custom project's last day of the run. */
const egressDate = (project: Project) => project.endDate || project.eventDate;
const egressNote = (project: Project) =>
    project.requestType === 'custom' ? 'the last day of the run. Set automatically.' : 'after the event ends. Set automatically.';

const isOpen = (project: Project) => executionStatus(project) === null && !['Completed', 'Cancelled'].includes(project.statusName ?? '');

export default function ExecutionStep({ project, usingSample, setUpHeads, phaseKey }: Props) {
    const fabrication = project.execution?.fabrication ?? null;
    const installation = project.execution?.installation ?? null;
    const stage = phaseKey === 'fabrication' ? fabrication : installation;
    const other = phaseKey === 'fabrication' ? installation : fabrication;

    if (stage) return <StageCard project={project} stage={stage} phaseKey={phaseKey} other={other} usingSample={usingSample} heads={setUpHeads} />;

    if (phaseKey === 'installation' && !fabrication) {
        return (
            <p className="flex items-start gap-2 rounded-xl border border-black/10 bg-white p-4 text-sm text-ink-soft">
                <Lock className="mt-0.5 size-4 shrink-0" /> Schedule fabrication first. Installation can be planned as soon as fabrication has a due date.
            </p>
        );
    }

    if (!isOpen(project)) {
        return <p className="rounded-xl border border-black/10 bg-white p-4 text-sm text-ink-soft">{titleOf(phaseKey, scopeOf(project))} was not scheduled.</p>;
    }

    return <ScheduleForm project={project} phaseKey={phaseKey} other={other} usingSample={usingSample} heads={setUpHeads} />;
}

/* ---------------- Stage status ---------------- */

function stageStatus(phase: PhaseKey, stage: Stage): { label: string; tone: PillTone } {
    if (stage.completion) {
        const late = days(stage.targetDate, toISO(new Date(stage.completion.at)));
        if (late > 0) return { label: `Done ${plural(late, 'day')} late`, tone: 'yellow' };
        return { label: late < 0 ? 'Done early' : 'Done on time', tone: 'green' };
    }
    const now = today();
    if (now > stage.targetDate) return { label: `Overdue by ${plural(days(stage.targetDate, now), 'day')}`, tone: 'red' };
    if (now < stage.startDate) return { label: `Starts in ${plural(days(now, stage.startDate), 'day')}`, tone: 'blue' };
    const day = `Day ${days(stage.startDate, now) + 1} of ${days(stage.startDate, stage.targetDate) + 1}`;
    const left = days(now, stage.targetDate);
    return { label: phase === 'fabrication' && left > 0 ? `${day} · due in ${plural(left, 'day')}` : day, tone: 'blue' };
}

/* ---------------- One stage ---------------- */

type StageCardProps = { project: Project; stage: Stage; phaseKey: PhaseKey; other: Stage | null; usingSample: boolean; heads: SetUpHead[] };

function StageCard({ project, stage, phaseKey, other, usingSample, heads }: StageCardProps) {
    const [dialog, setDialog] = useState<'reschedule' | 'done' | null>(null);
    const [showChanges, setShowChanges] = useState(false);
    const [photo, setPhoto] = useState<number | null>(null);
    const [resending, setResending] = useState(false);

    const status = stageStatus(phaseKey, stage);
    const editable = isOpen(project) && !stage.completion;
    // Installation can be marked done once fabrication is.
    const canFinish = editable && (phaseKey === 'fabrication' || Boolean(other?.completion));
    const [latest, ...older] = stage.changes;
    const wo = stage.workOrder;

    const resend = () => {
        if (usingSample) {
            toast.info('Sending works with the real data.');
            return;
        }
        router.post(`${PROJECTS_URL}/${project.id}/work-orders/${phaseKey}`, {}, {
            preserveScroll: true,
            onStart: () => setResending(true),
            onFinish: () => setResending(false),
            onSuccess: () => toast.success(`Work order ${wo.code} was emailed to ${stage.headName}.`),
            onError: (e) => toast.error(e.workOrder ?? 'The work order could not be sent.'),
        });
    };

    return (
        <section className="overflow-clip rounded-xl border border-black/10 bg-white">
            <div className="px-4 py-3 sm:px-5">
                <div className="flex flex-wrap items-center gap-x-2 gap-y-1">
                    <h3 className="text-base font-bold text-ink sm:text-lg">{titleOf(phaseKey, scopeOf(project))}</h3>
                    <Pill tone={status.tone}>{status.label}</Pill>
                    {stage.needsReschedule && !stage.completion && <Pill tone="red">Reschedule needed</Pill>}
                    <span className="text-sm text-ink-soft sm:ml-auto">{stageDates(phaseKey, stage)}</span>
                </div>
                <p className="text-sm text-ink-soft">{stage.headName ?? `No ${headOf(phaseKey, scopeOf(project))}`}</p>
            </div>

            {stage.needsReschedule && !stage.completion && (
                <div role="alert" className="flex items-start gap-2 border-t border-black/10 bg-red-50 px-4 py-2.5 text-sm text-ink sm:px-5">
                    <AlertTriangle className="mt-0.5 size-4 shrink-0 text-red-700" />
                    <span>
                        The event moved to {project.eventMove?.to ?? 'a new date'}. Reschedule the set-up days so the Head gets the updated work order.
                    </span>
                </div>
            )}

            <div className="grid gap-3 border-t border-black/10 px-4 py-3 sm:px-5">
                {wo.sentAt ? (
                    <p className="flex items-start gap-2 text-sm text-ink">
                        <Mail className="mt-0.5 size-4 shrink-0 text-ink-soft" />
                        <span>
                            Work order <b>{wo.code}</b> emailed {formatDateTime(wo.sentAt)}
                            {stage.headEmail ? ` to ${stage.headEmail}` : ''}
                        </span>
                    </p>
                ) : (
                    <div role="alert" className="flex flex-col gap-2 rounded-lg bg-amber-50 px-3 py-2 text-sm sm:flex-row sm:items-center">
                        <span className="flex flex-1 items-start gap-2 text-ink">
                            <AlertTriangle className="mt-0.5 size-4 shrink-0 text-amber-700" />
                            Work order {wo.code} was not sent{stage.headEmail ? '' : `: ${stage.headName ?? 'the Head'} has no email on record`}.
                        </span>
                        {editable && (
                            <button type="button" onClick={resend} disabled={resending} className={linkButton}>
                                {resending ? <Loader2 className="size-4 animate-spin" /> : <RefreshCw className="size-4" />} Resend
                            </button>
                        )}
                    </div>
                )}
                <div className="grid gap-2 sm:grid-cols-2">
                    <FileTile kind="Work order · PDF" name={`${wo.code}.pdf`} url={wo.pdfUrl} />
                    <FileTile kind="Instructions" name={wo.instructions?.name ?? 'Not uploaded'} url={wo.instructions?.url ?? null} />
                </div>
                {phaseKey === 'installation' && <EgressNote project={project} scope={scopeOf(project)} />}
                {phaseKey === 'fabrication' && !stage.completion && (
                    <p className="text-sm text-ink-soft">
                        Installation: {other ? `${range(other.startDate, other.targetDate)}${other.headName ? ` · ${other.headName}` : ''}` : 'not scheduled yet. Schedule it in the Installation step.'}
                    </p>
                )}
            </div>

            {latest && (
                <div className="border-t border-black/10 bg-neutral-50 px-4 py-2 text-sm sm:px-5">
                    <p className="flex items-start gap-2 text-ink">
                        <CalendarClock className="mt-0.5 size-4 shrink-0 text-ink-soft" />
                        <span>
                            Moved from {stageDates(phaseKey, latest).replace(/^Due by /, '')}: {latest.reason}
                            {older.length > 0 && (
                                <button type="button" onClick={() => setShowChanges((v) => !v)} className="ml-1 font-bold text-gold-dark hover:underline">
                                    {showChanges ? 'Hide' : plural(older.length, 'earlier change')}
                                </button>
                            )}
                        </span>
                    </p>
                    {showChanges && (
                        <ul className="mt-1 grid gap-1 pl-6 text-ink-soft">
                            {older.map((c, i) => (
                                <li key={i}>
                                    {stageDates(phaseKey, c).replace(/^Due by /, '')}: {c.reason}
                                </li>
                            ))}
                        </ul>
                    )}
                </div>
            )}

            {stage.completion && (
                <div className="grid gap-2 border-t border-black/10 px-4 py-3 sm:px-5">
                    <p className="text-sm text-ink-soft">
                        Marked done by {stage.completion.by} · {formatDateTime(stage.completion.at)}
                    </p>
                    {stage.completion.photos.length > 0 && (
                        <div className="flex flex-wrap gap-2">
                            {stage.completion.photos.map((p, i) => (
                                <button key={p.id} type="button" onClick={() => setPhoto(i)} className="size-16 overflow-hidden rounded-lg border border-black/10 sm:size-20">
                                    <img src={p.url} alt={p.name} className="size-full object-cover" loading="lazy" />
                                </button>
                            ))}
                        </div>
                    )}
                    {stage.completion.note && <p className="text-sm whitespace-pre-line text-ink">“{stage.completion.note}”</p>}
                    <PhotoViewer photos={stage.completion.photos} index={photo} onIndex={setPhoto} caption={`${titleOf(phaseKey, scopeOf(project))} · finished work`} />
                </div>
            )}

            {editable && (
                <div className="grid grid-cols-2 gap-2 border-t border-black/10 px-4 py-3 sm:flex sm:justify-end sm:px-5">
                    <button type="button" onClick={() => setDialog('reschedule')} className={linkButton}>
                        <CalendarClock className="size-4" /> Reschedule
                    </button>
                    {canFinish && (
                        <button type="button" onClick={() => setDialog('done')} className={goldButton}>
                            <Check className="size-4" /> Mark as done
                        </button>
                    )}
                </div>
            )}

            {editable && (
                <RescheduleDialog
                    open={dialog === 'reschedule'}
                    onClose={() => setDialog(null)}
                    project={project}
                    stage={stage}
                    phaseKey={phaseKey}
                    other={other}
                    heads={heads}
                    usingSample={usingSample}
                />
            )}
            {canFinish && <DoneDialog open={dialog === 'done'} onClose={() => setDialog(null)} project={project} phaseKey={phaseKey} usingSample={usingSample} />}
        </section>
    );
}

/* ---------------- Date limits ---------------- */

/**
 * The days a stage can be picked on.
 *  - Fabrication: from today (or its start when rescheduled) to the day before installation
 *    starts (when scheduled), at the latest the event's last day.
 *  - Installation: one day, from the day after fabrication is due to the event day (a
 *    custom project: the first day of the run, so the display is up when it opens).
 */
function limits(project: Project, phase: PhaseKey, other: Stage | null, current?: Stage) {
    const eventEnd = project.endDate || project.eventDate;
    if (phase === 'fabrication') {
        // A custom project is set up by the first day of its run, so fabrication is due before it.
        const runStart = project.requestType === 'custom' ? addDaysISO(project.eventDate, -1) : eventEnd;
        const installStart = other && !other.completion ? addDaysISO(other.startDate, -1) : null;
        const max = installStart && installStart < runStart ? installStart : runStart;
        const min = current && current.startDate > today() ? current.startDate : today();
        return { min, max, workFrom: current?.startDate ?? today() };
    }
    const latestSetUp = project.requestType === 'custom' ? project.eventDate : eventEnd;
    return { min: other ? addDaysISO(other.targetDate, 1) : today(), max: latestSetUp, workFrom: '' };
}

/* ---------------- Schedule one stage ---------------- */

type Draft = { headId: number | null; startDate: string; targetDate: string; file: File | null; scope: SiteScope };
type Errors = Record<string, string>;

function checkDraft(phase: PhaseKey, d: Draft, fileRequired: boolean): Errors {
    const e: Errors = {};
    if (!d.headId) e.headId = `Assign the ${headOf(phase, d.scope)}.`;
    if (phase === 'fabrication') {
        if (!d.targetDate) e.targetDate = 'Choose the due date.';
    } else if (!d.startDate) e.startDate = d.scope === 'delivery' ? 'Choose the delivery day.' : 'Choose the set-up day.';
    if (fileRequired && !d.file) e.instructions = `Upload the instructions for the ${headOf(phase, d.scope)} (PDF or DOCX).`;
    return e;
}

const payload = (phase: PhaseKey, d: Draft, project: Project) => ({
    // A custom project's site scope goes with its installation.
    ...(phase === 'installation' && project.requestType === 'custom' ? { scope: d.scope } : {}),
    headId: d.headId,
    // Installation is one set-up day.
    ...(phase === 'installation' ? { startDate: d.startDate, targetDate: d.startDate } : { targetDate: d.targetDate }),
    ...(d.file ? { instructions: d.file } : {}),
});

type FormProps = { project: Project; phaseKey: PhaseKey; other: Stage | null; usingSample: boolean; heads: SetUpHead[] };

function ScheduleForm({ project, phaseKey, other, usingSample, heads }: FormProps) {
    const [draft, setDraft] = useState<Draft>({ headId: null, startDate: '', targetDate: '', file: null, scope: scopeOf(project) });
    const [errors, setErrors] = useState<Errors>({});
    const [saving, setSaving] = useState(false);
    const calendars = useHeadCalendars([draft.headId]);
    const lim = limits(project, phaseKey, other);

    const change = (c: Partial<Draft>) => {
        setDraft((d) => ({ ...d, ...c }));
        setErrors({});
    };

    const submit = () => {
        const e = checkDraft(phaseKey, draft, true);
        setErrors(e);
        if (Object.keys(e).length) return;
        if (usingSample) {
            toast.info('Saving works with the real data.');
            return;
        }
        router.post(
            `${PROJECTS_URL}/${project.id}/execution-schedule/${phaseKey}`,
            { _method: 'put', ...payload(phaseKey, draft, project) },
            {
                forceFormData: true,
                preserveScroll: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
                onSuccess: () => toast.success(`${titleOf(phaseKey, draft.scope)} scheduled. The work order was emailed to the ${headOf(phaseKey, draft.scope)}.`),
                onError: (err) => {
                    setErrors(err as Errors);
                    if (err.schedule) toast.error(err.schedule);
                },
            },
        );
    };

    return (
        <section className="overflow-clip rounded-xl border border-black/10 bg-white">
            <div className="flex flex-wrap items-center justify-between gap-2 px-4 py-3 sm:px-5">
                <h3 className="text-base font-bold text-ink sm:text-lg">Schedule {titleOf(phaseKey, draft.scope).toLowerCase()}</h3>
                <span className="text-sm text-ink-soft">
                    {phaseKey === 'installation' && other ? `Fabrication due ${formatDate(other.targetDate)} · ` : ''}
                    {project.requestType === 'custom' && project.endDate && project.endDate !== project.eventDate
                        ? `Runs ${formatDate(project.eventDate)} – ${formatDate(project.endDate)}`
                        : `Event ${formatDate(project.eventDate)}`}
                </span>
            </div>
            <div className="border-t border-black/10 px-4 py-4 sm:px-5">
                <StageFields
                    idPrefix={`plan-${phaseKey}`}
                    phaseKey={phaseKey}
                    draft={draft}
                    onChange={change}
                    errors={errors}
                    heads={heads.filter((h) => h.phase === phaseKey)}
                    calendar={draft.headId ? calendars.get(draft.headId) : undefined}
                    calendarLoading={calendars.loading}
                    project={project}
                    limits={lim}
                    other={other}
                    fileRequired
                />
            </div>
            {Object.values(errors).some(Boolean) && (
                <p role="alert" className="border-t border-red-200 bg-red-50 px-4 py-2 text-sm font-semibold text-red-700 sm:px-5">
                    Nothing was saved. Fill in the Head, the {phaseKey === 'fabrication' ? 'due date' : 'set-up days'} and the instructions file.
                </p>
            )}
            <div className="flex justify-end border-t border-black/10 px-4 py-3 sm:px-5">
                <button type="button" onClick={submit} disabled={saving} className={cx(goldButton, 'w-full sm:w-auto')}>
                    {saving ? <Loader2 className="size-4 animate-spin" /> : <Send className="size-4" />} {saving ? 'Saving…' : 'Save and send work order'}
                </button>
            </div>
        </section>
    );
}

/* ---------------- One stage's fields ---------------- */

type FieldsProps = {
    idPrefix: string;
    phaseKey: PhaseKey;
    draft: Draft;
    onChange: (changes: Partial<Draft>) => void;
    errors: Errors;
    heads: SetUpHead[];
    calendar: HeadCalendar | undefined;
    calendarLoading: boolean;
    project: Project;
    limits: { min: string; max: string; workFrom: string };
    other: Stage | null;
    fileRequired: boolean;
    keptFile?: string | null;
};

function StageFields({ idPrefix, phaseKey, draft, onChange, errors, heads, calendar, calendarLoading, project, limits: lim, other, fileRequired, keptFile }: FieldsProps) {
    const head = heads.find((h) => h.id === draft.headId);
    const first = head?.name.split(' ')[0];
    const fabrication = phaseKey === 'fabrication';

    // The Head's other work as dots, and this project's other stage as a note on its days.
    const markers = useMemo(() => {
        const out: Record<string, string> = {};
        Object.entries(calendar?.busy ?? {}).forEach(([d, list]) => (out[d] = `${first ?? 'The Head'}: ${list.join(', ')}`));
        const note = (d: string, text: string) => (out[d] = [out[d], text].filter(Boolean).join(' · '));
        if (other && fabrication) for (let d = other.startDate; d <= other.targetDate; d = addDaysISO(d, 1)) note(d, 'Installation (this project)');
        if (other && !fabrication) note(other.targetDate, 'Fabrication due (this project)');
        return out;
    }, [calendar, first, other, fabrication]);

    // A warning, not a block: the Head has other work in the days this stage covers.
    const span = fabrication ? { from: lim.workFrom, to: draft.targetDate } : { from: draft.startDate, to: draft.targetDate };
    const overlap = useMemo(() => {
        if (!calendar || !span.from || !span.to) return [];
        return calendar.work.filter((w) => (w.stage === 'fabrication' ? w.end >= span.from && w.end <= span.to : w.start <= span.to && w.end >= span.from));
    }, [calendar, span.from, span.to]);

    const err = (f: string) => errors[f];

    return (
        <div className="grid gap-4 lg:grid-cols-2">
            <div className="grid content-start gap-4">
                {phaseKey === 'installation' && project.requestType === 'custom' && (
                    <fieldset className="grid gap-1.5">
                        <legend className="mb-1.5 text-sm font-semibold text-ink">
                            What our team does at the venue <span className="text-red-600">*</span>
                        </legend>
                        {SCOPES.map((o) => (
                            <label
                                key={o.value}
                                className={cx(
                                    'flex cursor-pointer items-start gap-2.5 rounded-lg border px-3 py-2 text-sm',
                                    draft.scope === o.value ? 'border-gold bg-gold/5' : 'border-black/15 hover:bg-black/[0.02]',
                                )}
                            >
                                <input
                                    type="radio"
                                    name={`${idPrefix}-scope`}
                                    value={o.value}
                                    checked={draft.scope === o.value}
                                    onChange={() => onChange({ scope: o.value })}
                                    className="mt-1 accent-[#C9A013]"
                                />
                                <span>
                                    <span className="block font-semibold text-ink">{o.label}</span>
                                    <span className="block text-xs text-ink-soft">{o.hint}</span>
                                </span>
                            </label>
                        ))}
                        {err('scope') && <p className="text-xs text-red-600">{err('scope')}</p>}
                    </fieldset>
                )}
                <Labeled id={`${idPrefix}-head`} label={headOf(phaseKey, draft.scope)} error={err('headId')}>
                    <select
                        id={`${idPrefix}-head`}
                        value={draft.headId ?? ''}
                        onChange={(e) => onChange({ headId: e.target.value ? Number(e.target.value) : null })}
                        className={cx(selectClass, err('headId') && 'border-red-500')}
                    >
                        <option value="">Choose the {headOf(phaseKey, draft.scope).toLowerCase()}…</option>
                        {heads.map((h) => (
                            <option key={h.id} value={h.id}>
                                {h.name}
                                {h.email ? '' : ' (no email on record)'}
                            </option>
                        ))}
                    </select>
                    {heads.length === 0 && <p className="mt-1 text-xs text-ink-soft">No active {HEAD[phaseKey]} in the employee records.</p>}
                </Labeled>

                <Labeled id={`${idPrefix}-file`} label={fileRequired ? 'Instructions for the Head' : 'New instructions (optional)'} error={err('instructions')}>
                    <FilePick id={`${idPrefix}-file`} file={draft.file} onChange={(file) => onChange({ file })} hasError={Boolean(err('instructions'))} />
                    {!draft.file && keptFile && <p className="mt-1 text-xs text-ink-soft">Keeping {keptFile}.</p>}
                    <p className="mt-1 text-xs text-ink-soft">The Head also gets the work order PDF and a link to the approved design.</p>
                </Labeled>
            </div>

            <div className="grid content-start gap-1.5">
                <span className="text-sm font-semibold text-ink">
                    {fabrication ? 'Due by' : draft.scope === 'delivery' ? 'Delivery day' : 'Set-up day'} <span className="text-red-600">*</span>
                </span>
                {draft.headId && calendarLoading && !calendar ? (
                    <div className="flex min-h-64 items-center justify-center gap-2 rounded-xl border border-black/15 text-sm text-ink-soft">
                        <Loader2 className="size-4 animate-spin" /> Loading {first ?? 'the Head'}&apos;s schedule…
                    </div>
                ) : fabrication ? (
                    <DatePicker
                        id={`${idPrefix}-dates`}
                        value={draft.targetDate}
                        onChange={(d) => onChange({ targetDate: d })}
                        minDate={lim.min}
                        maxDate={lim.max}
                        afterMaxText={
                            other && !other.completion
                                ? 'Fabrication must be due before installation starts.'
                                : project.requestType === 'custom'
                                  ? 'Fabrication must be due before the run starts.'
                                  : `Fabrication must be done by the event (${formatDate(lim.max)}).`
                        }
                        tooSoonText="The due date cannot be in the past."
                        disabledDates={[]}
                        markers={markers}
                        markerLabel={first ? `${first}'s other work` : 'Other work'}
                        eventDate={project.eventDate}
                        hint="Pick the day fabrication must be done. The Head plans the work with the team."
                        hasError={Boolean(err('targetDate'))}
                    />
                ) : (
                    <DatePicker
                        id={`${idPrefix}-dates`}
                        value={draft.startDate}
                        onChange={(d) => onChange({ startDate: d, targetDate: d })}
                        minDate={lim.min}
                        maxDate={lim.max}
                        afterMaxText={
                            project.requestType === 'custom'
                                ? `${draft.scope === 'delivery' ? 'Deliver' : 'Set up'} by the first day of the run (${formatDate(lim.max)}).`
                                : `Installation must be done by the event (${formatDate(lim.max)}).`
                        }
                        tooSoonText="Installation starts after fabrication is due."
                        disabledDates={[]}
                        markers={markers}
                        markerLabel={first ? `${first}'s other work` : 'Other work'}
                        eventDate={project.eventDate}
                        hint={draft.scope === 'delivery' ? 'Pick the delivery day.' : 'Pick the set-up day.'}
                        hasError={Boolean(err('startDate'))}
                    />
                )}
                {(err('startDate') || err('targetDate')) && <p className="text-xs text-red-600">{err('startDate') ?? err('targetDate')}</p>}
                {!fabrication && <EgressNote project={project} scope={draft.scope} />}
                {fabrication && draft.targetDate && (
                    <p className="text-xs text-ink-soft">
                        Starts when the work order is sent · {plural(days(lim.workFrom, draft.targetDate) + 1, 'day')} to work
                    </p>
                )}
                {!fabrication && draft.startDate && (
                    <p className="text-xs text-ink-soft">
                        {draft.scope === 'delivery' ? 'Delivery' : 'Set-up'} on {longDay(draft.startDate)}
                    </p>
                )}
                {overlap.length > 0 && (
                    <p className="flex items-start gap-2 rounded-lg bg-amber-50 px-2.5 py-1.5 text-xs text-amber-900">
                        <AlertTriangle className="mt-0.5 size-3.5 shrink-0" />
                        <span>
                            {first} also has{' '}
                            {overlap
                                .map((w) => (w.stage === 'fabrication' ? `fabrication for ${w.code} due ${formatDate(w.end)}` : `installation for ${w.code} on ${range(w.start, w.end)}`))
                                .join('; ')}
                            . You can still save.
                        </span>
                    </p>
                )}
                <a href="/project-manager/calendar" target="_blank" rel="noreferrer" className="inline-flex items-center gap-1 text-xs font-bold text-gold-dark hover:underline">
                    Open the full calendar <ExternalLink className="size-3.5" />
                </a>
            </div>
        </div>
    );
}

/* ---------------- Reschedule ---------------- */

type RescheduleProps = { open: boolean; onClose: () => void; project: Project; stage: Stage; phaseKey: PhaseKey; other: Stage | null; heads: SetUpHead[]; usingSample: boolean };

function RescheduleDialog({ open, onClose, project, stage, phaseKey, other, heads, usingSample }: RescheduleProps) {
    const initial = (): Draft => ({ headId: stage.headId, startDate: stage.startDate, targetDate: stage.targetDate, file: null, scope: scopeOf(project) });
    const [draft, setDraft] = useState<Draft>(initial);
    const [reason, setReason] = useState('');
    const [errors, setErrors] = useState<Errors>({});
    const [saving, setSaving] = useState(false);
    const calendars = useHeadCalendars(open ? [draft.headId] : []);

    useEffect(() => {
        if (open) {
            setDraft(initial());
            setReason('');
            setErrors({});
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open]);

    const change = (c: Partial<Draft>) => {
        setDraft((d) => ({ ...d, ...c }));
        setErrors({});
    };

    const submit = () => {
        const e = checkDraft(phaseKey, draft, false);
        if (!reason.trim()) e.reason = 'Give the reason for rescheduling.';
        setErrors(e);
        if (Object.keys(e).length) return;
        if (usingSample) {
            toast.info('Rescheduling works with the real data.');
            return;
        }
        router.post(
            `${PROJECTS_URL}/${project.id}/execution-schedule/${phaseKey}/reschedule`,
            { _method: 'put', ...payload(phaseKey, draft, project), reason: reason.trim() },
            {
                forceFormData: true,
                preserveScroll: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
                onSuccess: () => {
                    onClose();
                    toast.success(`${titleOf(phaseKey, draft.scope)} rescheduled. The customer was emailed the new dates and the Head the updated work order.`);
                },
                onError: (err) => {
                    setErrors(err as Errors);
                    if (err.schedule) toast.error(err.schedule);
                },
            },
        );
    };

    return (
        <Dialog open={open} onOpenChange={(o) => !saving && !o && onClose()}>
            <DialogContent className="max-h-[94vh] gap-0 overflow-y-auto p-0 sm:max-w-3xl">
                <DialogHeader className="border-b border-black/10 px-5 py-4 pr-12 text-left">
                    <DialogTitle>Reschedule {titleOf(phaseKey, draft.scope).toLowerCase()}</DialogTitle>
                    <DialogDescription>Now {stageDates(phaseKey, stage)}. The Head gets the updated work order and the customer the new dates.</DialogDescription>
                </DialogHeader>
                <div className="grid gap-4 px-5 py-4">
                    <StageFields
                        idPrefix={`move-${phaseKey}`}
                        phaseKey={phaseKey}
                        draft={draft}
                        onChange={change}
                        errors={errors}
                        heads={heads.filter((h) => h.phase === phaseKey)}
                        calendar={draft.headId ? calendars.get(draft.headId) : undefined}
                        calendarLoading={calendars.loading}
                        project={project}
                        limits={limits(project, phaseKey, other, stage)}
                        other={other}
                        fileRequired={false}
                        keptFile={stage.workOrder.instructions?.name}
                    />
                    <Labeled id={`move-${phaseKey}-reason`} label="Reason for rescheduling" error={errors.reason}>
                        <textarea
                            id={`move-${phaseKey}-reason`}
                            maxLength={255}
                            value={reason}
                            onChange={(e) => {
                                setReason(e.target.value);
                                if (errors.reason) setErrors((x) => ({ ...x, reason: '' }));
                            }}
                            placeholder={phaseKey === 'fabrication' ? 'The supplier delivered the fabric late.' : 'The venue moved the ingress to Mar 26.'}
                            className={cx(textareaClass, 'min-h-20', errors.reason && 'border-red-500')}
                        />
                    </Labeled>
                </div>
                <DialogFooter className="gap-2 border-t border-black/10 px-5 py-3 sm:gap-2">
                    <button type="button" onClick={onClose} disabled={saving} className={linkButton}>
                        Cancel
                    </button>
                    <button type="button" onClick={submit} disabled={saving} className={goldButton}>
                        {saving ? <Loader2 className="size-4 animate-spin" /> : <Send className="size-4" />} {saving ? 'Saving…' : 'Save and send work order'}
                    </button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

/* ---------------- Mark as done ---------------- */

const MAX_DONE_PHOTOS = 10;
type NewPhoto = { key: string; file: File; preview: string };

function DoneDialog({ open, onClose, project, phaseKey, usingSample }: { open: boolean; onClose: () => void; project: Project; phaseKey: PhaseKey; usingSample: boolean }) {
    const [photos, setPhotos] = useState<NewPhoto[]>([]);
    const [note, setNote] = useState('');
    const [error, setError] = useState('');
    const [saving, setSaving] = useState(false);
    const [dragging, setDragging] = useState(false);
    const input = useRef<HTMLInputElement>(null);
    const photosRef = useRef<NewPhoto[]>([]);
    photosRef.current = photos;

    // Free the previews when the pop-up closes or the page leaves.
    const clear = () => {
        photosRef.current.forEach((p) => URL.revokeObjectURL(p.preview));
        setPhotos([]);
        setNote('');
        setError('');
    };
    useEffect(() => () => photosRef.current.forEach((p) => URL.revokeObjectURL(p.preview)), []);

    const close = () => {
        if (saving) return;
        clear();
        onClose();
    };

    const pick = (files: FileList | null) => {
        if (!files) return;
        const accepted: NewPhoto[] = [];
        const skipped: string[] = [];
        let room = MAX_DONE_PHOTOS - photos.length;

        Array.from(files).forEach((file) => {
            const ext = file.name.split('.').pop()?.toLowerCase() ?? '';
            const ok = (PHOTO_EXTENSIONS as readonly string[]).includes(ext) && file.size <= PHOTO_MAX_MB * 1024 * 1024;
            if (!ok || room <= 0) {
                skipped.push(file.name);
                return;
            }
            room -= 1;
            accepted.push({ key: `${file.name}-${file.lastModified}-${Math.random()}`, file, preview: URL.createObjectURL(file) });
        });

        setPhotos((list) => [...list, ...accepted]);
        setError(skipped.length ? `Skipped ${skipped.join(', ')}. Up to ${MAX_DONE_PHOTOS} photos, JPG, PNG or WEBP, ${PHOTO_MAX_MB} MB or smaller each.` : '');
        if (input.current) input.current.value = '';
    };

    const remove = (key: string) =>
        setPhotos((list) => {
            const photo = list.find((p) => p.key === key);
            if (photo) URL.revokeObjectURL(photo.preview);
            return list.filter((p) => p.key !== key);
        });

    const submit = () => {
        if (photos.length < 1) {
            setError('Add at least one photo of the finished work.');
            return;
        }
        if (usingSample) {
            toast.info('Marking done works with the real data.');
            return;
        }
        router.post(
            `${PROJECTS_URL}/${project.id}/assignments/${phaseKey}/complete`,
            { photos: photos.map((p) => p.file), note: note.trim() || null },
            {
                forceFormData: true,
                preserveScroll: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
                onSuccess: () => {
                    clear();
                    onClose();
                    toast.success(
                        phaseKey === 'fabrication'
                            ? 'Fabrication marked as done. Installation is next, and the customer was notified.'
                            : 'Installation marked as done. The project is completed, and the customer was notified.',
                    );
                },
                onError: (err) => setError(String(Object.values(err)[0] ?? 'It was not marked as done.')),
            },
        );
    };

    return (
        <Dialog open={open} onOpenChange={(o) => !o && close()}>
            <DialogContent className="max-h-[92vh] gap-0 overflow-y-auto p-0 sm:max-w-md">
                <DialogHeader className="border-b border-black/10 px-5 py-4 pr-12 text-left">
                    <DialogTitle>Mark {titleOf(phaseKey, scopeOf(project)).toLowerCase()} as done</DialogTitle>
                    <DialogDescription>
                        {phaseKey === 'installation'
                            ? 'This completes the project. The customer sees these photos; an unpaid final bill stays flagged on the Projects table.'
                            : 'Installation is next. The customer sees these photos.'}
                    </DialogDescription>
                </DialogHeader>
                <div className="grid gap-4 px-5 py-4">
                    <div
                        onDragOver={(e) => {
                            e.preventDefault();
                            setDragging(true);
                        }}
                        onDragLeave={() => setDragging(false)}
                        onDrop={(e) => {
                            e.preventDefault();
                            setDragging(false);
                            pick(e.dataTransfer.files);
                        }}
                        className={cx('rounded-lg', dragging && 'ring-2 ring-gold ring-offset-2')}
                    >
                        <div className="mb-1.5 flex items-baseline justify-between gap-2">
                            <span className="text-sm font-semibold text-ink">
                                Photos of the finished work <span className="text-red-600">*</span>
                            </span>
                            <span className="text-xs text-ink-soft">
                                {photos.length} of {MAX_DONE_PHOTOS}
                            </span>
                        </div>
                        <div className="grid grid-cols-3 gap-2 sm:grid-cols-4">
                            {photos.map((p) => (
                                <PhotoTile key={p.key} name={p.file.name} src={p.preview} onRemove={() => remove(p.key)} />
                            ))}
                            {photos.length < MAX_DONE_PHOTOS && (
                                <button
                                    type="button"
                                    onClick={() => input.current?.click()}
                                    aria-label="Add photos"
                                    className={cx(
                                        'flex aspect-square flex-col items-center justify-center gap-1 rounded-lg border border-dashed text-xs font-semibold text-gold-dark hover:border-gold hover:bg-gold/5',
                                        error && !photos.length ? 'border-red-500' : 'border-black/20',
                                    )}
                                >
                                    <Plus className="size-5" /> Add
                                </button>
                            )}
                        </div>
                        <input
                            ref={input}
                            type="file"
                            multiple
                            accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                            className="sr-only"
                            onChange={(e) => pick(e.target.files)}
                        />
                        <p className={cx('mt-1.5 text-xs', error ? 'text-red-600' : 'text-ink-soft')}>
                            {error || `JPG, PNG or WEBP, up to ${PHOTO_MAX_MB} MB each. Drop photos here or tap Add.`}
                        </p>
                    </div>
                    <div>
                        <label htmlFor={`${phaseKey}-note`} className="mb-1 block text-sm font-semibold text-ink">
                            Note (optional)
                        </label>
                        <textarea
                            id={`${phaseKey}-note`}
                            maxLength={1000}
                            value={note}
                            onChange={(e) => setNote(e.target.value)}
                            placeholder={phaseKey === 'fabrication' ? 'All pieces built and checked.' : 'Set-up finished and checked with the venue coordinator.'}
                            className={cx(textareaClass, 'min-h-20')}
                        />
                    </div>
                </div>
                <DialogFooter className="gap-2 border-t border-black/10 px-5 py-3 sm:gap-2">
                    <button type="button" onClick={close} disabled={saving} className={linkButton}>
                        Cancel
                    </button>
                    <button type="button" onClick={submit} disabled={saving} className={goldButton}>
                        {saving ? <Loader2 className="size-4 animate-spin" /> : <Check className="size-4" />} {saving ? 'Uploading…' : 'Mark as done'}
                    </button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

/* ---------------- Head calendars ---------------- */

/**
 * Loads each chosen Head's other work (the optional prop headCalendar), one Head at a time,
 * and keeps what was loaded so switching back doesn't load it again.
 */
function useHeadCalendars(ids: (number | null)[]) {
    const [loaded, setLoaded] = useState<Record<number, HeadCalendar>>({});
    const [loading, setLoading] = useState(false);
    const busy = useRef(false);
    const missing = ids.find((id): id is number => id !== null && !loaded[id]);

    useEffect(() => {
        if (missing === undefined || busy.current) return;
        busy.current = true;
        router.reload({
            only: ['headCalendar'],
            data: { head: missing },
            onStart: () => setLoading(true),
            onSuccess: (page) => {
                const calendar = (page.props as { headCalendar?: HeadCalendar }).headCalendar;
                if (calendar) setLoaded((l) => ({ ...l, [calendar.headId]: calendar }));
            },
            onFinish: () => {
                busy.current = false;
                setLoading(false);
            },
        });
    }, [missing]);

    return { get: (id: number) => loaded[id], loading };
}

/* ---------------- Pieces ---------------- */

const linkButton =
    'inline-flex items-center justify-center gap-1.5 rounded-lg border border-black/15 bg-white px-3 py-2 text-sm font-bold text-ink hover:border-gold disabled:opacity-60';
const goldButton = 'inline-flex items-center justify-center gap-1.5 rounded-lg bg-gold px-4 py-2 text-sm font-bold text-white hover:bg-gold-dark disabled:opacity-70';

function Labeled({ id, label, error, children }: { id: string; label: string; error?: string; children: ReactNode }) {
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

/** Pick the instructions file: PDF or DOCX, up to 10 MB. */
function FilePick({ id, file, onChange, hasError }: { id: string; file: File | null; onChange: (file: File | null) => void; hasError: boolean }) {
    const input = useRef<HTMLInputElement>(null);
    const [problem, setProblem] = useState('');

    const pick = (f: File | undefined) => {
        if (!f) return;
        const ext = f.name.split('.').pop()?.toLowerCase() ?? '';
        if (!INSTRUCTION_TYPES.includes(ext)) return setProblem('The instructions must be a PDF or DOCX file.');
        if (f.size > INSTRUCTIONS_MAX_MB * 1024 * 1024) return setProblem(`The file can be up to ${INSTRUCTIONS_MAX_MB} MB.`);
        setProblem('');
        onChange(f);
    };

    return (
        <>
            <input
                ref={input}
                id={id}
                type="file"
                accept=".pdf,.docx,application/pdf,application/vnd.openxmlformats-officedocument.wordprocessingml.document"
                className="sr-only"
                onChange={(e) => {
                    pick(e.target.files?.[0]);
                    e.target.value = '';
                }}
            />
            {file ? (
                <div className="flex items-center gap-3 rounded-lg border border-black/10 p-2.5">
                    <span className="flex size-9 shrink-0 items-center justify-center rounded-lg bg-gold/10 text-gold-dark">
                        <FileText className="size-4" />
                    </span>
                    <div className="min-w-0 flex-1">
                        <p className="truncate text-sm font-semibold text-ink" title={file.name}>
                            {file.name}
                        </p>
                        <p className="text-xs text-ink-soft">{(file.size / 1024 / 1024).toFixed(1)} MB</p>
                    </div>
                    <button type="button" onClick={() => onChange(null)} aria-label="Remove the file" className="rounded p-1 text-ink-soft hover:text-ink">
                        <X className="size-4" />
                    </button>
                </div>
            ) : (
                <button
                    type="button"
                    onClick={() => input.current?.click()}
                    onDragOver={(e) => e.preventDefault()}
                    onDrop={(e) => {
                        e.preventDefault();
                        pick(e.dataTransfer.files?.[0]);
                    }}
                    className={cx(
                        'flex w-full flex-col items-center gap-1 rounded-lg border border-dashed px-3 py-4 text-sm text-ink-soft hover:border-gold',
                        hasError || problem ? 'border-red-500' : 'border-black/20',
                    )}
                >
                    <FileUp className="size-5" />
                    <span>
                        <b className="text-gold-dark">Choose a file</b> or drop it here
                    </span>
                    <span className="text-xs">PDF or DOCX, up to {INSTRUCTIONS_MAX_MB} MB</span>
                </button>
            )}
            {problem && <p className="mt-1 text-xs text-red-600">{problem}</p>}
        </>
    );
}

/** A file with View (new tab) and Download. */
function FileTile({ kind, name, url }: { kind: string; name: string; url: string | null }) {
    return (
        <div className="flex min-w-0 items-center gap-3 rounded-lg border border-black/10 p-2.5">
            <span className="flex size-9 shrink-0 items-center justify-center rounded-lg bg-gold/10 text-gold-dark">
                <FileText className="size-4" />
            </span>
            <div className="min-w-0 flex-1">
                <p className="text-[11px] text-ink-soft">{kind}</p>
                <p className="truncate text-sm font-semibold text-ink" title={name}>
                    {name}
                </p>
                {url ? (
                    <div className="flex flex-wrap gap-x-3 text-xs font-bold text-gold-dark">
                        <a href={url} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1 hover:underline">
                            <ExternalLink className="size-3.5" /> View
                        </a>
                        <a href={withDownload(url)} className="inline-flex items-center gap-1 hover:underline">
                            <Download className="size-3.5" /> Download
                        </a>
                    </div>
                ) : (
                    <p className="text-xs text-ink-soft">Not available</p>
                )}
            </div>
        </div>
    );
}

/** Egress (pull-out): the event's last day, set automatically (not scheduled); none when the client keeps the items. */
function EgressNote({ project, scope }: { project: Project; scope: SiteScope }) {
    if (scope !== 'setup_pullout') {
        return (
            <p className="flex items-start gap-2 text-xs text-ink-soft">
                <CircleOff className="mt-0.5 size-3.5 shrink-0" />
                No egress: {scope === 'delivery' ? 'the items stay with the client.' : 'the decor stays with the client.'}
            </p>
        );
    }

    return (
        <p className="flex items-start gap-2 rounded-lg bg-blue-50 px-3 py-2 text-xs text-blue-900">
            <Truck className="mt-0.5 size-3.5 shrink-0" />
            <span>
                <b>Egress (pull-out): {longDay(egressDate(project))}</b>, {egressNote(project)}
            </span>
        </p>
    );
}
