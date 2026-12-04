import { FolderOpen, Info } from 'lucide-react';
import { useMemo, useState } from 'react';
import { ListCard, ListEmpty, ListPager, ListTable, ListToolbar, pageSlice } from '@/components/customer/list-parts';
import { PageHeader, Panel, Pill, cx } from '@/components/dashboard/ui';
import type { PillTone } from '@/components/dashboard/ui';

/*
 * Design Specialist > Assigned Projects, built like the customer's My Projects
 * Same list pieces, quick chips on the left, search with the Filter button on its right.
 *
 * Columns: Code · Project (title, and what's next) · Customer (full name) · Deadline
 * (the design deadline; "Not set" until the Project Manager sets it) · Design status
 * (and when it was assigned, or approved).
 *
 * A gold "!" by the code and the gold line under the title mean it's the Design
 * Specialist's turn: a newly assigned project, or a proposal returned for revision.
 * Pills are grey while waiting on a reviewer, yellow for a revision, green when
 * approved, red when the project ended. Approved projects stay listed under "Closed".
 */

const PAGE_SIZE = 10;

export type DesignGroup = 'need' | 'review' | 'closed';

export type AssignedProject = {
    projectId: number;
    projectCode: string;
    title: string;
    customer: string;
    /** YYYY-MM-DD, or null until the Project Manager sets it. */
    deadline: string | null;
    assignedAt: string | null;
    design: {
        key: 'to_design' | 'revision' | 'pm_review' | 'owner_review' | 'customer_review' | 'approved' | 'cancelled';
        label: string;
        group: DesignGroup;
        next: string | null;
        needsAction: boolean;
        closedAt: string | null;
    };
};

type Filter = 'all' | DesignGroup;

const FILTERS: { value: Filter; label: string }[] = [
    { value: 'all', label: 'All' },
    { value: 'need', label: 'Needs you' },
    { value: 'review', label: 'In review' },
    { value: 'closed', label: 'Closed' },
];

const inFilter = (i: AssignedProject, f: Filter) => f === 'all' || i.design.group === f;

const hrefOf = (i: AssignedProject) => `/design-specialist/projects/${i.projectId}`;

/** The design status pill's colour (also used on the project page). */
export function designTone(design: AssignedProject['design']): PillTone {
    switch (design.key) {
        case 'revision':
            return 'yellow';
        case 'approved':
            return 'green';
        case 'cancelled':
            return 'red';
        default:
            return 'gray';
    }
}

/** "Dec 4", or "Dec 4, 2025" for another year. */
function shortDate(date: string) {
    const [y, m, d] = date.split('-').map(Number);
    const when = new Date(y, m - 1, d);
    const thisYear = y === new Date().getFullYear();
    return when.toLocaleDateString('en-US', thisYear ? { month: 'short', day: 'numeric' } : { month: 'short', day: 'numeric', year: 'numeric' });
}

/** "Jan 18, 2027" */
function fullDate(date: string) {
    const [y, m, d] = date.split('-').map(Number);
    return new Date(y, m - 1, d).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
}

/** Under the pill: when it was approved (closed) or assigned. */
function sinceLine(i: AssignedProject) {
    if (i.design.group === 'closed' && i.design.closedAt) {
        return `${i.design.key === 'approved' ? 'Approved' : 'Closed'} ${shortDate(i.design.closedAt)}`;
    }
    return i.assignedAt ? `Assigned ${shortDate(i.assignedAt)}` : null;
}

function Deadline({ item }: { item: AssignedProject }) {
    if (!item.deadline) return <span className="text-ink-soft">Not set</span>;

    // Past the deadline and still the Design Specialist's turn: red.
    const [y, m, d] = item.deadline.split('-').map(Number);
    const today = new Date();
    today.setHours(0, 0, 0, 0);
    const overdue = item.design.needsAction && new Date(y, m - 1, d) < today;

    return <span className={overdue ? 'font-bold text-red-700' : 'text-ink'}>{fullDate(item.deadline)}</span>;
}

type Props = { items: AssignedProject[]; employeeMissing: boolean };

export default function AssignedProjects({ items, employeeMissing }: Props) {
    const [filter, setFilter] = useState<Filter>('all');
    const [query, setQuery] = useState('');
    const [page, setPage] = useState(1);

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
        () => items.filter((i) => inFilter(i, filter) && (!q || [i.title, i.customer, i.projectCode].some((v) => v.toLowerCase().includes(q)))),
        [items, filter, q],
    );

    const count = (f: Filter) => items.filter((i) => inFilter(i, f)).length;
    const needCount = count('need');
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
            <button type="button" className={chip(filter === 'need')} aria-pressed={filter === 'need'} onClick={() => changeFilter('need')}>
                Needs you
                <span
                    className={cx(
                        'min-w-5 rounded-full px-1.5 text-center text-xs leading-5',
                        needCount > 0 ? 'bg-gold text-white' : filter === 'need' ? 'bg-white/20 text-white' : 'bg-black/5 text-ink-soft',
                    )}
                >
                    {needCount}
                </span>
            </button>
        </div>
    );

    return (
        <div className="mx-auto w-full max-w-[1150px]">
            <PageHeader
                title="Assigned Projects"
                description="Projects the Project Manager assigned to you. Open one to see its brief and submit or revise the design proposal."
            />

            {employeeMissing && (
                <div className="mb-4 flex items-start gap-2 rounded-lg border border-yellow-300 bg-yellow-50 p-3 text-sm text-yellow-900">
                    <Info className="mt-0.5 size-4 shrink-0" />
                    Your account is not linked to an employee record yet. Ask the Technical Admin to link it.
                </div>
            )}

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
                    placeholder="Search title, customer or code"
                    leading={chips}
                />

                {shown.length === 0 ? (
                    <ListEmpty icon={<FolderOpen className="size-8" />}>
                        {items.length === 0
                            ? 'No assigned projects available.'
                            : filter === 'need'
                              ? "You're all caught up. No project needs you right now."
                              : 'No projects match this filter or search.'}
                    </ListEmpty>
                ) : (
                    <ListTable
                        rows={visible}
                        rowKey={(i) => i.projectId}
                        href={hrefOf}
                        columns={[
                            { header: 'Code', cell: (i) => <Code item={i} />, className: 'whitespace-nowrap font-semibold text-ink-soft' },
                            {
                                header: 'Project',
                                cell: (i) => (
                                    <>
                                        <span className="block font-bold text-ink">{i.title}</span>
                                        <NextLine item={i} />
                                    </>
                                ),
                            },
                            { header: 'Customer', cell: (i) => i.customer, className: 'text-ink' },
                            { header: 'Deadline', cell: (i) => <Deadline item={i} />, className: 'whitespace-nowrap' },
                            {
                                header: 'Design status',
                                cell: (i) => (
                                    <>
                                        <Pill tone={designTone(i.design)} className="whitespace-nowrap">
                                            {i.design.label}
                                        </Pill>
                                        {sinceLine(i) && <span className="mt-1 block text-xs whitespace-nowrap text-ink-soft">{sinceLine(i)}</span>}
                                    </>
                                ),
                            },
                        ]}
                        card={(i) => (
                            <ListCard
                                top={<Code item={i} small />}
                                tag={
                                    <Pill tone={designTone(i.design)} className="whitespace-nowrap">
                                        {i.design.label}
                                    </Pill>
                                }
                                title={i.title}
                                bottom={
                                    <>
                                        <NextLine item={i} />
                                        <span className="mt-0.5 block text-xs">
                                            {i.customer} · due {i.deadline ? fullDate(i.deadline) : 'not set'}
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

/** The code, with a gold "!" when the project needs the Design Specialist (a blank of the same width otherwise, so codes line up). */
function Code({ item, small = false }: { item: AssignedProject; small?: boolean }) {
    const need = item.design.needsAction;

    return (
        <span className="inline-flex items-center gap-2">
            <span
                aria-hidden={!need}
                title={need ? 'Needs you' : undefined}
                className={cx(
                    'inline-flex shrink-0 items-center justify-center rounded-full font-bold',
                    small ? 'size-4 text-[10px]' : 'size-5 text-xs',
                    need ? 'bg-gold text-white' : 'invisible',
                )}
            >
                !<span className="sr-only">Needs you:</span>
            </span>
            {item.projectCode}
        </span>
    );
}

/** Under the title: the action in gold when it's the Design Specialist's turn, otherwise who has it, in grey. */
function NextLine({ item }: { item: AssignedProject }) {
    const text = item.design.next;
    if (!text) return null;

    return (
        <span className={cx('mt-0.5 line-clamp-1 block text-xs', item.design.needsAction ? 'font-bold text-gold-dark' : 'text-ink-soft')} title={text}>
            {text}
        </span>
    );
}
