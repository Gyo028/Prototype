import { ReceiptText } from 'lucide-react';
import { useMemo, useState } from 'react';
import { BalanceCell, BILLING_STATUS_FILTERS, BillingStatusPill, DueDateCell } from '@/components/customer/billing-status';
import type { BillingStatus } from '@/components/customer/billing-status';
import { CodeLine, ListCard, ListEmpty, ListPager, ListTable, ListToolbar, QuickChips, pageSlice } from '@/components/customer/list-parts';
import { PageHeader, Panel, cx } from '@/components/dashboard/ui';
import { BILLING_URL, peso } from '@/components/project-manager/billing/billing-parts';

/*
 * Project Manager > Billing & Payments: every project with bills, newest first, built like
 * the customer's Billing & Payments (they share the billing status, Balance and Due date
 * cells) and the Projects table (quick chips, search with the Filter button, 10 rows per
 * page, cards on phones).
 *
 * Columns: Code · Project (title, and the next step on which bill) · Customer · Balance
 * (left to pay, and what is paid so far) · Due date (of that bill) · Status.
 *
 * A gold "!" before the code and the gold line under the title mean a payment to verify
 * or a dispute to handle; the "Needs action" chip lists only those. Unpaid bills wait on
 * the customer, so they stay grey. Open a row for the project's bills.
 */

const PAGE_SIZE = 10;

export type BillingRow = {
    id: number;
    code: string;
    title: string;
    customer: string;
    projectStatus: string;
    status: BillingStatus;
    attention: boolean;
    /** The contract price plus additional charges, once the contract is verified. */
    total: number | null;
    paid: number;
    remaining: number;
    next: { label: string; bill: { id: number; title: string; amount: number; dueDate: string | null; pastDue: boolean } | null };
    paymentCodes: string[];
};

type Filter = 'attention' | (typeof BILLING_STATUS_FILTERS)[number]['value'];

const inFilter = (r: BillingRow, f: Filter) => f === 'all' || (f === 'attention' ? r.attention : r.status === f);

/** Under the title: the next step and its bill, in gold when it's the Project Manager's turn, otherwise in grey. */
function NextLine({ row }: { row: BillingRow }) {
    // Nothing due and fully paid already show in the status pill.
    const settled = row.status === 'nothing_due' || row.status === 'fully_paid';
    const text = row.next.bill ? `${row.next.label} · ${row.next.bill.title} ${peso(row.next.bill.amount)}` : settled ? null : row.next.label;
    if (!text) return null;

    return (
        <span className={cx('mt-0.5 line-clamp-1 block text-xs', row.attention ? 'font-bold text-gold-dark' : 'text-ink-soft')} title={text}>
            {text}
        </span>
    );
}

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
                    filters={BILLING_STATUS_FILTERS}
                    value={filter === 'attention' ? 'all' : filter}
                    onChange={changeFilter}
                    count={count}
                    label="Filter by billing status"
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
                        marked={(r) => r.attention}
                        columns={[
                            { header: 'Code', cell: (r) => r.code, className: 'whitespace-nowrap font-semibold text-ink-soft' },
                            {
                                header: 'Project',
                                cell: (r) => (
                                    <>
                                        <span className="block font-bold text-ink">{r.title}</span>
                                        <NextLine row={r} />
                                    </>
                                ),
                            },
                            { header: 'Customer', cell: (r) => r.customer, className: 'text-ink' },
                            { header: 'Balance', cell: (r) => <BalanceCell total={r.total} paid={r.paid} remaining={r.remaining} /> },
                            { header: 'Due date', cell: (r) => <DueDateCell dueDate={r.next.bill?.dueDate} late={!!r.next.bill?.pastDue} /> },
                            { header: 'Status', cell: (r) => <BillingStatusPill status={r.status} attention={r.attention} /> },
                        ]}
                        card={(r) => (
                            <ListCard
                                top={<CodeLine code={r.code} attention={r.attention} />}
                                tag={<BillingStatusPill status={r.status} attention={r.attention} />}
                                title={r.title}
                                bottom={
                                    <>
                                        <NextLine row={r} />
                                        <span className="mt-0.5 block text-xs">
                                            {r.customer} · {peso(r.remaining)} left
                                            {r.next.bill?.dueDate && (
                                                <>
                                                    {' · due '}
                                                    <DueDateCell dueDate={r.next.bill.dueDate} late={r.next.bill.pastDue} />
                                                </>
                                            )}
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
