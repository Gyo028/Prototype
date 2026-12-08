import { Head, Link } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import DesignSpecialistLayout from '@/layouts/design-specialist-layout';

type ProjectStatus = 'new' | 'in_review' | 'revision_pm' | 'revision_customer';

interface DashboardStats {
    activeAssignments: number;
    completed: number;
    revisionRequests: number;
    revisionsFromPm: number;
    revisionsFromCustomer: number;
    awaitingReview: number;
    toStart: number;
    upcomingDeadlines: number;
    upcomingDays: number;
}

interface ActionItem {
    id: number;
    code: string;
    name: string;
    eventDate: string;
    dueDate: string;
    status: ProjectStatus;
    /** e.g. "Project Manager review", "Revision requested" */
    stateLabel: string;
    /** Who asked for the revision, e.g. "Ana Reyes (Project Manager)" */
    requestedBy: string | null;
    requestedAt: string | null;
    message: string | null;
}

interface UpcomingEvent {
    id: number;
    name: string;
    venue: string;
    eventDate: string;
}

interface ProjectUpdate {
    id: number;
    kind: 'revision' | 'assigned' | 'approved';
    text: string;
    createdAt: string;
}

interface CalendarEvent {
    date: string;
    endDate: string | null;
    projectId: number;
    name: string;
    venue: string;
    /** event = the project's event date; assigned = the day it was assigned to you */
    kind: 'event' | 'assigned';
}

interface DashboardProps {
    userName?: string;
    stats?: DashboardStats;
    actionItems?: ActionItem[];
    upcomingEvents?: UpcomingEvent[];
    calendarEvents?: CalendarEvent[];
    recentUpdates?: ProjectUpdate[];
}

const EMPTY_STATS: DashboardStats = {
    activeAssignments: 0,
    completed: 0,
    revisionRequests: 0,
    revisionsFromPm: 0,
    revisionsFromCustomer: 0,
    awaitingReview: 0,
    toStart: 0,
    upcomingDeadlines: 0,
    upcomingDays: 30,
};

const STATUS_BADGE: Record<ProjectStatus, string> = {
    new: 'bg-blue-100 text-blue-700',
    in_review: 'bg-indigo-100 text-indigo-700',
    revision_pm: 'bg-orange-100 text-orange-700',
    revision_customer: 'bg-purple-100 text-purple-700',
};

const STATUS_LABEL: Record<ProjectStatus, string> = {
    new: 'New assignment',
    in_review: 'Under review',
    revision_pm: 'Revision from Project Manager',
    revision_customer: 'Revision from Customer',
};

const UPDATE_DOT: Record<ProjectUpdate['kind'], string> = {
    revision: 'bg-orange-600',
    assigned: 'bg-blue-600',
    approved: 'bg-green-600',
};

const formatDate = (
    value: string,
    options: Intl.DateTimeFormatOptions = {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
    },
) => {
    const date = new Date(value);

    if (Number.isNaN(date.getTime())) return 'Date unavailable';

    return new Intl.DateTimeFormat('en-PH', options).format(date);
};

const daysUntil = (value: string) => {
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return null;

    const today = new Date();
    today.setHours(0, 0, 0, 0);
    date.setHours(0, 0, 0, 0);

    return Math.ceil((date.getTime() - today.getTime()) / 86400000);
};

export default function Dashboard({
    userName = 'Design Specialist',
    stats = EMPTY_STATS,
    actionItems = [],
    upcomingEvents = [],
    calendarEvents = [],
    recentUpdates = [],
}: DashboardProps) {
    const today = new Date();
    const revisions = actionItems.filter((item) => item.status.startsWith('revision_'));

    // Your to-do list: returned designs first, then new projects to start.
    const todo = [
        ...revisions.map((item) => ({
            id: item.id,
            tone: 'bg-orange-50',
            title: `Revise the design for ${item.name}`,
            detail: `Sent back by ${item.requestedBy ?? 'a reviewer'}. Read the remarks, then submit a new version.`,
            action: 'Open & revise',
        })),
        ...actionItems
            .filter((item) => item.status === 'new')
            .map((item) => ({
                id: item.id,
                tone: 'bg-blue-50',
                title: `Start the design for ${item.name}`,
                detail: `Event on ${formatDate(item.eventDate)}. Check the project details, then upload your 2D design and quotation.`,
                action: 'Open & start',
            })),
    ];
return (
    <DesignSpecialistLayout>
        <Head title="Design Specialist Dashboard" />
        <main className="flex flex-col gap-5">
        <header className="flex flex-col justify-between gap-4 lg:flex-row lg:items-center">
            <div>
                <p className="text-xs text-neutral-500">
                    {formatDate(today.toISOString(), {
                        weekday: 'long',
                        month: 'long',
                        day: 'numeric',
                        year: 'numeric',
})}
 </p>

<h1 className="mt-1 text-2xl font-bold text-ink"> Welcome back, {userName}
</h1>

<p className="mt-1 text-sm text-neutral-500">Here's what needs your attention today.</p>

</div>
</header>


<section className="rounded-xl border border-neutral-200 bg-white p-4">
    <div className="flex flex-wrap items-center justify-between gap-2">
        <h2 className="text-sm font-bold text-ink">To do</h2>
        <Link href="/design-specialist/projects" className="text-xs font-semibold text-purple-800 hover:underline">
            See all assigned projects →
        </Link>
    </div>
    {todo.length === 0 ? (
        <p className="mt-3 rounded-lg bg-green-50 px-4 py-3 text-xs text-green-800">
            ✓ Nothing waiting on you.{' '}
            {stats.awaitingReview > 0
                ? `${stats.awaitingReview} ${stats.awaitingReview === 1 ? 'design is' : 'designs are'} being reviewed. You'll see it here if it's sent back.`
                : 'New projects will appear here when the Project Manager assigns them.'}
        </p>
    ) : (
        <ul className="mt-3 flex flex-col gap-2">
            {todo.map((t) => (
                <li key={`${t.id}-${t.title}`} className={`flex flex-col justify-between gap-2 rounded-lg px-4 py-3 sm:flex-row sm:items-center ${t.tone}`}>
                    <div>
                        <p className="text-xs font-semibold text-ink">{t.title}</p>
                        <p className="mt-0.5 text-[11px] text-neutral-600">{t.detail}</p>
                    </div>
                    <Link
                        href={`/design-specialist/projects/${t.id}`}
                        className="whitespace-nowrap rounded-md bg-purple-900 px-3 py-1.5 text-[11px] font-semibold text-white hover:bg-purple-800"
                    >
                        {t.action} →
                    </Link>
                </li>
            ))}
        </ul>
    )}
</section>

<section className="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
    <StatCard
    label="Active assigned projects"
    value={stats.activeAssignments}
    description="Projects you're designing now"
    color="text-ink"
/>

<StatCard
    label="Open revision requests"
    value={stats.revisionRequests}
    description={`${stats.revisionsFromPm} from Project Manager · ${stats.revisionsFromCustomer} from customer`}
    color="text-orange-700"
/>

<StatCard
    label="Proposals under review"
    value={stats.awaitingReview}
    description="Waiting for the Project Manager or customer"
    color="text-ink"
/>

<StatCard
    label="Upcoming Deadlines"
    value={stats.upcomingDeadlines}
    description={`Events in the next ${stats.upcomingDays} days`}
    color="text-purple-700"
/>
</section>

<section className="rounded-xl border border-neutral-200 bg-white p-4">
    <h2 className="mb-3 text-sm font-bold text-ink">
    Proposal workflow
</h2>

<div className="flex flex-wrap items-center gap-2">
    <WorkflowBadge
        label="New assignment"
        count={stats.toStart}
        color="bg-blue-50 text-blue-700"
/>

<span className="text-neutral-300">›</span>
    <WorkflowBadge
        label="In Review"
        count={stats.awaitingReview}
        color="bg-indigo-50 text-indigo-700"
/>

<span className="text-neutral-300">›</span>
<WorkflowBadge
    label="Revision requested"
    count={stats.revisionRequests}
    color="bg-orange-50 text-orange-700"
/>
<span className="text-neutral-300">›</span>
<WorkflowBadge
    label="Completed"
    count={stats.completed}
    color="bg-green-50 text-green-700"
/>
</div>
</section>

<div className="grid grid-cols-1 gap-4 xl:grid-cols-12">
<div className="flex flex-col gap-4 xl:col-span-8">
<section className="rounded-xl border border-neutral-200 bg-white p-4">
<div className="mb-4 flex items-center justify-between">
<h2 className="text-base font-bold text-ink"> Revision requests
</h2>
 
<span className="text-xs text-neutral-500"> {revisions.length} requests
</span>
</div>
{revisions.length === 0 ? (
    <EmptyState text="No revision requests at the moment." />
    ) : (
<div className="flex flex-col gap-3">
    {revisions.map((item) => (
    <article key={item.id} className="rounded-lg border border-orange-100 bg-orange-50/50 p-4"
>
<div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-start">
<div className="min-w-0">
<div className="flex flex-wrap items-center gap-2">
<Link href={`/design-specialist/projects/${item.id}`} className="text-sm font-bold text-ink hover:text-purple-800 hover:underline">
    {item.name}
</Link>
<span className="text-[10px] text-neutral-500"> {item.code}
</span>
</div>
<span className={`mt-2 inline-block rounded-full px-2 py-1 text-[10px] font-semibold ${STATUS_BADGE[item.status]}`}>
{STATUS_LABEL[item.status]}
</span>
{item.requestedBy && (
<p className="mt-2 text-[11px] font-semibold text-neutral-800">
    Requested by {item.requestedBy}
    {item.requestedAt && <span className="font-normal text-neutral-500"> · {formatDate(item.requestedAt)}</span>}
</p>
)}
{item.message && (
<p className="mt-1 whitespace-pre-line rounded-md bg-white p-2 text-xs leading-relaxed text-neutral-700"> "{item.message}"
</p>
)}
<p className="mt-2 text-[10px] text-neutral-500"> Event date: {formatDate(item.eventDate)}
</p>
<p className="mt-1 text-[10px] text-neutral-500"> Due: {formatDate(item.dueDate)}
</p>
</div>
</div>
</article>
))}
</div>
)}
</section>
    <section className="rounded-xl border border-neutral-200 bg-white p-4">
<div className="mb-4 flex flex-wrap items-center justify-between gap-2">
<h2 className="text-base font-bold text-ink">
    Assigned projects
</h2>
<span className="rounded-full bg-neutral-100 px-3 py-1 text-xs text-neutral-600"> {actionItems.length} projects
</span>
</div>
{actionItems.length === 0 ? (
<EmptyState text="No assigned projects available." />
) : (
<div className="overflow-x-auto">
    <table className="w-full min-w-[650px] text-left">
<thead>
    <tr className="border-b border-neutral-100 bg-neutral-50 text-[11px] text-neutral-500">
        <th className="px-3 py-3 font-medium">Project</th>
        <th className="px-3 py-3 font-medium">Event date</th>
        <th className="px-3 py-3 font-medium">Proposal status</th>
        <th className="px-3 py-3 font-medium">Design due date</th>
</tr>
</thead>
<tbody>
{actionItems.map((item) => (
<tr
    key={item.id} className="border-b border-neutral-100 last:border-0 hover:bg-neutral-50" >
<td className="px-3 py-3">
<Link href={`/design-specialist/projects/${item.id}`} className="text-xs font-semibold text-ink hover:text-purple-800 hover:underline"> {item.name}
</Link>
<p className="mt-1 text-[10px] text-neutral-500"> {item.code}
</p>
</td>
<td className="px-3 py-3 text-xs text-neutral-600"> {formatDate(item.eventDate)}
</td>
<td className="px-3 py-3"> <span className={`whitespace-nowrap rounded-full px-2 py-1 text-[10px] font-semibold ${STATUS_BADGE[item.status]}`}>   {STATUS_LABEL[item.status]}
</span>
</td>
    <td className="px-3 py-3 text-xs font-semibold text-orange-700"> {formatDate(item.dueDate, {
    month: 'short',  day: 'numeric',
})}
</td>
</tr>
))}
</tbody>
</table>
</div>
)}
</section>
<div className="grid grid-cols-1 gap-4 md:grid-cols-2">
<section className="rounded-xl border border-neutral-200 bg-white p-4">
<h2 className="mb-4 text-base font-bold text-ink"> Upcoming deadlines
</h2>
    {upcomingEvents.length === 0 ? ( <EmptyState text="No upcoming events." />
) :(
<div className="flex flex-col gap-4"> {upcomingEvents.map((event) => (
<div
    key={event.id} className="flex items-center gap-3" >
    <DateBadge iso={event.eventDate} />
<div className="min-w-0">
<Link href={`/design-specialist/projects/${event.id}`} className="block truncate text-xs font-semibold text-ink hover:text-purple-800 hover:underline"> {event.name}
</Link>
    <p className="mt-1 truncate text-[10px] text-neutral-500"> {event.venue}
</p>
<p className="mt-1 text-[10px] text-purple-700"> {formatDate(event.eventDate)}
</p>
</div>
</div>
))}
</div>
)}
</section>
    <section className="rounded-xl border border-neutral-200 bg-white p-4">
<h2 className="mb-4 text-base font-bold text-ink">
        Notifications
</h2>
                            {recentUpdates.length === 0 ? (
                                <EmptyState text="You're all caught up!" />
                            ) : (
                                <div className="flex flex-col">
                                    {recentUpdates.map((update) => (
                                        <div
                                            key={update.id}
                                            className="flex gap-3 border-b border-neutral-100 py-3 last:border-0"
                                        >
                                            <span
                                                className={`mt-1 size-2 shrink-0 rounded-full ${UPDATE_DOT[update.kind]}`}
                                            />

                                            <div className="min-w-0">
                                                <p className="text-xs leading-relaxed text-neutral-700">
                                                    {update.text}
                                                </p>

                                                <p className="mt-1 text-[10px] text-neutral-400">
                                                    {formatDate(update.createdAt, {
                                                        month: 'short',
                                                        day: 'numeric',
                                                        hour: 'numeric',
                                                        minute: '2-digit',
                                                    })}
                                                </p>
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </section>
</div>
</div>
<aside className="flex flex-col gap-4 xl:col-span-4">
<MiniCalendar events={calendarEvents} />
                    </aside>
                </div>
            </main>
        </DesignSpecialistLayout>
    );
}


/* ---------- mini calendar ---------- */

const WEEKDAYS = ['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'];

/** "2026-12-05" for a Date, in local time (not UTC, so the day never shifts). */
const ymd = (d: Date) =>
    `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;

function MiniCalendar({ events }: { events: CalendarEvent[] }) {
    const todayKey = ymd(new Date());
    const [month, setMonth] = useState(() => {
        const d = new Date();
        return new Date(d.getFullYear(), d.getMonth(), 1);
    });
    const [selected, setSelected] = useState(todayKey);

    // Each day → what happens on it. Multi-day events fill every day of their range.
    const byDay = useMemo(() => {
        const map = new Map<string, CalendarEvent[]>();
        const add = (key: string, e: CalendarEvent) => map.set(key, [...(map.get(key) ?? []), e]);

        events.forEach((e) => {
            const start = new Date(`${e.date}T00:00:00`);
            const end = e.endDate ? new Date(`${e.endDate}T00:00:00`) : start;
            for (let d = new Date(start), i = 0; d <= end && i < 62; d.setDate(d.getDate() + 1), i++) {
                add(ymd(d), e);
            }
        });

        return map;
    }, [events]);

    const days = useMemo(() => {
        const first = new Date(month);
        first.setDate(1 - first.getDay()); // back to Sunday
        return Array.from({ length: 42 }, (_, i) => {
            const d = new Date(first);
            d.setDate(first.getDate() + i);
            return d;
        });
    }, [month]);

    const shift = (by: number) => setMonth((m) => new Date(m.getFullYear(), m.getMonth() + by, 1));
    const goToday = () => {
        const d = new Date();
        setMonth(new Date(d.getFullYear(), d.getMonth(), 1));
        setSelected(todayKey);
    };

    const selectedEvents = byDay.get(selected) ?? [];
    const upcoming = events
        .filter((e) => e.kind === 'event' && e.date >= todayKey)
        .sort((a, b) => a.date.localeCompare(b.date))
        .slice(0, 3);

    return (
        <section className="rounded-xl border border-neutral-200 bg-white p-4">
            <div className="mb-3 flex items-center justify-between">
                <h2 className="text-base font-bold text-ink">
                    {month.toLocaleDateString('en-PH', { month: 'long', year: 'numeric' })}
                </h2>
                <div className="flex items-center gap-1">
                    <button type="button" onClick={() => shift(-1)} className="rounded-md px-2 py-1 text-sm text-neutral-600 hover:bg-neutral-100" aria-label="Previous month">
                        ‹
                    </button>
                    <button type="button" onClick={goToday} className="rounded-md px-2 py-1 text-[10px] font-semibold text-purple-800 hover:bg-purple-50">
                        Today
                    </button>
                    <button type="button" onClick={() => shift(1)} className="rounded-md px-2 py-1 text-sm text-neutral-600 hover:bg-neutral-100" aria-label="Next month">
                        ›
                    </button>
                </div>
            </div>

            <div className="grid grid-cols-7 text-center text-[10px] font-medium text-neutral-400">
                {WEEKDAYS.map((w) => (
                    <span key={w} className="py-1">
                        {w}
                    </span>
                ))}
            </div>

            <div className="grid grid-cols-7 gap-y-1 text-center">
                {days.map((d) => {
                    const key = ymd(d);
                    const inMonth = d.getMonth() === month.getMonth();
                    const dayEvents = byDay.get(key) ?? [];
                    const hasEvent = dayEvents.some((e) => e.kind === 'event');
                    const hasAssigned = dayEvents.some((e) => e.kind === 'assigned');
                    const isToday = key === todayKey;
                    const isSelected = key === selected;

                    return (
                        <button
                            key={key}
                            type="button"
                            onClick={() => setSelected(key)}
                            className={`relative mx-auto flex h-8 w-8 flex-col items-center justify-center rounded-full text-[11px] ${
                                isSelected
                                    ? 'bg-purple-900 font-bold text-white'
                                    : isToday
                                      ? 'border border-purple-900 font-bold text-purple-900'
                                      : inMonth
                                        ? 'text-neutral-800 hover:bg-neutral-100'
                                        : 'text-neutral-300 hover:bg-neutral-50'
                            }`}
                        >
                            {d.getDate()}
                            {(hasEvent || hasAssigned) && (
                                <span className="absolute bottom-0.5 flex gap-0.5">
                                    {hasEvent && <span className={`h-1 w-1 rounded-full ${isSelected ? 'bg-white' : 'bg-purple-600'}`} />}
                                    {hasAssigned && <span className={`h-1 w-1 rounded-full ${isSelected ? 'bg-white' : 'bg-blue-500'}`} />}
                                </span>
                            )}
                        </button>
                    );
                })}
            </div>

            <div className="mt-3 flex gap-3 text-[10px] text-neutral-500">
                <span className="flex items-center gap-1">
                    <span className="h-1.5 w-1.5 rounded-full bg-purple-600" /> Event
                </span>
                <span className="flex items-center gap-1">
                    <span className="h-1.5 w-1.5 rounded-full bg-blue-500" /> New assignment
                </span>
            </div>

            <div className="mt-3 border-t border-neutral-100 pt-3">
                <p className="text-[11px] font-semibold text-neutral-700">
                    {new Date(`${selected}T00:00:00`).toLocaleDateString('en-PH', { weekday: 'long', month: 'long', day: 'numeric' })}
                </p>
                {selectedEvents.length === 0 ? (
                    <p className="mt-1 text-[11px] text-neutral-400">Nothing scheduled.</p>
                ) : (
                    <ul className="mt-2 flex flex-col gap-2">
                        {selectedEvents.map((e, i) => (
                            <li key={`${e.projectId}-${e.kind}-${i}`}>
                                <Link href={`/design-specialist/projects/${e.projectId}`} className="block rounded-lg bg-neutral-50 px-3 py-2 hover:bg-purple-50">
                                    <p className="text-[11px] font-semibold text-ink">{e.name}</p>
                                    <p className="text-[10px] text-neutral-500">
                                        {e.kind === 'event' ? `Event · ${e.venue}` : 'Assigned to you'}
                                    </p>
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
            </div>

            {upcoming.length > 0 && (
                <div className="mt-3 border-t border-neutral-100 pt-3">
                    <p className="text-[11px] font-semibold text-neutral-700">Next events</p>
                    <ul className="mt-2 flex flex-col gap-1">
                        {upcoming.map((e) => (
                            <li key={`next-${e.projectId}`}>
                                <button
                                    type="button"
                                    onClick={() => {
                                        const d = new Date(`${e.date}T00:00:00`);
                                        setMonth(new Date(d.getFullYear(), d.getMonth(), 1));
                                        setSelected(e.date);
                                    }}
                                    className="flex w-full items-center justify-between rounded-md px-2 py-1 text-left hover:bg-neutral-50"
                                >
                                    <span className="truncate text-[11px] text-neutral-700">{e.name}</span>
                                    <span className="ml-2 whitespace-nowrap text-[10px] font-semibold text-purple-700">
                                        {new Date(`${e.date}T00:00:00`).toLocaleDateString('en-PH', { month: 'short', day: 'numeric' })}
                                    </span>
                                </button>
                            </li>
                        ))}
                    </ul>
                </div>
            )}
        </section>
    );
}

function StatCard({
    label,
    value,
    description,
    color,
}: {
    label: string;
    value: number;
    description: string;
    color: string;
}) {
    return (
        <div className="rounded-xl border border-neutral-200 bg-white p-4">
            <p className="text-xs text-neutral-500">{label}</p>
            <p className={`mt-2 text-3xl font-bold ${color}`}>
                {value}
            </p>
            <p className="mt-2 text-[10px] text-neutral-500">
                {description}
            </p>
        </div>
    );
}

function WorkflowBadge({
    label,
    count,
    color,
}: {
    label: string;
    count: number;
    color: string;
}) {
    return (
        <div className={`flex items-center gap-2 rounded-lg px-3 py-2 ${color}`}>
            <span className="text-xs font-semibold">{label}</span>
            <span className="rounded-full bg-white/80 px-2 py-0.5 text-[10px] font-bold">
                {count}
            </span>
        </div>
    );
}

function DateBadge({ iso }: { iso: string }) {
    const date = new Date(iso);

    if (Number.isNaN(date.getTime())) {
        return (
            <div className="flex size-11 shrink-0 items-center justify-center rounded-lg bg-neutral-100 text-xs text-neutral-500">
                --
            </div>
        );
    }

    return (
        <div className="flex size-11 shrink-0 flex-col items-center justify-center rounded-lg bg-purple-50 text-purple-800">
            <span className="text-[9px] font-semibold uppercase">
                {formatDate(iso, { month: 'short' })}
            </span>
            <span className="text-base font-bold leading-none">
                {date.getDate()}
            </span>
        </div>
    );
}


function EmptyState({ text }: { text: string }) {
    return (
        <div className="rounded-lg bg-neutral-50 px-4 py-8 text-center">
            <p className="text-xs text-neutral-500">{text}</p>
        </div>
    );
}