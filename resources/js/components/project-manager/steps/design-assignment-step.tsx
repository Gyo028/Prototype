import { router } from '@inertiajs/react';
import { CalendarClock, CheckCircle2, Loader2, UserCheck } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { formatDate } from '@/components/customer/project-types';
import { Pill, cx } from '@/components/dashboard/ui';
import DeadlineCalendar, { useDeadlineCalendar } from '@/components/project-manager/deadline-calendar';
import { formatDateTime } from '@/components/project-manager/request-details';
import { PROJECTS_URL } from '@/components/project-manager/steps/step-ui';
import type { StepProps } from '@/components/project-manager/steps/step-ui';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import type { DeadlineState, DesignSpecialist, Project } from '@/data/project-manager/projects';

/*
 * Project Manager > Projects > Proposal > Design Specialist.
 *  - Not assigned: the specialists as cards (fewest active projects first, with their next
 *    deadline), then the proposal deadline on a calendar that marks the chosen designer's
 *    other deadlines. Both are required. The step opens only once the consultation, the
 *    reservation fee and the site assessment are done, so they aren't listed here.
 *  - Assigned: one line with the designer, when they were assigned and the deadline of the
 *    version they owe (red once overdue), with Change deadline. The designer stays on the
 *    project; there is no reassigning.
 */

const todayISO = () => new Date().toLocaleDateString('en-CA', { timeZone: 'Asia/Manila' });

/** Whole days from today to the date (negative once past). */
export const daysFromToday = (date: string) => Math.round((Date.parse(`${date}T00:00:00Z`) - Date.parse(`${todayISO()}T00:00:00Z`)) / 86_400_000);

const initials = (name: string) =>
    name
        .split(' ')
        .filter(Boolean)
        .slice(0, 2)
        .map((w) => w[0])
        .join('')
        .toUpperCase();

function Avatar({ name, small }: { name: string; small?: boolean }) {
    return (
        <span className={cx('flex shrink-0 items-center justify-center rounded-full bg-sky-100 font-bold text-sky-900', small ? 'size-8 text-xs' : 'size-9 text-sm')}>
            {initials(name)}
        </span>
    );
}

/** "Due Dec 19 · in 14 days", "Due today", or red "Overdue by 2 days". */
export function DeadlinePill({ state }: { state: DeadlineState }) {
    if (state.missing || !state.date) return <Pill tone="red">No deadline set</Pill>;
    const left = state.daysLeft ?? 0;
    if (state.overdue) return <Pill tone="red">Overdue by {-left} {-left === 1 ? 'day' : 'days'}</Pill>;
    return (
        <Pill tone="cream">
            Due {formatDate(state.date)} · {left === 0 ? 'today' : `in ${left} ${left === 1 ? 'day' : 'days'}`}
        </Pill>
    );
}

export default function DesignAssignmentStep({ project, usingSample, specialists }: StepProps & { specialists: DesignSpecialist[] }) {
    const a = project.assignment;

    if (!a) return <AssignForm project={project} usingSample={usingSample} specialists={specialists} />;

    const deadline = a.deadline ?? null;

    return (
        <section className="rounded-xl border border-black/10 bg-white px-4 py-3 sm:px-5">
            <div className="flex flex-wrap items-center gap-3">
                <Avatar name={a.specialistName} />
                <div className="min-w-0 flex-1">
                    <p className="text-sm font-bold text-ink sm:text-base">{a.specialistName}</p>
                    <p className="text-xs text-ink-soft sm:text-sm">
                        Assigned {formatDateTime(a.assignedAt)} by {a.assignedBy}
                    </p>
                </div>
                {deadline && <DeadlinePill state={deadline} />}
            </div>
            {deadline && (
                <ChangeDeadline project={project} state={deadline} usingSample={usingSample} designerName={a.specialistName} designerId={a.specialistId} />
            )}
        </section>
    );
}

/* ---------------- Assigning ---------------- */

function AssignForm({ project, usingSample, specialists }: { project: Project; usingSample: boolean; specialists: DesignSpecialist[] }) {
    const [designerId, setDesignerId] = useState<number | null>(null);
    const [deadline, setDeadline] = useState('');
    const [errors, setErrors] = useState<Partial<Record<'specialist' | 'deadline' | 'project', string>>>({});
    const [saving, setSaving] = useState(false);
    const { calendar, loading } = useDeadlineCalendar(usingSample ? null : designerId);

    const sorted = [...specialists].sort((x, y) => x.activeProjects - y.activeProjects || x.name.localeCompare(y.name));
    const chosen = sorted.find((s) => s.id === designerId) ?? null;

    const pick = (id: number) => {
        setDesignerId(id);
        setDeadline('');
        setErrors({});
    };

    const save = () => {
        const e: typeof errors = {};
        if (!chosen) e.specialist = 'Select a Design Specialist.';
        if (!deadline) e.deadline = 'Pick the proposal deadline.';
        setErrors(e);
        if (Object.keys(e).length || !chosen) return;

        if (usingSample) {
            toast.info('Assigning works with the real data.');
            return;
        }

        router.patch(
            `${PROJECTS_URL}/${project.id}/design-assignment`,
            { specialistId: chosen.id, deadline },
            {
                preserveScroll: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
                onSuccess: () => toast.success(`${chosen.name} is assigned and was emailed the deadline.`),
                onError: (err) => setErrors({ specialist: err.specialistId, deadline: err.deadline, project: err.project }),
            },
        );
    };

    return (
        <section className="overflow-hidden rounded-xl border border-black/10 bg-white">
            <div className="px-4 py-3 sm:px-5">
                <h3 className="text-base font-bold text-ink">Assign a Design Specialist</h3>
            </div>

            {errors.project && (
                <p role="alert" className="border-t border-red-200 bg-red-50 px-4 py-2.5 text-sm text-red-700 sm:px-5">
                    {errors.project}
                </p>
            )}

            <div className="grid gap-5 border-t border-black/10 px-4 py-4 sm:px-5 lg:grid-cols-2">
                <div className="min-w-0">
                    <p className="mb-2 text-xs font-bold tracking-wide text-ink-soft uppercase">1 · Design Specialist</p>
                    <div role="radiogroup" aria-label="Design Specialist" className="grid gap-2">
                        {sorted.length === 0 && <p className="text-sm text-ink-soft">No active Design Specialists. Ask the Technical Admin to add one.</p>}
                        {sorted.map((s) => {
                            const on = s.id === designerId;
                            return (
                                <button
                                    key={s.id}
                                    type="button"
                                    role="radio"
                                    aria-checked={on}
                                    onClick={() => pick(s.id)}
                                    className={cx(
                                        'flex min-w-0 items-center gap-3 rounded-xl border px-3 py-2.5 text-left transition disabled:cursor-not-allowed disabled:opacity-50',
                                        on ? 'border-gold bg-gold/10 ring-1 ring-gold' : cx('bg-white hover:border-gold/60', errors.specialist ? 'border-red-400' : 'border-black/15'),
                                    )}
                                >
                                    <Avatar name={s.name} small />
                                    <span className="min-w-0 flex-1">
                                        <span className="block truncate text-sm font-bold text-ink">{s.name}</span>
                                        <span className="block text-xs text-ink-soft">
                                            {s.activeProjects} active {s.activeProjects === 1 ? 'project' : 'projects'}
                                            {s.nextDeadline && ` · next deadline ${formatDate(s.nextDeadline)}`}
                                            {!!s.overdue && <span className="text-red-600"> · {s.overdue} overdue</span>}
                                        </span>
                                    </span>
                                    {on && <CheckCircle2 className="size-5 shrink-0 text-gold-dark" />}
                                </button>
                            );
                        })}
                    </div>
                    {errors.specialist && <p className="mt-1.5 text-xs text-red-600">{errors.specialist}</p>}
                </div>

                <div className="min-w-0">
                    <p className="mb-2 text-xs font-bold tracking-wide text-ink-soft uppercase">2 · Proposal deadline</p>
                    {chosen ? (
                        <DeadlineCalendar
                            value={deadline}
                            onChange={(d) => {
                                setDeadline(d);
                                setErrors((x) => ({ ...x, deadline: undefined }));
                            }}
                            calendar={calendar}
                            loading={loading}
                            revision={false}
                            eventDate={project.eventDate}
                            designerName={chosen.name}
                            hasError={!!errors.deadline}
                        />
                    ) : (
                        <p className="flex min-h-40 items-center justify-center rounded-xl border border-dashed border-black/15 p-4 text-center text-sm text-ink-soft">
                            Pick a Design Specialist to see their deadlines.
                        </p>
                    )}
                    {errors.deadline && <p className="mt-1.5 text-xs text-red-600">{errors.deadline}</p>}
                </div>
            </div>

            <div className="sticky bottom-0 z-10 flex flex-col gap-3 border-t border-black/10 bg-[#fcfcfc]/95 px-4 py-3 backdrop-blur sm:flex-row sm:items-center sm:px-5">
                <p className="flex-1 text-sm text-ink-soft">
                    {chosen && deadline
                          ? `Due ${formatDate(deadline)} · ${daysFromToday(deadline)} days. ${chosen.name.split(' ')[0]} is emailed the deadline.`
                          : 'Pick the Design Specialist and the deadline.'}
                </p>
                <button
                    type="button"
                    onClick={save}
                    disabled={saving}
                    className="inline-flex items-center justify-center gap-1.5 rounded-lg bg-gold px-4 py-2 text-sm font-bold text-white hover:bg-gold-dark disabled:cursor-not-allowed disabled:opacity-60"
                >
                    {saving ? <Loader2 className="size-4 animate-spin" /> : <UserCheck className="size-4" />}
                    {chosen ? `Assign ${chosen.name}` : 'Assign'}
                </button>
            </div>
        </section>
    );
}

/* ---------------- Changing the deadline ---------------- */

function ChangeDeadline({
    project,
    state,
    usingSample,
    designerName,
    designerId,
}: {
    project: Project;
    state: DeadlineState;
    usingSample: boolean;
    designerName: string;
    designerId: number;
}) {
    const [open, setOpen] = useState(false);
    const [date, setDate] = useState('');
    const [error, setError] = useState('');
    const [saving, setSaving] = useState(false);
    const { calendar, loading } = useDeadlineCalendar(open && !usingSample ? designerId : null);
    const revision = project.designProposal !== null;

    const save = () => {
        if (!date) {
            setError('Pick the new deadline.');
            return;
        }
        if (usingSample) {
            toast.info('Changing the deadline works with the real data.');
            return;
        }
        router.patch(
            `${PROJECTS_URL}/${project.id}/design-assignment/deadline`,
            { deadline: date },
            {
                preserveScroll: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
                onSuccess: () => {
                    setOpen(false);
                    toast.success(`Deadline changed. ${designerName.split(' ')[0]} was emailed.`);
                },
                onError: (err) => setError(err.deadline ?? 'The deadline could not be changed.'),
            },
        );
    };

    return (
        <>
            {state.missing ? (
                <div className="mt-3 flex flex-col gap-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2.5 text-sm text-amber-900 sm:flex-row sm:items-center">
                    <p className="flex-1">
                        <b>Set a deadline: the event is close.</b> There wasn't room for an automatic one before the event.
                    </p>
                    <OpenButton onClick={() => setOpen(true)} label="Set deadline" />
                </div>
            ) : (
                <div className="mt-3 flex flex-wrap items-center justify-end gap-2">
                    {state.tight && !state.overdue && <span className="mr-auto text-xs font-semibold text-amber-700">Tight schedule: fewer than 10 days before the event</span>}
                    <OpenButton onClick={() => setOpen(true)} label="Change deadline" />
                </div>
            )}

            <Dialog open={open} onOpenChange={(o) => !saving && setOpen(o)}>
                <DialogContent className="gap-0 overflow-hidden p-0 sm:max-w-md">
                    <DialogHeader className="border-b border-black/10 px-5 py-4 pr-12 text-left">
                        <DialogTitle>{state.missing ? 'Set the deadline' : 'Change the deadline'}</DialogTitle>
                        <DialogDescription>
                            {state.date ? `Now due ${formatDate(state.date)}. ` : ''}
                            {designerName} is emailed the new date.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="px-5 py-4">
                        <DeadlineCalendar
                            value={date}
                            onChange={(d) => {
                                setDate(d);
                                setError('');
                            }}
                            calendar={calendar}
                            loading={loading}
                            revision={revision}
                            eventDate={project.eventDate}
                            designerName={designerName}
                            hasError={!!error}
                        />
                        {error && <p className="mt-1.5 text-xs text-red-600">{error}</p>}
                    </div>
                    <DialogFooter className="gap-2 border-t border-black/10 px-5 py-3 sm:gap-2">
                        <button
                            type="button"
                            onClick={() => setOpen(false)}
                            disabled={saving}
                            className="inline-flex items-center justify-center rounded-lg border border-black/15 bg-white px-4 py-2 text-sm font-bold text-ink hover:bg-black/[0.03] disabled:opacity-50"
                        >
                            Cancel
                        </button>
                        <button
                            type="button"
                            onClick={save}
                            disabled={saving}
                            className="inline-flex items-center justify-center gap-1.5 rounded-lg bg-gold px-4 py-2 text-sm font-bold text-white hover:bg-gold-dark disabled:opacity-60"
                        >
                            {saving ? <Loader2 className="size-4 animate-spin" /> : <CalendarClock className="size-4" />} Save deadline
                        </button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

function OpenButton({ onClick, label }: { onClick: () => void; label: string }) {
    return (
        <button
            type="button"
            onClick={onClick}
            className="inline-flex items-center justify-center gap-1.5 rounded-lg border border-black/15 bg-white px-3 py-1.5 text-sm font-bold text-ink hover:border-gold"
        >
            <CalendarClock className="size-4" /> {label}
        </button>
    );
}
