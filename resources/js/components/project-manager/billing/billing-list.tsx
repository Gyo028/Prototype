import { ReceiptText } from 'lucide-react';
import { useMemo, useState } from 'react';
import { ListCard, ListEmpty, ListPager, ListTable, ListToolbar, pageSlice } from '@/components/customer/list-parts';
import { formatDate } from '@/components/customer/project-types';
import { PageHeader, Panel, Pill, cx } from '@/components/dashboard/ui';
import type { PillTone } from '@/components/dashboard/ui';
import { BILLING_URL, peso } from '@/components/project-manager/billing/billing-parts';
import { Code, QuickChips } from '@/components/project-manager/project-list';

/*
 * Project Manager > Billing & Payments: every project with bills, newest first, built like
 * the customer's Billing & Payments and the Projects table (quick chips, search with the
 * Filter button, 10 rows per page, cards on phones).
 *
 * Columns: Code · Project (title and customer) · Next (what needs doing, on which bill) ·
 * Due · Status. "Need attention" lists the projects with a payment to verify or a dispute
 * to handle. Open a row for the project's bills.
 */

const PAGE_SIZE = 10;

type RowStatus = 'to_verify' | 'disputed' | 'overdue' | 'unpaid' | 'paid';

export type BillingRow = {
    id: number;
    code: string;
    title: string;
    customer: string;
    projectStatus: string;
    status: RowStatus;
    attention: boolean;
    next: { label: string; bill: { id: number; title: string; amount: number; dueDate: string | null } | null };
    paymentCodes: string[];
};

const STATUS: Record<RowStatus, { label: string; tone: PillTone }> = {
    to_verify: { label: 'To verify', tone: 'yellow' },
    disputed: { label: 'Disputed', tone: 'red' },
    overdue: { label: 'Overdue', tone: 'red' },
    unpaid: { label: 'Unpaid', tone: 'gray' },
    paid: { label: 'Paid', tone: 'green' },
};

type Filter = 'all' | 'attention' | 'unpaid' | 'paid';

const FILTERS: { value: Filter; label: string }[] = [
    { value: 'all', label: 'All' },
    { value: 'unpaid', label: 'Unpaid' },
    { value: 'paid', label: 'Paid' },
];

const inFilter = (r: BillingRow, f: Filter) =>
    f === 'all' || (f === 'attention' ? r.attention : f === 'unpaid' ? r.status === 'unpaid' || r.status === 'overdue' : r.status === f);

function StatusPill({ status }: { status: RowStatus }) {
    return (
        <Pill tone={STATUS[status].tone} className="whitespace-nowrap">
            {STATUS[status].label}
        </Pill>
    );
}

function NextCell({ row }: { row: BillingRow }) {
    return (
        <>
            <span className={cx('block font-semibold', row.attention ? 'text-gold-dark' : row.status === 'paid' ? 'text-ink-soft' : 'text-ink')}>
                {row.next.label}
            </span>
            {row.next.bill && (
                <span className="block text-xs text-ink-soft">
                    {row.next.bill.title} · {peso(row.next.bill.amount)}
                </span>
            )}
        </>
    );
}

const due = (r: BillingRow) => (r.status === 'paid' ? '—' : r.next.bill?.dueDate ? formatDate(r.next.bill.dueDate) : 'On hold');

export default function BillingList({ projects }: { projects: BillingRow[] }) {
    const [filter, setFilter] = useState<Filter>('all');
    const [query, setQuery] = useState('');
    const [page, setPage] = useState(1);

    const changeFilter = (f: Filter) => {
        setFilter(f);
        setPage(1);
    };

    const q = query.trim().toLowerCase();
    const shown = useMemo(
        () =>
            projects.filter(
                (r) => inFilter(r, filter) && (!q || [r.code, r.title, r.customer, ...r.paymentCodes].some((v) => v.toLowerCase().includes(q))),
            ),
        [projects, filter, q],
    );
    const count = (f: Filter) => projects.filter((r) => inFilter(r, f)).length;
    const { current, visible } = pageSlice(shown, page, PAGE_SIZE);

    return (
        <div className="mx-auto w-full max-w-[1150px]">
            <PageHeader
                title="Billing & Payments"
                description="Every project with bills, newest first. Open one to verify payments, record cash or cheque, add charges or handle disputes."
            />

            <Panel className="overflow-hidden p-0!">
                <ListToolbar
                    filters={FILTERS}
                    value={filter === 'attention' ? 'all' : filter}
                    onChange={changeFilter}
                    count={count}
                    label="Filter by payment status"
                    query={query}
                    onQuery={(v) => {
                        setQuery(v);
                        setPage(1);
                    }}
                    allLabel="All projects"
                    placeholder="Search project, customer or PAY-…"
                    leading={
                        <QuickChips
                            total={projects.length}
                            attention={count('attention')}
                            value={filter === 'attention' ? 'attention' : filter === 'all' ? 'all' : null}
                            onChange={changeFilter}
                        />
                    }
                />

                {shown.length === 0 ? (
                    <ListEmpty icon={<ReceiptText className="size-8" />}>
                        {projects.length === 0
                            ? 'No bills yet. A project gets its first bill, the reservation fee, after its consultation.'
                            : filter === 'attention'
                              ? 'No payments to verify or disputes to handle right now.'
                              : 'No projects match this filter or search.'}
                    </ListEmpty>
                ) : (
                    <ListTable
                        rows={visible}
                        rowKey={(r) => r.id}
                        href={(r) => `${BILLING_URL}/projects/${r.id}`}
                        columns={[
                            { header: 'Code', cell: (r) => <Code code={r.code} attention={r.attention} />, className: 'whitespace-nowrap font-semibold text-ink-soft' },
                            {
                                header: 'Project',
                                cell: (r) => (
                                    <>
                                        <span className="block font-bold text-ink">{r.title}</span>
                                        <span className="block text-xs text-ink-soft">{r.customer}</span>
                                    </>
                                ),
                            },
                            { header: 'Next', cell: (r) => <NextCell row={r} /> },
                            { header: 'Due', cell: (r) => due(r), className: 'whitespace-nowrap text-ink' },
                            { header: 'Status', cell: (r) => <StatusPill status={r.status} /> },
                        ]}
                        card={(r) => (
                            <ListCard
                                top={<Code code={r.code} attention={r.attention} small />}
                                tag={<StatusPill status={r.status} />}
                                title={r.title}
                                bottom={
                                    <>
                                        <NextCell row={r} />
                                        <span className="mt-0.5 block text-xs">
                                            {r.customer}
                                            {r.status !== 'paid' && ` · Due ${due(r)}`}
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
