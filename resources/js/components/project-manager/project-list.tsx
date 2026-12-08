import { FolderOpen } from 'lucide-react';
import { useMemo, useState } from 'react';
import type { ReactNode } from 'react';
import { CodeLine, ListCard, ListEmpty, ListPager, ListTable, ListToolbar, QuickChips, UnpaidLine, pageSlice } from '@/components/customer/list-parts';
import { formatDay } from '@/components/customer/project-types';
import { PageHeader, Panel, Pill, cx } from '@/components/dashboard/ui';
import { projectStatusTone } from '@/components/project-manager/project-status';
import { PROJECTS_URL } from '@/components/project-manager/steps/step-ui';
import { PROJECT_STATUSES } from '@/data/project-manager/projects';
import type { ProjectStatus } from '@/data/project-manager/projects';

/*
 * The Project Manager's Projects table, built like the customer's and the Design
 * Specialist's tables: quick chips on the left, search with the Filter button on its
 * right, 10 rows per page, and cards on phones. Newest projects first.
 *
 * Columns: Code · Project (title, and the next step) · Customer · Scheduled Date (the
 * event date, or the date range of a custom project) · Status (the step the project is on).
 *
 * A gold "!" before the code and the gold line under the title mean it is the Project
 * Manager's turn; the "Needs action" chip lists only those projects. The next step
 * is worked out on the server (ProjectManagerLists).
 *
 * The Owner's Projects page uses the same table with a "Handled by" column and its own
 * links; there "Needs action" lists the proposals waiting for the Owner's review.
 */

const PAGE_SIZE = 10;

export type ProjectRow = {
    id: number;
    code: string;
    title: string;
    custom: boolean;
    customer: string;
    startDate: string;
    endDate: string;
    status: ProjectStatus;
    /** The next step, or null when there is nothing left to do. */
    next: string | null;
    /** True when the next step is the Project Manager's. */
    attention: boolean;
    /** Completed projects only: the unpaid balance of the issued bills, or null when fully paid. */
    unpaid: number | null;
    /** The Owner's table only: who handles the project. */
    handledBy?: { projectManager: string | null; designer: string | null };
};

type Props = {
    projects: ProjectRow[];
    /** Where a row opens: the Project Manager's project page, or the Owner's. */
    basePath?: string;
    description?: string;
    /** The empty state of the "Needs action" chip. */
    emptyAttention?: string;
};

type Filter = 'all' | 'attention' | ProjectStatus;

const FILTERS: { value: Filter; label: string }[] = [{ value: 'all', label: 'All' }, ...PROJECT_STATUSES.map((s) => ({ value: s as Filter, label: s }))];

const inFilter = (p: ProjectRow, f: Filter) => f === 'all' || (f === 'attention' ? p.attention : p.status === f);

export default function ProjectList({
    projects,
    basePath = PROJECTS_URL,
    description = 'Approved service requests, newest first. Open a project to continue its planning.',
    emptyAttention = 'Nothing needs your attention right now.',
}: Props) {
    const showHandledBy = projects.some((p) => p.handledBy !== undefined);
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
        () => projects.filter((p) => inFilter(p, filter) && (!q || [p.code, p.title, p.customer].some((v) => v.toLowerCase().includes(q)))),
        [projects, filter, q],
    );
    const count = (f: Filter) => projects.filter((p) => inFilter(p, f)).length;
    const attentionCount = count('attention');
    const { current, visible } = pageSlice(shown, page, PAGE_SIZE);

    const chips = (
        <QuickChips
            total={projects.length}
            attention={attentionCount}
            value={filter === 'attention' ? 'attention' : filter === 'all' ? 'all' : null}
            onChange={changeFilter}
        />
    );

    return (
        <div className="mx-auto w-full max-w-[1150px]">
            <PageHeader title="Projects" description={description} />

            <Panel className="overflow-hidden p-0!">
                <ListToolbar
                    filters={FILTERS}
                    value={filter === 'attention' ? 'all' : filter}
                    onChange={changeFilter}
                    count={count}
                    label="Filter projects by status"
                    query={query}
                    onQuery={changeQuery}
                    allLabel="All statuses"
                    placeholder="Search code, title or customer"
                    leading={chips}
                />

                {shown.length === 0 ? (
                    <ListEmpty icon={<FolderOpen className="size-8" />}>
                        {projects.length === 0
                            ? 'No projects yet. Approved service requests appear here.'
                            : filter === 'attention'
                              ? emptyAttention
                              : 'No projects match this filter or search.'}
                    </ListEmpty>
                ) : (
                    <ListTable
                        rows={visible}
                        rowKey={(p) => p.id}
                        href={(p) => `${basePath}/${p.id}`}
                        marked={(p) => p.attention}
                        columns={[
                            { header: 'Code', cell: (p) => p.code, className: 'whitespace-nowrap font-semibold text-ink-soft' },
                            {
                                header: 'Project',
                                cell: (p) => (
                                    <>
                                        <Title title={p.title} custom={p.custom} />
                                        <NextLine text={p.next} attention={p.attention} />
                                    </>
                                ),
                            },
                            { header: 'Customer', cell: (p) => p.customer, className: 'text-ink' },
                            { header: 'Scheduled Date', cell: (p) => formatDay(p), className: 'whitespace-nowrap text-ink' },
                            ...(showHandledBy ? [{ header: 'Handled by', cell: (p: ProjectRow) => <HandledBy who={p.handledBy} />, className: 'text-ink' }] : []),
                            {
                                header: 'Status',
                                cell: (p) => (
                                    <>
                                        <Pill tone={projectStatusTone[p.status] ?? 'gray'} className="whitespace-nowrap">
                                            {p.status}
                                        </Pill>
                                        <UnpaidLine amount={p.unpaid} />
                                    </>
                                ),
                            },
                        ]}
                        card={(p) => (
                            <ListCard
                                top={<CodeLine code={p.code} attention={p.attention} />}
                                tag={
                                    <span className="flex flex-col items-end">
                                        <Pill tone={projectStatusTone[p.status] ?? 'gray'} className="whitespace-nowrap">
                                            {p.status}
                                        </Pill>
                                        <UnpaidLine amount={p.unpaid} />
                                    </span>
                                }
                                title={p.title}
                                bottom={
                                    <>
                                        <NextLine text={p.next} attention={p.attention} />
                                        <span className="mt-0.5 block text-xs">
                                            {p.customer} · {formatDay(p)}
                                        </span>
                                        {showHandledBy && (
                                            <span className="mt-0.5 block text-xs text-ink-soft">
                                                {p.handledBy?.projectManager ?? 'No Project Manager'} · {p.handledBy?.designer ?? 'Designer not assigned'}
                                            </span>
                                        )}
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

/* ---------------- Shared with the Service Requests table ---------------- */

/** The title, with a small "Custom" tag for custom projects. */
export function Title({ title, custom }: { title: string; custom: boolean }) {
    return (
        <span className="block font-bold text-ink">
            {title}
            {custom && <span className="ml-1.5 rounded bg-gold/15 px-1.5 py-0.5 align-middle text-[10px] font-bold text-gold-dark">Custom</span>}
        </span>
    );
}

/** Under the title: the next step, in gold when it is the Project Manager's turn, otherwise in grey. */
export function NextLine({ text, attention }: { text: ReactNode; attention: boolean }) {
    if (!text) return null;

    return (
        <span className={cx('mt-0.5 line-clamp-1 block text-xs', attention ? 'font-bold text-gold-dark' : 'text-ink-soft')}>
            {text}
        </span>
    );
}

/** The Owner's table: the Project Manager, and the Design Specialist under them. */
function HandledBy({ who }: { who: ProjectRow['handledBy'] }) {
    return (
        <>
            <span className="block whitespace-nowrap">{who?.projectManager ?? '—'}</span>
            <span className="block text-xs whitespace-nowrap text-ink-soft">{who?.designer ?? 'Designer not assigned'}</span>
        </>
    );
}
