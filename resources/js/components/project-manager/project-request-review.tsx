import { Inbox } from 'lucide-react';
import { useMemo, useState } from 'react';
import { CodeLine, ListCard, ListEmpty, ListPager, ListTable, ListToolbar, QuickChips, pageSlice } from '@/components/customer/list-parts';
import { formatDay } from '@/components/customer/project-types';
import { PageHeader, Panel, Pill } from '@/components/dashboard/ui';
import { NextLine, Title } from '@/components/project-manager/project-list';
import { statusTone } from '@/components/project-manager/request-details';
import type { RequestStatus } from '@/data/project-manager/project-requests';

/*
 * The Project Manager's Service Requests table, built like the Projects table: quick
 * chips on the left, search with the Filter button on its right, 10 rows per page, and
 * cards on phones. Newest requests first.
 *
 * Columns: Code · Request (title, and what happened or what to do) · Customer ·
 * Schedule · Status. A pending request needs the Project Manager's review, so it gets
 * the gold "!" and shows how long it has waited; "Needs action" lists only those.
 * Opening a request leads to its own page, where it is approved or rejected.
 */

export const REQUESTS_URL = '/project-manager/service-requests';

const PAGE_SIZE = 10;

export type RequestRow = {
    id: number;
    code: string;
    title: string;
    custom: boolean;
    customer: string;
    startDate: string;
    endDate: string;
    status: RequestStatus;
    submittedAt: string | null;
    decidedAt: string | null;
    remarks: string | null;
    /** The project made from an approved request. */
    projectCode: string | null;
};

type Filter = 'all' | 'attention' | RequestStatus;

const STATUSES: RequestStatus[] = ['Pending', 'Approved', 'Rejected'];

const FILTERS: { value: Filter; label: string }[] = [{ value: 'all', label: 'All' }, ...STATUSES.map((s) => ({ value: s as Filter, label: s }))];

const inFilter = (r: RequestRow, f: Filter) => f === 'all' || (f === 'attention' ? r.status === 'Pending' : r.status === f);

/** "today", "yesterday", "5 days ago". */
function ago(iso: string | null) {
    if (!iso) return '';
    const start = new Date(iso);
    start.setHours(0, 0, 0, 0);
    const today = new Date();
    today.setHours(0, 0, 0, 0);
    const days = Math.round((today.getTime() - start.getTime()) / 86_400_000);
    return days <= 0 ? 'today' : days === 1 ? 'yesterday' : `${days} days ago`;
}

/** "Nov 29" */
const shortDate = (iso: string | null) => (iso ? new Date(iso).toLocaleDateString('en-US', { month: 'short', day: 'numeric' }) : '');

/** Under the title: what to do for a pending request, or what was decided. */
function nextText(r: RequestRow): string {
    if (r.status === 'Pending') return `Review the request · sent ${ago(r.submittedAt)}`;
    if (r.status === 'Approved') return [`Approved ${shortDate(r.decidedAt)}`, r.projectCode].filter(Boolean).join(' · ');
    const reason = r.remarks?.trim().split('\n')[0];
    return [`Rejected ${shortDate(r.decidedAt)}`, reason].filter(Boolean).join(' · ');
}

export default function ProjectRequestReview({ requests }: { requests: RequestRow[] }) {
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
        () => requests.filter((r) => inFilter(r, filter) && (!q || [r.code, r.title, r.customer].some((v) => v.toLowerCase().includes(q)))),
        [requests, filter, q],
    );
    const count = (f: Filter) => requests.filter((r) => inFilter(r, f)).length;
    const { current, visible } = pageSlice(shown, page, PAGE_SIZE);

    return (
        <div className="mx-auto w-full max-w-[1150px]">
            <PageHeader title="Service Requests" description="Requests from customers, newest first. Open a request to review it." />

            <Panel className="overflow-hidden p-0!">
                <ListToolbar
                    filters={FILTERS}
                    value={filter === 'attention' ? 'all' : filter}
                    onChange={changeFilter}
                    count={count}
                    label="Filter requests by status"
                    query={query}
                    onQuery={changeQuery}
                    allLabel="All statuses"
                    placeholder="Search code, title or customer"
                    leading={
                        <QuickChips
                            total={requests.length}
                            attention={count('attention')}
                            value={filter === 'attention' ? 'attention' : filter === 'all' ? 'all' : null}
                            onChange={changeFilter}
                        />
                    }
                />

                {shown.length === 0 ? (
                    <ListEmpty icon={<Inbox className="size-8" />}>
                        {requests.length === 0
                            ? 'No service requests yet.'
                            : filter === 'attention'
                              ? 'No requests are waiting for your review.'
                              : 'No requests match this filter or search.'}
                    </ListEmpty>
                ) : (
                    <ListTable
                        rows={visible}
                        rowKey={(r) => r.id}
                        href={(r) => `${REQUESTS_URL}/${r.id}`}
                        marked={(r) => r.status === 'Pending'}
                        columns={[
                            { header: 'Code', cell: (r) => r.code, className: 'whitespace-nowrap font-semibold text-ink-soft' },
                            {
                                header: 'Request',
                                cell: (r) => (
                                    <>
                                        <Title title={r.title} custom={r.custom} />
                                        <NextLine text={nextText(r)} attention={r.status === 'Pending'} />
                                    </>
                                ),
                            },
                            { header: 'Customer', cell: (r) => r.customer, className: 'text-ink' },
                            { header: 'Scheduled Date', cell: (r) => formatDay(r), className: 'whitespace-nowrap text-ink' },
                            {
                                header: 'Status',
                                cell: (r) => (
                                    <Pill tone={statusTone[r.status]} className="whitespace-nowrap">
                                        {r.status}
                                    </Pill>
                                ),
                            },
                        ]}
                        card={(r) => (
                            <ListCard
                                top={<CodeLine code={r.code} attention={r.status === 'Pending'} />}
                                tag={
                                    <Pill tone={statusTone[r.status]} className="whitespace-nowrap">
                                        {r.status}
                                    </Pill>
                                }
                                title={r.title}
                                bottom={
                                    <>
                                        <NextLine text={nextText(r)} attention={r.status === 'Pending'} />
                                        <span className="mt-0.5 block text-xs">
                                            {r.customer} · {formatDay(r)}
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
