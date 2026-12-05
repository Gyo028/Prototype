import { Link } from '@inertiajs/react';
import { FolderOpen, Info } from 'lucide-react';
import { useMemo, useState } from 'react';
import { ListCard, ListEmpty, ListPager, ListTable, ListToolbar, UnpaidLine, pageSlice } from '@/components/customer/list-parts';
import { formatDay, statusText } from '@/components/customer/project-types';
import { PageHeader, Panel, Pill, cx } from '@/components/dashboard/ui';
import type { PillTone } from '@/components/dashboard/ui';
import type { NextAction, ProjectListItem } from '@/components/customer/project-types';

/*
 * Customer > My Projects.
 * Every request the customer submitted. Approved requests have a project and
 * open its progress page. Pending and rejected requests are listed too, and
 * open what was submitted.
 *
 * Order: newest submitted first. Rows never move: a project that needs the
 * customer is marked where it is (a gold "!" by the code and the action in
 * gold under the title), and the "Action needed" chip lists only those.
 * The dashboard's Action needed panel is where actions get noticed.
 *
 * Columns: Code · Project (title, and what's next) · Schedule · Status (and
 * when it was sent). Status pills are grey while a project is in progress, so
 * gold only means "your turn". Closed projects (completed, cancelled, not
 * approved) stay in the same order as the rest; "Closed" in the Filter menu
 * lists only them.
 *
 * What's next comes from nextActions, which loads just after the page; until
 * then the line under the title is a placeholder of the same height.
 */

/** Requests and projects per page. */
const PAGE_SIZE = 10;

type Filter = 'all' | 'action' | 'active' | 'pending' | 'closed';

const FILTERS: { value: Filter; label: string }[] = [
    { value: 'all', label: 'All' },
    { value: 'action', label: 'Action needed' },
    { value: 'active', label: 'In progress' },
    { value: 'pending', label: 'Pending review' },
    { value: 'closed', label: 'Closed' },
];

const needsAction = (item: ProjectListItem) => !!item.nextAction?.actionNeeded;

const groupOf = (item: ProjectListItem): Exclude<Filter, 'all' | 'action'> => {
    if (!item.status) return item.requestStatus === 'rejected' ? 'closed' : 'pending';
    return item.status.terminal ? 'closed' : 'active';
};

const inFilter = (item: ProjectListItem, f: Filter) => f === 'all' || (f === 'action' ? needsAction(item) : groupOf(item) === f);

/** Approved: the project's progress page. Pending or not approved: what was submitted. */
const hrefOf = (item: ProjectListItem) => (item.projectId ? `/customer/projects/${item.projectId}` : `/customer/requests/${item.requestId}`);

const codeOf = (item: ProjectListItem) => item.projectCode ?? item.requestCode;

/** Newest submitted first; the same day by the newer request first. */
const bySubmitted = (a: ProjectListItem, b: ProjectListItem) => b.requestDate.localeCompare(a.requestDate) || b.requestId - a.requestId;

/**
 * The list's own pill colours: grey while in progress (gold is kept for "your turn"),
 * yellow while waiting for review or on hold, green when completed, red when it ended.
 */
function listTone(item: ProjectListItem): PillTone {
    if (!item.status) return item.requestStatus === 'rejected' ? 'red' : 'yellow';
    if (item.status.name === 'Completed') return 'green';
    if (item.status.name === 'Cancelled') return 'red';
    if (item.status.onHold) return 'yellow';
    return 'gray';
}

/** "Sent Nov 28", or "Sent Nov 28, 2025" for an earlier year. */
function sentOn(date: string) {
    const [y, m, d] = date.split('-').map(Number);
    const when = new Date(y, m - 1, d);
    const thisYear = y === new Date().getFullYear();
    return `Sent ${when.toLocaleDateString('en-US', thisYear ? { month: 'short', day: 'numeric' } : { month: 'short', day: 'numeric', year: 'numeric' })}`;
}

type Props = {
    // Without nextAction: it comes separately (nextActions).
    items: Omit<ProjectListItem, 'nextAction'>[];
    profileMissing: boolean;
    /** { requestId: nextAction }: deferred, so the table shows first and the action lines fill in after. */
    nextActions?: Record<number, NextAction | null>;
};

export default function MyProjects({ items: rows, profileMissing, nextActions }: Props) {
    // Each row with its next action, once the deferred data has arrived (null until then).
    const items = useMemo(
        () => rows.map((i) => ({ ...i, nextAction: nextActions?.[i.requestId] ?? null })).sort(bySubmitted),
        [rows, nextActions],
    );
    const actionsLoaded = nextActions !== undefined;

    const [filter, setFilter] = useState<Filter>('all');
    const [query, setQuery] = useState('');
    const [page, setPage] = useState(1);

    // A new filter or search starts again from the first page.
    const changeFilter = (f: Filter) => {
        setFilter(f);
        setPage(1);
    };
    const changeQuery = (q: string) => {
        setQuery(q);
        setPage(1);
    };

    const q = query.trim().toLowerCase();
    const shown = useMemo(
        () => items.filter((i) => inFilter(i, filter) && (!q || [i.title, i.venue, i.requestCode, i.projectCode ?? ''].some((v) => v.toLowerCase().includes(q)))),
        [items, filter, q],
    );

    const count = (f: Filter) => items.filter((i) => inFilter(i, f)).length;
    const actionCount = count('action');

    const { current, visible } = pageSlice(shown, page, PAGE_SIZE);

    const chip = (active: boolean) =>
        cx(
            'inline-flex h-8 items-center gap-1.5 rounded-full border px-3 text-sm font-bold whitespace-nowrap transition',
            active ? 'border-ink bg-ink text-white' : 'border-black/15 bg-white text-ink hover:border-gold',
        );

    const chips = (
        <div className="flex flex-wrap items-center gap-2" role="group" aria-label="Quick filters">
            <button type="button" className={chip(filter === 'all')} aria-pressed={filter === 'all'} onClick={() => changeFilter('all')}>
                All <span className={filter === 'all' ? 'text-white/70' : 'text-ink-soft'}>· {items.length}</span>
            </button>
            <button type="button" className={chip(filter === 'action')} aria-pressed={filter === 'action'} onClick={() => changeFilter('action')}>
                Action needed
                {!actionsLoaded ? (
                    <span aria-hidden className="h-4 w-5 animate-pulse rounded-full bg-black/10" />
                ) : (
                    <span
                        className={cx(
                            'min-w-5 rounded-full px-1.5 text-center text-xs leading-5',
                            actionCount > 0 ? 'bg-gold text-white' : filter === 'action' ? 'bg-white/20 text-white' : 'bg-black/5 text-ink-soft',
                        )}
                    >
                        {actionCount}
                    </span>
                )}
            </button>
        </div>
    );

    return (
        <div className="mx-auto w-full max-w-[1150px]">
            <PageHeader
                title="My Projects"
                description="Your service requests and the projects they became. Open one to see its progress or what you submitted."
            />

            {profileMissing && (
                <div className="mb-4 flex items-start gap-2 rounded-lg border border-yellow-300 bg-yellow-50 p-3 text-sm text-yellow-900">
                    <Info className="mt-0.5 size-4 shrink-0" />
                    Your customer profile is not set up yet, so there are no projects to show.
                </div>
            )}

            {/* p-0! wins over the card's own p-6, so the table reaches the card's edges. */}
            <Panel className="overflow-hidden p-0!">
                <ListToolbar
                    filters={FILTERS}
                    value={filter}
                    onChange={changeFilter}
                    count={count}
                    label="Filter projects"
                    query={query}
                    onQuery={changeQuery}
                    allLabel="All projects"
                    placeholder="Search title, venue or code"
                    leading={chips}
                />

                {shown.length === 0 ? (
                    <ListEmpty icon={<FolderOpen className="size-8" />}>
                        {items.length === 0 ? (
                            <>
                                No projects yet.{' '}
                                <Link href="/customer/new-request" className="font-bold text-gold-dark hover:underline">
                                    Submit a service request
                                </Link>{' '}
                                to get started.
                            </>
                        ) : filter === 'action' && actionsLoaded ? (
                            "You're all caught up. Nothing needs you right now."
                        ) : (
                            'No projects match this filter or search.'
                        )}
                    </ListEmpty>
                ) : (
                    <ListTable
                        rows={visible}
                        rowKey={(i) => i.requestId}
                        href={hrefOf}
                        columns={[
                            { header: 'Code', cell: (i) => <Code item={i} />, className: 'whitespace-nowrap font-semibold text-ink-soft' },
                            {
                                header: 'Project',
                                cell: (i) => (
                                    <>
                                        <span className="block font-bold text-ink">{i.title}</span>
                                        <NextLine item={i} loaded={actionsLoaded} />
                                    </>
                                ),
                            },
                            { header: 'Schedule', cell: (i) => formatDay(i), className: 'whitespace-nowrap text-ink' },
                            {
                                header: 'Status',
                                cell: (i) => (
                                    <>
                                        <Pill tone={listTone(i)} className="whitespace-nowrap">
                                            {statusText(i)}
                                        </Pill>
                                        <UnpaidLine amount={i.unpaid} />
                                        <span className="mt-1 block text-xs whitespace-nowrap text-ink-soft">{sentOn(i.requestDate)}</span>
                                    </>
                                ),
                            },
                        ]}
                        card={(i) => (
                            <ListCard
                                top={<Code item={i} small />}
                                tag={
                                    <span className="flex flex-col items-end">
                                        <Pill tone={listTone(i)} className="whitespace-nowrap">
                                            {statusText(i)}
                                        </Pill>
                                        <UnpaidLine amount={i.unpaid} />
                                    </span>
                                }
                                title={i.title}
                                bottom={
                                    <>
                                        <NextLine item={i} loaded={actionsLoaded} />
                                        <span className="mt-0.5 block text-xs">
                                            {formatDay(i)} · {sentOn(i.requestDate).toLowerCase()}
                                        </span>
                                    </>
                                }
                            />
                        )}
                    />
                )}

                <ListPager page={current} pageSize={PAGE_SIZE} total={shown.length} onPage={setPage} />
            </Panel>
        </div>
    );
}

/** The code, with a gold "!" when the project needs the customer (a blank of the same width otherwise, so codes line up). */
function Code({ item, small = false }: { item: ProjectListItem; small?: boolean }) {
    const need = needsAction(item);

    return (
        <span className="inline-flex items-center gap-2">
            <span
                aria-hidden={!need}
                title={need ? 'Action needed' : undefined}
                className={cx(
                    'inline-flex shrink-0 items-center justify-center rounded-full font-bold',
                    small ? 'size-4 text-[10px]' : 'size-5 text-xs',
                    need ? 'bg-gold text-white' : 'invisible',
                )}
            >
                !<span className="sr-only">Action needed:</span>
            </span>
            {codeOf(item)}
        </span>
    );
}

/** Under the title: the action in gold when it's the customer's turn, otherwise where the project stands in grey. */
function NextLine({ item, loaded }: { item: ProjectListItem; loaded: boolean }) {
    // Closed projects have nothing next.
    if (groupOf(item) === 'closed') return null;

    if (!loaded) return <span aria-hidden className="mt-1 block h-3.5 w-40 max-w-full animate-pulse rounded bg-black/5" />;

    const next = item.nextAction;
    if (!next) return null;

    // "Nothing needed from you" says nothing about where it stands: show the detail ("We're making the pieces…") instead.
    const text = !next.actionNeeded && next.title === 'Nothing needed from you' ? next.detail : next.title;

    return (
        <span className={cx('mt-0.5 line-clamp-1 block text-xs', next.actionNeeded ? 'font-bold text-gold-dark' : 'text-ink-soft')} title={text}>
            {text}
        </span>
    );
}
