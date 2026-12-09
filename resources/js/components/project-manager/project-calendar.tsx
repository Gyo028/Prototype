import { Link, router } from '@inertiajs/react';
import { CalendarX2, ChevronLeft, ChevronRight, Loader2 } from 'lucide-react';
import { useMemo, useState } from 'react';
import { formatTime } from '@/components/customer/project-types';
import { OutlineButton, PageHeader, Panel, cx } from '@/components/dashboard/ui';

/*
 * The milestone calendar shared by the Project Manager and the Owner: every project's
 * event, consultations, ocular visits, fabrication and installation, coloured by kind.
 * Laptops show the month grid; phones show the month as a list by day. Only the shown
 * month is loaded (?month=YYYY-MM); a milestone opens its project.
 */

export type Milestone = {
    id: number;
    projectId: number;
    code: string;
    title: string;
    type: 'event' | 'consultation' | 'ocular' | 'fabrication' | 'installation' | 'delivery' | 'egress';
    startDate: string; // 'YYYY-MM-DD'
    endDate: string;
    time: string | null; // 'HH:mm' for appointments
};

type Filter = 'all' | 'events' | 'appointments' | 'execution';

const FILTERS: { value: Filter; label: string; types: Milestone['type'][] }[] = [
    { value: 'all', label: 'All', types: ['event', 'consultation', 'ocular', 'fabrication', 'installation', 'delivery', 'egress'] },
    { value: 'events', label: 'Events', types: ['event'] },
    { value: 'appointments', label: 'Appointments', types: ['consultation', 'ocular'] },
    { value: 'execution', label: 'Fabrication and installation', types: ['fabrication', 'installation', 'delivery', 'egress'] },
];

const KINDS: Record<Milestone['type'], { label: string; style: string }> = {
    event: { label: 'Event', style: 'bg-green-100 text-green-900 border-green-300' },
    consultation: { label: 'Consultation', style: 'bg-sky-100 text-sky-900 border-sky-300' },
    ocular: { label: 'Ocular visit', style: 'bg-purple-100 text-purple-900 border-purple-300' },
    fabrication: { label: 'Fabrication', style: 'bg-yellow-100 text-yellow-900 border-yellow-300' },
    installation: { label: 'Installation', style: 'bg-orange-100 text-orange-900 border-orange-300' },
    delivery: { label: 'Delivery', style: 'bg-teal-100 text-teal-900 border-teal-300' },
    egress: { label: 'Egress (pull-out)', style: 'bg-blue-100 text-blue-900 border-blue-300' },
};

const WEEKDAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
const pad = (n: number) => String(n).padStart(2, '0');
const ymd = (d: Date) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
const monthKey = (d: Date) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}`;

type Props = {
    month: string; // 'YYYY-MM'
    milestones: Milestone[];
    /** The page's own URL, for moving between months. */
    pageUrl: string;
    /** Where a milestone opens its project: `${projectBase}/${id}`. */
    projectBase: string;
};

export default function ProjectCalendar({ month, milestones, pageUrl, projectBase }: Props) {
    const [filter, setFilter] = useState<Filter>('all');
    const [loading, setLoading] = useState(false);

    const shown = new Date(Number(month.slice(0, 4)), Number(month.slice(5, 7)) - 1, 1);
    const todayYmd = ymd(new Date());
    const types = FILTERS.find((f) => f.value === filter)!.types;
    const visible = useMemo(() => milestones.filter((m) => types.includes(m.type)), [milestones, types]);

    // 6 rows × 7 days, from the Sunday on or before the 1st.
    const start = new Date(shown);
    start.setDate(1 - shown.getDay());
    const days = Array.from({ length: 42 }, (_, i) => {
        const d = new Date(start);
        d.setDate(start.getDate() + i);
        return d;
    });

    const on = (day: string) => visible.filter((m) => m.startDate <= day && day <= m.endDate);
    const monthDays = days.filter((d) => d.getMonth() === shown.getMonth()).map(ymd);
    const inMonth = visible.filter((m) => m.startDate <= monthDays[monthDays.length - 1] && m.endDate >= monthDays[0]).length;

    const go = (to: Date) =>
        router.get(pageUrl, { month: monthKey(to) }, { only: ['month', 'milestones'], preserveState: true, preserveScroll: true, replace: true, onStart: () => setLoading(true), onFinish: () => setLoading(false) });
    const move = (by: number) => go(new Date(shown.getFullYear(), shown.getMonth() + by, 1));

    return (
        <>
            <PageHeader title="Calendar" description="Every project's milestones: events, consultations, ocular visits, fabrication and installation." />

            <Panel className="p-4 sm:p-6">
                <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 className="flex items-center gap-2 text-lg font-bold text-ink">
                            {shown.toLocaleDateString('en-PH', { month: 'long', year: 'numeric' })}
                            {loading && <Loader2 className="size-4 animate-spin text-ink-soft" />}
                        </h2>
                        <p className="text-xs text-ink-soft">
                            {inMonth} {inMonth === 1 ? 'milestone' : 'milestones'} this month
                        </p>
                    </div>
                    <div className="flex gap-2">
                        <OutlineButton onClick={() => move(-1)} aria-label="Previous month">
                            <ChevronLeft className="size-4" />
                        </OutlineButton>
                        <OutlineButton onClick={() => go(new Date())}>Today</OutlineButton>
                        <OutlineButton onClick={() => move(1)} aria-label="Next month">
                            <ChevronRight className="size-4" />
                        </OutlineButton>
                    </div>
                </div>

                <div role="group" aria-label="Show" className="mb-4 flex flex-wrap gap-2">
                    {FILTERS.map((f) => (
                        <button
                            key={f.value}
                            type="button"
                            aria-pressed={filter === f.value}
                            onClick={() => setFilter(f.value)}
                            className={cx(
                                'inline-flex h-8 items-center rounded-full border px-3 text-sm font-bold whitespace-nowrap transition',
                                filter === f.value ? 'border-ink bg-ink text-white' : 'border-black/15 bg-white text-ink hover:border-gold',
                            )}
                        >
                            {f.label}
                        </button>
                    ))}
                </div>

                {/* Laptops and tablets: the month grid */}
                <div className="hidden grid-cols-7 overflow-hidden rounded-xl border border-black/10 md:grid">
                    {WEEKDAYS.map((w) => (
                        <div key={w} className="border-b border-black/10 bg-black/5 px-2 py-2 text-center text-xs font-bold tracking-wide text-ink-soft uppercase">
                            {w}
                        </div>
                    ))}
                    {days.map((d) => {
                        const day = ymd(d);
                        const list = on(day);
                        const other = d.getMonth() !== shown.getMonth();

                        return (
                            <div key={day} className={cx('min-h-28 border-r border-b border-black/10 p-1.5 [&:nth-child(7n)]:border-r-0', other && 'bg-black/[0.02]')}>
                                <p
                                    className={cx(
                                        'mb-1 inline-flex size-6 items-center justify-center rounded-full text-xs font-semibold',
                                        day === todayYmd ? 'bg-gold text-white' : other ? 'text-ink-soft/50' : 'text-ink',
                                    )}
                                >
                                    {d.getDate()}
                                </p>
                                <div className="grid gap-1">
                                    {list.map((m) => (
                                        <Link
                                            key={m.id}
                                            href={`${projectBase}/${m.projectId}`}
                                            title={`${KINDS[m.type].label} · ${m.code} · ${m.title}`}
                                            className={cx('truncate rounded-md border px-1.5 py-1 text-[11px] leading-tight font-semibold transition hover:brightness-95', KINDS[m.type].style)}
                                        >
                                            {m.time && `${formatTime(m.time)} `}
                                            {KINDS[m.type].label} · {m.code}
                                        </Link>
                                    ))}
                                </div>
                            </div>
                        );
                    })}
                </div>

                {/* Phones: the month as a list by day */}
                <ol className="grid gap-3 md:hidden">
                    {monthDays.filter((day) => on(day).length > 0).length === 0 && (
                        <li className="flex flex-col items-center gap-2 py-10 text-center text-sm text-ink-soft">
                            <CalendarX2 className="size-8" /> No milestones this month.
                        </li>
                    )}
                    {monthDays
                        .filter((day) => on(day).length > 0)
                        .map((day) => (
                            <li key={day}>
                                <p className={cx('mb-1.5 text-xs font-bold uppercase', day === todayYmd ? 'text-gold-dark' : 'text-ink-soft')}>
                                    {new Date(`${day}T00:00:00`).toLocaleDateString('en-PH', { weekday: 'short', month: 'short', day: 'numeric' })}
                                    {day === todayYmd && ' · Today'}
                                </p>
                                <div className="grid gap-1.5">
                                    {on(day).map((m) => (
                                        <Link key={m.id} href={`${projectBase}/${m.projectId}`} className={cx('block rounded-lg border px-3 py-2 text-sm', KINDS[m.type].style)}>
                                            <span className="block font-bold">
                                                {KINDS[m.type].label}
                                                {m.time && ` · ${formatTime(m.time)}`}
                                            </span>
                                            <span className="block text-xs opacity-80">
                                                {m.code} · {m.title}
                                            </span>
                                        </Link>
                                    ))}
                                </div>
                            </li>
                        ))}
                </ol>

                <div className="mt-4 flex flex-wrap gap-2 text-xs">
                    {Object.values(KINDS).map((k) => (
                        <span key={k.label} className={cx('rounded-md border px-2 py-0.5 font-semibold', k.style)}>
                            {k.label}
                        </span>
                    ))}
                </div>
            </Panel>
        </>
    );
}
