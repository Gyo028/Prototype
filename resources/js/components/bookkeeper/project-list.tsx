import { router } from '@inertiajs/react';
import { FolderOpen } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { ListCard, ListEmpty, ListPager, ListTable, ListToolbar } from '@/components/customer/list-parts';
import { PageHeader, Panel, Pill } from '@/components/dashboard/ui';
import { projectStatusTone } from '@/components/project-manager/project-status';
import type { ProjectStatus } from '@/data/project-manager/projects';
import { PROJECTS_URL, money } from './types';
import type { ProjectFilter, ProjectPage, ProjectRow } from './types';

/*
 * Bookkeeper > Projects: every project, newest first, whatever its step.
 * Paging, search and the filter run on the server, so each page loads only its own rows.
 */

const FILTERS: { value: ProjectFilter; label: string }[] = [
    { value: 'all', label: 'All' },
    { value: 'planning', label: 'Planning' },
    { value: 'execution', label: 'Fabrication / Installation' },
    { value: 'completed', label: 'Completed' },
    { value: 'cancelled', label: 'Cancelled' },
];

const SEARCH_DELAY_MS = 300;

type Props = {
    list: ProjectPage;
    counts: Record<ProjectFilter, number>;
    query: { q: string; filter: ProjectFilter };
};

function StatusPill({ status }: { status: string }) {
    return (
        <Pill tone={projectStatusTone[status as ProjectStatus] ?? 'gray'} className="whitespace-nowrap">
            {status}
        </Pill>
    );
}

function ExpenseTotal({ row }: { row: ProjectRow }) {
    if (row.expenseCount === 0) return <span className="text-ink-soft">None yet</span>;

    return (
        <>
            <span className="block font-bold text-ink">{money(row.expenses)}</span>
            <span className="block text-xs text-ink-soft">{row.expenseCount} recorded</span>
        </>
    );
}

export default function ProjectList({ list, counts, query }: Props) {
    const [search, setSearch] = useState(query.q);
    const timer = useRef<ReturnType<typeof setTimeout> | null>(null);

    const load = (params: { q?: string; filter?: ProjectFilter; page?: number }) => {
        const next = { q: query.q, filter: query.filter, page: 1, ...params };
        router.get(
            PROJECTS_URL,
            {
                ...(next.q ? { q: next.q } : {}),
                ...(next.filter !== 'all' ? { filter: next.filter } : {}),
                ...(next.page > 1 ? { page: next.page } : {}),
            },
            { only: ['list', 'query'], preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const changeSearch = (value: string) => {
        setSearch(value);
        if (timer.current) clearTimeout(timer.current);
        timer.current = setTimeout(() => load({ q: value.trim() }), SEARCH_DELAY_MS);
    };

    useEffect(() => () => {
        if (timer.current) clearTimeout(timer.current);
    }, []);

    const hrefOf = (row: ProjectRow) => `${PROJECTS_URL}/${row.id}`;

    return (
        <div className="mx-auto w-full max-w-[1150px]">
            <PageHeader title="Projects" description="Every approved project, whatever its step. Open one to record its expenses and see its bills and payments." />

            <Panel className="overflow-hidden p-0!">
                <ListToolbar
                    filters={FILTERS}
                    value={query.filter}
                    onChange={(filter) => load({ filter })}
                    count={(f) => counts[f] ?? 0}
                    label="Filter projects"
                    query={search}
                    onQuery={changeSearch}
                    allLabel="All projects"
                    placeholder="Search title, customer or code"
                />

                {list.rows.length === 0 ? (
                    <ListEmpty icon={<FolderOpen className="size-8" />}>
                        {counts.all === 0 ? 'No projects yet. Projects appear here once a service request is approved.' : 'No projects match this filter or search.'}
                    </ListEmpty>
                ) : (
                    <ListTable
                        rows={list.rows}
                        rowKey={(r) => r.id}
                        href={hrefOf}
                        columns={[
                            { header: 'Code', cell: (r) => r.code, className: 'whitespace-nowrap font-semibold text-ink-soft' },
                            {
                                header: 'Project',
                                cell: (r) => (
                                    <>
                                        <span className="block font-bold text-ink">{r.title}</span>
                                        <span className="block text-xs text-ink-soft">{r.customer}</span>
                                    </>
                                ),
                            },
                            { header: 'Status', cell: (r) => <StatusPill status={r.status} /> },
                            { header: 'Expenses', align: 'right', cell: (r) => <ExpenseTotal row={r} /> },
                        ]}
                        card={(r) => (
                            <ListCard
                                top={r.code}
                                tag={<StatusPill status={r.status} />}
                                title={r.title}
                                bottom={
                                    <span className="mt-0.5 block text-xs">
                                        {r.customer} · {r.expenseCount === 0 ? 'No expenses yet' : `${money(r.expenses)} expenses`}
                                    </span>
                                }
                            />
                        )}
                    />
                )}

                <ListPager page={list.page} pageSize={list.pageSize} total={list.total} onPage={(page) => load({ q: search.trim(), page })} />
            </Panel>
        </div>
    );
}
