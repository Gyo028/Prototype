import { Deferred, Link, router } from '@inertiajs/react';
import { ArrowRight, CalendarDays, ChevronRight } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import {
    overviewCard as card,
    PanelTitle,
    PeriodSwitch,
    Statement,
} from '@/components/dashboard/overview';
import type { PeriodOption } from '@/components/dashboard/overview';
import { cx } from '@/components/dashboard/ui';
import { peso } from '@/components/owner/dashboard/types';
import { Skeleton } from '@/components/ui/skeleton';

/*
 * Project Manager > Dashboard.
 *
 *   header: greeting and today's date
 *   this week (today + 6 days) | request pipeline (Month / Quarter switch)
 *   unpaid bills               | coming deadlines (next 7 days, and any past due)
 *   ongoing projects by stage (one bar)
 *
 * Only the pipeline follows a period; the rest show the present. The panels load just
 * after the page (deferred); changing the pipeline's period reloads only the pipeline.
 */

type PeriodType = 'month' | 'quarter';

type WeekItem = {
    projectId: number;
    code: string;
    title: string;
    type: string;
    label: string;
    time: string | null;
    until: string | null;
    continues: boolean;
};

type Pipeline = {
    label: string;
    received: number;
    pending: number;
    approved: number;
    rejected: number;
    booked: number;
    contracted: number;
    rate: number;
    statement: string;
};

type UnpaidBills = {
    total: number;
    count: number;
    shown: {
        id: number;
        code: string;
        type: string;
        amount: number;
        dueDate: string | null;
        daysLate: number;
        note: string | null;
    }[];
};

type Deadline = {
    kind: string;
    projectId: number;
    code: string;
    title: string;
    date: string;
    overdue: boolean;
    who: string | null;
};

type Ongoing = {
    total: number;
    stages: { label: string; count: number; phase: string }[];
    statement: string;
};

export type PmDashboardProps = {
    name: string;
    period: { type: PeriodType; value: string; label: string };
    periods: Record<PeriodType, PeriodOption[]>;
    pipeline?: Pipeline;
    week?: { date: string; items: WeekItem[] }[];
    unpaidBills?: UnpaidBills;
    deadlines?: Deadline[];
    ongoing?: Ongoing;
};

const DASHBOARD_URL = '/project-manager';
const PROJECT_URL = (id: number) => `/project-manager/projects/${id}`;

const PERIOD_TYPES: { value: PeriodType; label: string }[] = [
    { value: 'month', label: 'Month' },
    { value: 'quarter', label: 'Quarter' },
];

/** Gold shades from the first stage to the last. */
const STAGE_COLORS = [
    '#E8D5A0',
    '#D9BC5C',
    '#C9A013',
    '#A88512',
    '#8B6914',
    '#5C4A1E',
];

const linkClass =
    'inline-flex items-center gap-1 text-sm font-bold text-gold-dark hover:underline';

function greeting() {
    const hour = new Date().getHours();

    return hour < 12
        ? 'Good morning'
        : hour < 18
          ? 'Good afternoon'
          : 'Good evening';
}

/** Dates arrive as "YYYY-MM-DD" (Manila days); read them as local dates. */
const fromDay = (d: string) => {
    const [y, m, day] = d.split('-').map(Number);

    return new Date(y, m - 1, day);
};

const shortDate = (d: string) =>
    fromDay(d).toLocaleDateString('en-US', { month: 'short', day: 'numeric' });

const time12 = (t: string) => {
    const [h, m] = t.split(':').map(Number);

    return `${((h + 11) % 12) + 1}:${String(m).padStart(2, '0')} ${h < 12 ? 'AM' : 'PM'}`;
};

export default function PmDashboard({
    name,
    period,
    periods,
    pipeline,
    week,
    unpaidBills,
    deadlines,
    ongoing,
}: PmDashboardProps) {
    const today = new Date().toLocaleDateString('en-US', {
        weekday: 'long',
        month: 'long',
        day: 'numeric',
        year: 'numeric',
    });

    return (
        <div className="mx-auto w-full max-w-[1150px] space-y-5 md:space-y-6">
            <header>
                <h1 className="text-ink text-2xl font-bold md:text-3xl">
                    {greeting()}, {name}
                </h1>
                <p className="text-ink-soft mt-1 text-sm md:text-base">
                    {today}
                </p>
            </header>

            <div className="grid grid-cols-1 gap-5 md:gap-6 lg:grid-cols-2">
                <Deferred
                    data={['week', 'unpaidBills', 'deadlines', 'ongoing']}
                    fallback={<ListSkeleton rows={5} />}
                >
                    {() => <ThisWeek days={week!} />}
                </Deferred>
                <PipelinePanel
                    period={period}
                    periods={periods}
                    pipeline={pipeline}
                />
            </div>

            <Deferred
                data={['week', 'unpaidBills', 'deadlines', 'ongoing']}
                fallback={<OverviewSkeleton />}
            >
                {() => (
                    <>
                        <div className="grid grid-cols-1 gap-5 md:gap-6 lg:grid-cols-2">
                            <UnpaidBillsPanel bills={unpaidBills!} />
                            <DeadlinesPanel items={deadlines!} />
                        </div>
                        <OngoingPanel ongoing={ongoing!} />
                    </>
                )}
            </Deferred>
        </div>
    );
}

/* ---------------- This week ---------------- */

function dayLabel(date: string) {
    const d = fromDay(date);
    const now = new Date();
    const today = new Date(now.getFullYear(), now.getMonth(), now.getDate());
    const diff = Math.round((d.getTime() - today.getTime()) / 86_400_000);
    const text = d.toLocaleDateString('en-US', {
        weekday: 'short',
        month: 'short',
        day: 'numeric',
    });

    return diff === 0
        ? `Today · ${text}`
        : diff === 1
          ? `Tomorrow · ${text}`
          : text;
}

function ThisWeek({ days }: { days: { date: string; items: WeekItem[] }[] }) {
    return (
        <section className={card}>
            <PanelTitle
                title="This week"
                aside={
                    <Link
                        href="/project-manager/calendar"
                        className={linkClass}
                    >
                        Calendar <ArrowRight className="size-4" />
                    </Link>
                }
            />
            {days.length === 0 ? (
                <Empty
                    icon={<CalendarDays className="size-7" />}
                    text="Nothing is scheduled in the next 7 days."
                />
            ) : (
                <div className="space-y-3">
                    {days.map((day) => (
                        <div key={day.date}>
                            <p className="text-ink-soft mb-1 text-xs font-bold">
                                {dayLabel(day.date)}
                            </p>
                            <ul className="divide-y divide-black/10 border-t border-black/10">
                                {day.items.map((item) => (
                                    <li
                                        key={`${item.type}-${item.projectId}-${item.label}`}
                                    >
                                        <Link
                                            href={PROJECT_URL(item.projectId)}
                                            className="flex items-center gap-3 py-2 text-sm hover:bg-black/[0.02]"
                                        >
                                            <span className="text-ink-soft w-16 shrink-0 text-xs">
                                                {item.time
                                                    ? time12(item.time)
                                                    : 'All day'}
                                            </span>
                                            <span className="min-w-0 flex-1 truncate">
                                                <span className="text-ink font-semibold">
                                                    {item.label}
                                                </span>
                                                <span className="text-ink-soft">
                                                    {' '}
                                                    · {item.title}
                                                </span>
                                            </span>
                                            {item.until && (
                                                <span className="text-ink-soft shrink-0 text-xs">
                                                    {item.continues
                                                        ? 'until '
                                                        : 'to '}
                                                    {shortDate(item.until)}
                                                </span>
                                            )}
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    ))}
                </div>
            )}
        </section>
    );
}

/* ---------------- Request pipeline ---------------- */

function PipelinePanel({
    period,
    periods,
    pipeline,
}: {
    period: PmDashboardProps['period'];
    periods: PmDashboardProps['periods'];
    pipeline?: Pipeline;
}) {
    const [loading, setLoading] = useState(false);

    const visit = (type: PeriodType, value: string) =>
        router.get(
            DASHBOARD_URL,
            { period_type: type, period: value },
            {
                only: ['period', 'pipeline'],
                preserveState: true,
                preserveScroll: true,
                replace: true,
                onStart: () => setLoading(true),
                onFinish: () => setLoading(false),
            },
        );

    return (
        <section className={card}>
            <PanelTitle
                title="Request pipeline"
                aside={
                    <PeriodSwitch
                        types={PERIOD_TYPES}
                        type={period.type}
                        value={period.value}
                        options={periods}
                        onChange={visit}
                        selectId="pipeline-period"
                        compact
                    />
                }
            />
            <Deferred data="pipeline" fallback={<RowsSkeleton rows={4} />}>
                {() => (
                    <div
                        className={cx(
                            'transition-opacity',
                            loading && 'opacity-60',
                        )}
                        aria-busy={loading}
                    >
                        <Funnel pipeline={pipeline!} />
                        <Statement>{pipeline!.statement}</Statement>
                    </div>
                )}
            </Deferred>
        </section>
    );
}

function Funnel({ pipeline }: { pipeline: Pipeline }) {
    const steps = [
        { label: 'Requests received', value: pipeline.received },
        { label: 'Approved', value: pipeline.approved },
        { label: 'Booked (fee paid)', value: pipeline.booked },
        { label: 'Contract verified', value: pipeline.contracted },
    ];
    const max = Math.max(1, pipeline.received);

    return (
        <ul
            className="space-y-2.5"
            aria-label={`Request pipeline for ${pipeline.label}`}
        >
            {steps.map((s) => (
                <li
                    key={s.label}
                    className="grid grid-cols-[124px_minmax(0,1fr)_32px] items-center gap-3 text-sm"
                >
                    <span className="text-ink-soft">{s.label}</span>
                    <span className="h-2.5 overflow-hidden rounded-full bg-black/[0.06]">
                        <span
                            className="bg-gold block h-full rounded-full"
                            style={{ width: `${(s.value / max) * 100}%` }}
                        />
                    </span>
                    <span className="text-ink text-right font-semibold tabular-nums">
                        {s.value}
                    </span>
                </li>
            ))}
        </ul>
    );
}

/* ---------------- Unpaid bills ---------------- */

function UnpaidBillsPanel({ bills }: { bills: UnpaidBills }) {
    const more = bills.count - bills.shown.length;

    return (
        <section className={card}>
            <PanelTitle
                title="Unpaid bills"
                aside={
                    bills.count > 0
                        ? `${peso(bills.total)} · ${bills.count} ${bills.count === 1 ? 'bill' : 'bills'}`
                        : undefined
                }
            />
            {bills.count === 0 ? (
                <Empty text="Every issued bill is paid." />
            ) : (
                <>
                    <ul className="divide-y divide-black/10 border-t border-black/10">
                        {bills.shown.map((b) => (
                            <li key={b.id}>
                                <Link
                                    href={`/project-manager/billing-payments/bills/${b.id}`}
                                    className="flex items-center gap-3 py-2.5 text-sm hover:bg-black/[0.02]"
                                >
                                    <span className="min-w-0 flex-1">
                                        <span className="block truncate">
                                            <span className="text-ink font-semibold">
                                                {b.code}
                                            </span>
                                            <span className="text-ink-soft">
                                                {' '}
                                                · {b.type}
                                            </span>
                                        </span>
                                        <span className="block truncate text-xs">
                                            <span
                                                className={
                                                    b.daysLate > 0
                                                        ? 'font-semibold text-red-600'
                                                        : 'text-ink-soft'
                                                }
                                            >
                                                {b.daysLate > 0
                                                    ? `Overdue ${b.daysLate} ${b.daysLate === 1 ? 'day' : 'days'}`
                                                    : b.dueDate
                                                      ? `Due ${shortDate(b.dueDate)}`
                                                      : 'No due date'}
                                            </span>
                                            {b.note && (
                                                <span className="text-ink-soft">
                                                    {' '}
                                                    · {b.note}
                                                </span>
                                            )}
                                        </span>
                                    </span>
                                    <span className="text-ink shrink-0 text-right font-semibold tabular-nums">
                                        {peso(b.amount)}
                                    </span>
                                </Link>
                            </li>
                        ))}
                    </ul>
                    <div className="text-ink-soft mt-3 flex flex-wrap items-center justify-between gap-2 text-xs">
                        <span>{more > 0 ? `+${more} more` : ''}</span>
                        <Link
                            href="/project-manager/billing-payments"
                            className={linkClass}
                        >
                            Billing & Payments <ArrowRight className="size-4" />
                        </Link>
                    </div>
                </>
            )}
        </section>
    );
}

/* ---------------- Coming deadlines ---------------- */

function DeadlinesPanel({ items }: { items: Deadline[] }) {
    return (
        <section className={card}>
            <PanelTitle title="Coming deadlines" aside="Next 7 days" />
            {items.length === 0 ? (
                <Empty text="No deadlines in the next 7 days." />
            ) : (
                <ul className="divide-y divide-black/10 border-t border-black/10">
                    {items.map((d) => (
                        <li key={`${d.kind}-${d.projectId}`}>
                            <Link
                                href={PROJECT_URL(d.projectId)}
                                className="flex items-center gap-3 py-2.5 text-sm hover:bg-black/[0.02]"
                            >
                                <span className="min-w-0 flex-1">
                                    <span className="block truncate">
                                        <span className="text-ink font-semibold">
                                            {d.kind}
                                        </span>
                                        <span className="text-ink-soft">
                                            {' '}
                                            · {d.title}
                                        </span>
                                    </span>
                                    <span className="block truncate text-xs">
                                        <span
                                            className={
                                                d.overdue
                                                    ? 'font-semibold text-red-600'
                                                    : 'text-ink-soft'
                                            }
                                        >
                                            {d.overdue
                                                ? `Past due · ${shortDate(d.date)}`
                                                : shortDate(d.date)}
                                        </span>
                                        {d.who && (
                                            <span className="text-ink-soft">
                                                {' '}
                                                · {d.who}
                                            </span>
                                        )}
                                    </span>
                                </span>
                                <ChevronRight
                                    className="text-ink-soft size-4 shrink-0"
                                    aria-hidden="true"
                                />
                            </Link>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}

/* ---------------- Ongoing projects ---------------- */

function OngoingPanel({ ongoing }: { ongoing: Ongoing }) {
    return (
        <section className={card}>
            <PanelTitle
                title={
                    <>
                        Ongoing projects{' '}
                        <span className="text-ink-soft font-normal">
                            · {ongoing.total}
                        </span>
                    </>
                }
                aside={
                    <Link
                        href="/project-manager/projects"
                        className={linkClass}
                    >
                        Projects <ArrowRight className="size-4" />
                    </Link>
                }
            />
            {ongoing.total > 0 && (
                <>
                    <div
                        className="flex h-3.5 gap-0.5 overflow-hidden rounded-full"
                        role="img"
                        aria-label={ongoing.stages
                            .map((s) => `${s.label} ${s.count}`)
                            .join(', ')}
                    >
                        {ongoing.stages.map(
                            (s, i) =>
                                s.count > 0 && (
                                    <span
                                        key={s.label}
                                        title={`${s.label}: ${s.count}`}
                                        style={{
                                            flex: s.count,
                                            background:
                                                STAGE_COLORS[
                                                    i % STAGE_COLORS.length
                                                ],
                                        }}
                                    />
                                ),
                        )}
                    </div>
                    <ul className="text-ink-soft mt-3 flex flex-wrap gap-x-5 gap-y-1.5 text-xs">
                        {ongoing.stages.map((s, i) => (
                            <li
                                key={s.label}
                                className="flex items-center gap-1.5"
                            >
                                <span
                                    className="size-2.5 rounded-sm"
                                    style={{
                                        background:
                                            STAGE_COLORS[
                                                i % STAGE_COLORS.length
                                            ],
                                    }}
                                />
                                {s.label}{' '}
                                <span className="text-ink font-semibold">
                                    {s.count}
                                </span>
                            </li>
                        ))}
                    </ul>
                </>
            )}
            <Statement>{ongoing.statement}</Statement>
        </section>
    );
}

/* ---------------- Parts ---------------- */

function Empty({ text, icon }: { text: string; icon?: ReactNode }) {
    return (
        <div className="text-ink-soft flex flex-col items-center justify-center gap-2 py-8 text-center">
            {icon}
            <p className="text-sm">{text}</p>
        </div>
    );
}

function RowsSkeleton({ rows }: { rows: number }) {
    return (
        <div className="space-y-3" aria-busy="true">
            {Array.from({ length: rows }, (_, i) => (
                <Skeleton key={i} className="h-4 w-full" />
            ))}
        </div>
    );
}

function ListSkeleton({ rows }: { rows: number }) {
    return (
        <div className={card} aria-busy="true" aria-label="Loading">
            <Skeleton className="h-5 w-28" />
            <div className="mt-5">
                <RowsSkeleton rows={rows} />
            </div>
        </div>
    );
}

function OverviewSkeleton() {
    return (
        <>
            <div className="grid grid-cols-1 gap-5 md:gap-6 lg:grid-cols-2">
                <ListSkeleton rows={4} />
                <ListSkeleton rows={3} />
            </div>
            <ListSkeleton rows={2} />
        </>
    );
}
