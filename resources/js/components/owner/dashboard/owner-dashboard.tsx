import { Deferred, Link, router } from '@inertiajs/react';
import { ArrowDownRight, ArrowRight, ArrowUpRight, Star } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import {
    overviewCard as card,
    PanelTitle,
    PeriodSwitch,
    Statement,
} from '@/components/dashboard/overview';
import { cx } from '@/components/dashboard/ui';
import { Skeleton } from '@/components/ui/skeleton';
import { CashFlowChart, Donut, Meter, StageBars } from './charts';
import { DASHBOARD_URL, peso } from './types';
import type {
    Feedback,
    Finances,
    Period,
    PeriodOption,
    PeriodType,
    ProjectStages,
} from './types';

/*
 * Owner > Dashboard.
 *
 *   header: greeting, the period shown, and the period picker (Month / Quarter / Year)
 *   tiles:  cash in · cash out · net cash flow · ongoing projects
 *   cash flow (line chart, the 6 months up to the period, or the year's 12 months)
 *   cost summary (donut) | cash in by bill type (donut)
 *   collection rate (meter) | projects by stage (bars, where projects stand today)
 *
 * Each panel ends with a statement written on the server from the same figures as its
 * chart. The figures load just after the page (deferred); changing the period reloads
 * only the period and the figures.
 */

export type DashboardProps = {
    name: string;
    period: Period;
    periods: Record<PeriodType, PeriodOption[]>;
    finances?: Finances;
    projectStages?: ProjectStages;
    feedback?: Feedback;
};

const PERIOD_TYPES: { value: PeriodType; label: string }[] = [
    { value: 'month', label: 'Month' },
    { value: 'quarter', label: 'Quarter' },
    { value: 'year', label: 'Year' },
];

function greeting() {
    const hour = new Date().getHours();

    return hour < 12
        ? 'Good morning'
        : hour < 18
          ? 'Good afternoon'
          : 'Good evening';
}

export default function OwnerDashboard({
    name,
    period,
    periods,
    finances,
    projectStages,
    feedback,
}: DashboardProps) {
    const [loading, setLoading] = useState(false);

    return (
        <div className="mx-auto w-full max-w-[1150px] space-y-5 md:space-y-6">
            <header className="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <h1 className="text-ink text-2xl font-bold md:text-3xl">
                        {greeting()}, {name}
                    </h1>
                    <p className="text-ink-soft mt-1 text-sm md:text-base">
                        Business overview for {period.label}
                    </p>
                </div>
                <PeriodPicker
                    period={period}
                    periods={periods}
                    onLoading={setLoading}
                />
            </header>

            <Deferred
                data={['finances', 'projectStages']}
                fallback={<DashboardSkeleton />}
            >
                {() => (
                    <div
                        className={cx(
                            'space-y-5 transition-opacity md:space-y-6',
                            loading && 'opacity-60',
                        )}
                        aria-busy={loading}
                    >
                        <Tiles finances={finances!} projects={projectStages!} />

                        <section className={card}>
                            <PanelTitle
                                title="Cash flow"
                                aside={trendRange(finances!)}
                            />
                            <CashFlowChart months={finances!.trend.months} />
                            <Statement>
                                {finances!.statements.cashFlow}
                            </Statement>
                        </section>

                        <div className="grid grid-cols-1 gap-5 md:gap-6 lg:grid-cols-2">
                            <section className={card}>
                                <PanelTitle
                                    title="Cost summary"
                                    aside={`${peso(finances!.costs.total)} total`}
                                />
                                <Donut
                                    items={finances!.costs.categories}
                                    total={finances!.costs.total}
                                    centerLabel="Costs"
                                    emptyText="No expenses for this period."
                                />
                                {finances!.costs.topProjects.length > 0 && (
                                    <div className="mt-5">
                                        <p className="text-ink-soft mb-1 text-xs font-bold">
                                            Highest-cost projects
                                        </p>
                                        <ul className="divide-y divide-black/10 text-sm">
                                            {finances!.costs.topProjects.map(
                                                (p) => (
                                                    <li
                                                        key={p.code}
                                                        className="flex items-center justify-between gap-3 py-2"
                                                    >
                                                        <span className="min-w-0 truncate">
                                                            <span className="text-ink font-semibold">
                                                                {p.code}
                                                            </span>
                                                            <span className="text-ink-soft">
                                                                {' '}
                                                                · {p.title}
                                                            </span>
                                                        </span>
                                                        <span className="text-ink shrink-0 font-semibold tabular-nums">
                                                            {peso(p.total)}
                                                        </span>
                                                    </li>
                                                ),
                                            )}
                                        </ul>
                                    </div>
                                )}
                                <Statement>
                                    {finances!.statements.costs}
                                </Statement>
                            </section>

                            <section className={card}>
                                <PanelTitle
                                    title="Cash in by bill type"
                                    aside={`${peso(finances!.summary.cashIn)} total`}
                                />
                                <Donut
                                    items={finances!.cashInByBill}
                                    total={finances!.summary.cashIn}
                                    centerLabel="Cash in"
                                    emptyText="No payments for this period."
                                />
                                <Statement>
                                    {finances!.statements.cashIn}
                                </Statement>
                            </section>
                        </div>

                        <div className="grid grid-cols-1 gap-5 md:gap-6 lg:grid-cols-2">
                            <section className={card}>
                                <PanelTitle
                                    title="Collection rate"
                                    aside={`Bills issued in ${finances!.label}`}
                                />
                                <p className="text-ink-soft mb-3 text-sm">
                                    <span className="text-ink mr-1.5 text-2xl font-bold">
                                        {finances!.collection.rate}%
                                    </span>
                                    of {peso(finances!.collection.billed)}{' '}
                                    collected
                                </p>
                                <Meter
                                    rate={finances!.collection.rate}
                                    collected={finances!.collection.collected}
                                    unpaid={finances!.collection.unpaid}
                                />
                                <Statement>
                                    {finances!.statements.collection}
                                </Statement>
                            </section>

                            <section className={card}>
                                <PanelTitle
                                    title="Projects by stage"
                                    aside={
                                        <Link
                                            href="/owner/projects"
                                            className="text-gold-dark inline-flex items-center gap-1 text-sm font-bold hover:underline"
                                        >
                                            View projects{' '}
                                            <ArrowRight className="size-4" />
                                        </Link>
                                    }
                                />
                                <StageBars stages={projectStages!.stages} />
                                <Statement>
                                    {projectStages!.statement}
                                </Statement>
                            </section>
                        </div>
                    </div>
                )}
            </Deferred>

            <Deferred
                data="feedback"
                fallback={
                    <div className={card}>
                        <Skeleton className="h-5 w-40" />
                        <Skeleton className="mt-5 h-24 w-full" />
                    </div>
                }
            >
                {() => <FeedbackPanel feedback={feedback!} />}
            </Deferred>
        </div>
    );
}

/* ---------------- Customer feedback ---------------- */

function StarRow({
    rating,
    size = 'size-3.5',
}: {
    rating: number;
    size?: string;
}) {
    return (
        <span
            className="inline-flex gap-0.5"
            role="img"
            aria-label={`${rating} out of 5 stars`}
        >
            {[1, 2, 3, 4, 5].map((n) => (
                <Star
                    key={n}
                    className={cx(
                        size,
                        n <= Math.round(rating)
                            ? 'fill-gold text-gold'
                            : 'fill-black/10 text-black/10',
                    )}
                    aria-hidden="true"
                />
            ))}
        </span>
    );
}

/** All reviews so far (not the picked period): average, 1–5 breakdown and the two latest. */
function FeedbackPanel({ feedback }: { feedback: Feedback }) {
    const max = Math.max(1, ...feedback.breakdown.map((b) => b.count));

    return (
        <section className={card}>
            <PanelTitle title="Customer feedback" aside="All reviews" />
            {feedback.count > 0 && (
                <div className="grid grid-cols-1 gap-6 md:grid-cols-[minmax(0,1fr)_minmax(0,1.4fr)]">
                    <div className="flex items-center gap-5">
                        <div className="shrink-0 text-center">
                            <p className="text-ink text-4xl font-bold tabular-nums">
                                {feedback.average}
                            </p>
                            <StarRow
                                rating={feedback.average ?? 0}
                                size="size-4"
                            />
                            <p className="text-ink-soft mt-1 text-xs">
                                {feedback.count}{' '}
                                {feedback.count === 1 ? 'review' : 'reviews'}
                            </p>
                        </div>
                        <ul
                            className="min-w-0 flex-1 space-y-1.5"
                            aria-label="Reviews by star rating"
                        >
                            {feedback.breakdown.map((b) => (
                                <li
                                    key={b.stars}
                                    className="text-ink-soft grid grid-cols-[14px_minmax(0,1fr)_24px] items-center gap-2 text-xs"
                                >
                                    <span>{b.stars}</span>
                                    <span className="h-2 overflow-hidden rounded-full bg-black/[0.06]">
                                        <span
                                            className="bg-gold block h-full rounded-full"
                                            style={{
                                                width: `${(b.count / max) * 100}%`,
                                            }}
                                        />
                                    </span>
                                    <span className="text-ink text-right font-semibold tabular-nums">
                                        {b.count}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </div>
                    <ul className="divide-y divide-black/10 border-t border-black/10 md:border-t-0">
                        {feedback.latest.map((r) => (
                            <li key={r.projectId} className="py-2.5 first:pt-0">
                                <div className="flex flex-wrap items-center gap-x-2 text-sm">
                                    <Link
                                        href={`/owner/projects/${r.projectId}`}
                                        className="text-ink font-semibold hover:underline"
                                    >
                                        {r.title}
                                    </Link>
                                    <StarRow rating={r.rating} />
                                </div>
                                <p className="text-ink-soft mt-0.5 line-clamp-2 text-sm">
                                    {r.text
                                        ? `“${r.text}”`
                                        : 'No written review'}
                                </p>
                            </li>
                        ))}
                    </ul>
                </div>
            )}
            <Statement>{feedback.statement}</Statement>
        </section>
    );
}

/* ---------------- Period picker ---------------- */

function PeriodPicker({
    period,
    periods,
    onLoading,
}: {
    period: Period;
    periods: Record<PeriodType, PeriodOption[]>;
    onLoading: (v: boolean) => void;
}) {
    const visit = (type: PeriodType, value: string) =>
        router.get(
            DASHBOARD_URL,
            { period_type: type, period: value },
            {
                only: ['period', 'finances'],
                preserveState: true,
                preserveScroll: true,
                replace: true,
                onStart: () => onLoading(true),
                onFinish: () => onLoading(false),
            },
        );

    return (
        <PeriodSwitch
            types={PERIOD_TYPES}
            type={period.type}
            value={period.value}
            options={periods}
            onChange={visit}
            selectId="dashboard-period"
        />
    );
}

/* ---------------- Tiles ---------------- */

function Tiles({
    finances,
    projects,
}: {
    finances: Finances;
    projects: ProjectStages;
}) {
    const { summary, previousLabel } = finances;

    return (
        <div className="grid grid-cols-2 gap-3 md:gap-4 lg:grid-cols-4">
            <Tile
                label="Cash in"
                value={peso(summary.cashIn)}
                note={
                    <Change
                        value={summary.cashInChange}
                        against={previousLabel}
                        good="up"
                    />
                }
            />
            <Tile
                label="Cash out"
                value={peso(summary.cashOut)}
                note={
                    <Change
                        value={summary.cashOutChange}
                        against={previousLabel}
                        good="down"
                    />
                }
            />
            <Tile
                label="Net cash flow"
                value={peso(summary.net)}
                valueClass={
                    summary.net > 0
                        ? 'text-green-700'
                        : summary.net < 0
                          ? 'text-red-600'
                          : undefined
                }
                note="Cash in − cash out"
            />
            <Tile
                label="Ongoing projects"
                value={String(projects.ongoing)}
                note={`${projects.completed} completed`}
            />
        </div>
    );
}

function Tile({
    label,
    value,
    note,
    valueClass,
}: {
    label: string;
    value: string;
    note: ReactNode;
    valueClass?: string;
}) {
    return (
        <div className="bg-cream/70 ring-gold-light/60 min-w-0 rounded-xl p-4 ring-1">
            <p className="text-ink-soft text-xs font-semibold">{label}</p>
            <p
                className={cx(
                    'mt-1 truncate text-xl font-bold tabular-nums text-ink md:text-2xl',
                    valueClass,
                )}
            >
                {value}
            </p>
            <p className="text-ink-soft mt-1 text-xs">{note}</p>
        </div>
    );
}

/** "▲ 16% vs November 2026". Green when the change is the good direction for that figure. */
function Change({
    value,
    against,
    good,
}: {
    value: number | null;
    against: string;
    good: 'up' | 'down';
}) {
    if (value === null) return <>No figures for {against}</>;
    if (value === 0) return <>Same as {against}</>;

    const up = value > 0;
    const Icon = up ? ArrowUpRight : ArrowDownRight;
    const positive = up === (good === 'up');

    return (
        <span className="inline-flex items-center gap-1">
            <span
                className={cx(
                    'inline-flex items-center font-semibold',
                    positive ? 'text-green-700' : 'text-red-600',
                )}
            >
                <Icon className="size-3.5" aria-hidden="true" />
                {Math.abs(value)}%
            </span>
            <span>vs {against}</span>
        </span>
    );
}

/* ---------------- Parts ---------------- */

/** "Jul – Dec 2026", or "Jan – Dec 2026" for a year. */
function trendRange(finances: Finances) {
    const months = finances.trend.months;
    if (months.length === 0) return '';
    const first = months[0].fullLabel.split(' ');
    const last = months[months.length - 1].fullLabel.split(' ');

    return first[1] === last[1]
        ? `${months[0].label} – ${months[months.length - 1].label} ${last[1]}`
        : `${months[0].label} ${first[1]} – ${months[months.length - 1].label} ${last[1]}`;
}

/** Grey placeholders shaped like the tiles and panels, while the figures load. */
function DashboardSkeleton() {
    return (
        <div
            className="space-y-5 md:space-y-6"
            aria-busy="true"
            aria-label="Loading the dashboard"
        >
            <div className="grid grid-cols-2 gap-3 md:gap-4 lg:grid-cols-4">
                {[0, 1, 2, 3].map((i) => (
                    <div
                        key={i}
                        className="bg-cream/70 ring-gold-light/60 space-y-2 rounded-xl p-4 ring-1"
                    >
                        <Skeleton className="h-3 w-20" />
                        <Skeleton className="h-7 w-28" />
                        <Skeleton className="h-3 w-24" />
                    </div>
                ))}
            </div>
            <div className={card}>
                <Skeleton className="h-5 w-28" />
                <Skeleton className="mt-5 h-52 w-full" />
            </div>
            <div className="grid grid-cols-1 gap-5 md:gap-6 lg:grid-cols-2">
                {[0, 1].map((i) => (
                    <div key={i} className={card}>
                        <Skeleton className="h-5 w-36" />
                        <div className="mt-5 flex items-center gap-5">
                            <Skeleton className="size-36 shrink-0 rounded-full" />
                            <div className="flex-1 space-y-3">
                                <Skeleton className="h-4 w-full" />
                                <Skeleton className="h-4 w-5/6" />
                                <Skeleton className="h-4 w-4/6" />
                            </div>
                        </div>
                    </div>
                ))}
            </div>
        </div>
    );
}
