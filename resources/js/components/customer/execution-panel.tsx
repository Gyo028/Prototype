import { CalendarClock, CalendarDays, ChevronDown } from 'lucide-react';
import { useState } from 'react';
import { formatDate, fromISO, toISO } from '@/components/customer/project-types';
import type { ExecutionInfo, ExecutionStage } from '@/components/customer/project-types';
import PhotoViewer from '@/components/customer/photo-viewer';
import { Pill, cx } from '@/components/dashboard/ui';

/*
 * Fabrication and installation (steps 5–6), read-only for the customer. One card,
 * like the other steps:
 *
 *  - the stage, its status, the start and target dates (installation: and the
 *    event date), and a progress line: starts in N days, day N of M, or finished
 *    early / on time / late
 *  - the latest move of the dates in one slim line, with the reason (earlier
 *    moves folded)
 *  - once done: the Project Manager's note and the photos of the finished work
 *
 * The Project Manager sets the dates, may move them with a reason, and marks the
 * work done with photos as proof. The header band already says where the work is,
 * so the card doesn't repeat it.
 */

type Props = {
    kind: 'fabrication' | 'installation';
    execution: ExecutionInfo;
};

const TITLE = { fabrication: 'Fabrication', installation: 'Installation' } as const;
const PHOTOS = { fabrication: 'Finished pieces', installation: 'Finished set-up' } as const;

/** Days from a to b (ISO dates). */
const days = (a: string, b: string) => Math.round((fromISO(b).getTime() - fromISO(a).getTime()) / 86_400_000);
const plural = (n: number, word: string) => `${n} ${word}${n === 1 ? '' : 's'}`;
/** "Sat, Nov 21, 2026" */
const longDay = (iso: string) => fromISO(iso).toLocaleDateString('en-US', { weekday: 'short', month: 'short', day: 'numeric', year: 'numeric' });
const range = (start: string, end: string) => (start === end ? formatDate(start) : `${formatDate(start)} – ${formatDate(end)}`);

export default function ExecutionPanel({ kind, execution }: Props) {
    const stage = execution[kind];
    const s = stage.schedule;
    const [photo, setPhoto] = useState<number | null>(null);
    const done = stage.state === 'done';

    if (!s) {
        return (
            <section className="flex items-start gap-3 rounded-xl border border-black/10 bg-white p-4 sm:p-5">
                <CalendarDays className="mt-0.5 size-5 shrink-0 text-ink-soft" />
                <div>
                    <p className="font-bold text-ink">Dates to be set</p>
                    <p className="text-sm text-ink-soft">
                        Our team sets the start and target dates soon. You&apos;ll see them here, with photos once it&apos;s done.
                    </p>
                </div>
            </section>
        );
    }

    const progress = progressOf(stage, s);
    const [latest, ...older] = stage.changes;
    const c = stage.completion;

    return (
        <section className="overflow-hidden rounded-xl border border-black/10 bg-white">
            {/* Status, dates and the progress line. */}
            <div className="p-4 sm:p-5">
                <div className="mb-3 flex items-center justify-between gap-3">
                    <h3 className="font-bold text-ink">{kind === 'installation' && execution.installation.delivery ? 'Delivery' : TITLE[kind]}</h3>
                    <StatePill stage={stage} />
                </div>
                <dl className={cx('grid grid-cols-2 gap-3 text-sm', kind === 'installation' && 'sm:grid-cols-3')}>
                    <div>
                        <dt className="text-xs text-ink-soft">Start</dt>
                        <dd className="font-semibold text-ink">{longDay(s.start)}</dd>
                    </div>
                    <div>
                        <dt className="text-xs text-ink-soft">Target completion</dt>
                        <dd className="font-semibold text-ink">{longDay(s.end)}</dd>
                    </div>
                    {kind === 'installation' && (
                        <div className="col-span-2 rounded-lg bg-gold/10 px-3 py-1.5 sm:col-span-1">
                            <dt className="text-xs text-gold-dark">Your event</dt>
                            <dd className="font-semibold text-ink">
                                {execution.installation.event.date === execution.installation.event.endDate
                                    ? longDay(execution.installation.event.date)
                                    : range(execution.installation.event.date, execution.installation.event.endDate)}
                            </dd>
                        </div>
                    )}
                </dl>
                <div
                    className="mt-3 h-1.5 overflow-hidden rounded-full bg-black/10"
                    role="progressbar"
                    aria-valuenow={progress.percent}
                    aria-valuemin={0}
                    aria-valuemax={100}
                >
                    <div className={cx('h-full rounded-full', done ? 'bg-green-600' : 'bg-gold')} style={{ width: `${progress.percent}%` }} />
                </div>
                <p className="mt-1 text-xs text-ink-soft">{progress.text}</p>
            </div>

            {/* The latest move, while the work is still to come or going on. */}
            {!done && latest && (
                <div className="flex items-start gap-3 border-t border-black/10 bg-neutral-50 px-4 py-3 text-sm sm:px-5">
                    <CalendarClock className="mt-0.5 size-4 shrink-0 text-gold-dark" />
                    <div className="min-w-0">
                        <p>
                            <span className="font-bold text-ink">{movedBy(latest, s)}</span>
                            <span className="text-ink-soft"> · was {range(latest.start, latest.end)}</span>
                        </p>
                        {latest.reason && <p className="text-ink-soft">Reason: {latest.reason}</p>}
                    </div>
                </div>
            )}

            {/* Done: the note and the photos as proof. */}
            {c && (
                <div className="border-t border-black/10 p-4 sm:p-5">
                    <div className="flex flex-wrap items-baseline justify-between gap-2">
                        <h4 className="font-bold text-ink">
                            {PHOTOS[kind]} ({c.photos.length})
                        </h4>
                        <span className="text-xs text-ink-soft">Recorded {formatDate(c.recordedAt)}</span>
                    </div>
                    {c.note && <p className="mt-1 text-sm whitespace-pre-line text-ink-soft">{c.note}</p>}
                    <ul className="mt-3 grid grid-cols-3 gap-2 sm:grid-cols-4 lg:grid-cols-6">
                        {c.photos.map((p, i) => (
                            <li key={p.id}>
                                <button
                                    type="button"
                                    onClick={() => setPhoto(i)}
                                    className="group block w-full overflow-hidden rounded-lg border border-black/10 bg-black/5 hover:border-gold"
                                    aria-label={`View ${p.name}`}
                                >
                                    <img
                                        src={p.url}
                                        alt={p.name}
                                        loading="lazy"
                                        className="aspect-[3/2] w-full object-cover transition group-hover:opacity-90"
                                    />
                                </button>
                            </li>
                        ))}
                    </ul>
                    <PhotoViewer photos={c.photos} index={photo} onIndex={setPhoto} />
                </div>
            )}

            {/* Earlier moves (all of them once done), folded. */}
            {(done ? stage.changes : older).length > 0 && <Changes changes={done ? stage.changes : older} />}
        </section>
    );
}

function StatePill({ stage }: { stage: ExecutionStage }) {
    const done = stage.schedule?.completedAt;

    switch (stage.state) {
        case 'done':
            return <Pill tone="green">{done ? `Done ${formatDate(done)}` : 'Done'}</Pill>;
        case 'in_progress':
            return <Pill tone="blue">In progress</Pill>;
        case 'scheduled':
            return <Pill tone="yellow">Scheduled</Pill>;
        default:
            return <Pill tone="gray">Not scheduled yet</Pill>;
    }
}

/** How far along: a bar width and one line ("Starts in 12 days", "Day 10 of 18 · 8 days to go", "Finished Dec 7, a day early"). */
function progressOf(stage: ExecutionStage, s: NonNullable<ExecutionStage['schedule']>): { percent: number; text: string } {
    const today = toISO(new Date());
    const total = days(s.start, s.end) + 1;

    if (stage.state === 'done') {
        const at = s.completedAt ?? s.end;
        const diff = days(s.end, at);
        const when = diff < 0 ? `${plural(-diff, 'day')} early` : diff > 0 ? `${plural(diff, 'day')} late` : 'on time';
        return { percent: 100, text: `Finished ${longDay(at)}, ${when}` };
    }

    const untilStart = days(today, s.start);
    if (untilStart > 0) {
        return { percent: 0, text: `Starts in ${plural(untilStart, 'day')}` };
    }

    const day = Math.min(days(s.start, today) + 1, total);
    const left = days(today, s.end);
    const tail = left > 0 ? `${plural(left, 'day')} to go` : left === 0 ? 'target is today' : `${plural(-left, 'day')} past the target`;
    return { percent: Math.max(4, Math.round((day / total) * 100)), text: `Day ${day} of ${total} · ${tail}` };
}

/** "Moved by 3 days", "Moved 2 days earlier", or "Target moved by 4 days" when only the end changed. */
function movedBy(was: ExecutionStage['changes'][number], now: NonNullable<ExecutionStage['schedule']>): string {
    const shift = days(was.start, now.start);
    if (shift > 0) return `Moved by ${plural(shift, 'day')}`;
    if (shift < 0) return `Moved ${plural(-shift, 'day')} earlier`;
    const end = days(was.end, now.end);
    return end === 0 ? 'Dates updated' : end > 0 ? `Target moved by ${plural(end, 'day')}` : `Target moved ${plural(-end, 'day')} earlier`;
}

/** Schedule moves, folded at the bottom of the card. */
function Changes({ changes }: { changes: ExecutionStage['changes'] }) {
    const [open, setOpen] = useState(false);

    return (
        <div className="border-t border-black/10 bg-neutral-50">
            <button
                type="button"
                onClick={() => setOpen((v) => !v)}
                aria-expanded={open}
                className="flex w-full items-center gap-2 px-4 py-2.5 text-left text-sm font-semibold text-ink-soft hover:text-ink sm:px-5"
            >
                <CalendarClock className="size-4" /> Schedule changes ({changes.length})
                <ChevronDown className={cx('ml-auto size-4 transition', open && 'rotate-180')} />
            </button>
            {open && (
                <ul className="grid gap-2 px-4 pb-4 sm:px-5">
                    {changes.map((c, i) => (
                        <li key={i} className="rounded-lg border border-black/10 bg-white p-3 text-sm">
                            <p className="text-ink">
                                Was <span className="font-semibold">{range(c.start, c.end)}</span>
                            </p>
                            {c.reason && <p className="text-ink-soft">Reason: {c.reason}</p>}
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
