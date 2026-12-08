import { Receipt } from 'lucide-react';
import { useMemo, useState } from 'react';
import { BalanceCell, BILLING_STATUS_FILTERS, BillingStatusPill, DueDateCell } from '@/components/customer/billing-status';
import type { BillingStatus } from '@/components/customer/billing-status';
import { CodeLine, ListCard, ListEmpty, ListPager, ListTable, ListToolbar, QuickChips, pageSlice } from '@/components/customer/list-parts';
import { peso } from '@/components/customer/project-types';
import type { BillCard, BillKind, BillState, ProjectStatusInfo } from '@/components/customer/project-types';
import { PageHeader, Panel, cx } from '@/components/dashboard/ui';

/*
 * Customer > Billing & Payments, built like My Projects and the Project Manager's
 * Billing & Payments table (they share the billing status, Balance and Due date cells).
 *
 * One row per project that has bills, newest first:
 * Code · Project (title, and the next bill under it) · Balance (left to pay, and what is
 * paid so far) · Due date (of the next bill) · Status.
 *
 * A gold "!" before the code and the gold line under the title mean a bill can be paid
 * now; the "Needs action" chip lists only those. Payments being checked and disputes
 * wait on the Project Manager, so they stay grey. "Fully paid" only once the contract is
 * verified and nothing remains; before that, all bills paid so far is "Nothing due".
 * Open a project to see its bills; open a bill to pay it, see its payments or dispute it.
 */

export type BillingProject = {
    id: number;
    code: string;
    title: string;
    status: ProjectStatusInfo;
    url: string; // the project's billing page
    contractPrice: number | null;
    /** The contract price plus additional charges, once the contract is verified. */
    total: number | null;
    paid: number;
    remaining: number;
    /** The contract is verified and nothing remains. Before the contract, all bills paid is "Nothing due". */
    fullyPaid: boolean;
    billingStatus: BillingStatus;
    /** A bill the customer can pay now. */
    attention: boolean;
    nextBill: { id: number; kind: BillKind; title: string; amount: number; dueDate: string; state: BillState; pastDue: boolean } | null;
    bills: BillCard[];
};

/** Projects per page. */
const PAGE_SIZE = 10;

type Filter = 'attention' | (typeof BILLING_STATUS_FILTERS)[number]['value'];

const inFilter = (p: BillingProject, f: Filter) => f === 'all' || (f === 'attention' ? p.attention : p.billingStatus === f);

export default function BillingList({ projects }: { projects: BillingProject[] }) {
    const [filter, setFilter] = useState<Filter>('all');
    const [query, setQuery] = useState('');
    const [page, setPage] = useState(1);

    const changeFilter = (f: Filter) => {
        setFilter(f);
        setPage(1);
    };

    const shown = useMemo(() => {
        const q = query.trim().toLowerCase();
        return projects.filter((p) => inFilter(p, filter) && (!q || [p.title, p.code].some((v) => v.toLowerCase().includes(q))));
    }, [projects, filter, query]);

    const count = (f: Filter) => projects.filter((p) => inFilter(p, f)).length;

    const { current, visible } = pageSlice(shown, page, PAGE_SIZE);

    return (
        <div className="mx-auto w-full max-w-[1150px]">
            <PageHeader
                title="Billing & Payments"
                description="Your projects' bills and what's left to pay. Open a project to pay a bill, see its payments or dispute it."
            />

            {/* p-0! wins over the card's own p-6, so the table reaches the card's edges. */}
            <Panel className="overflow-hidden p-0!">
                <ListToolbar
                    filters={BILLING_STATUS_FILTERS}
                    value={filter === 'attention' ? 'all' : filter}
                    onChange={changeFilter}
                    count={count}
                    label="Filter by billing status"
                    query={query}
                    onQuery={(q) => {
                        setQuery(q);
                        setPage(1);
                    }}
                    allLabel="All projects"
                    placeholder="Search project or code"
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
                    <ListEmpty icon={<Receipt className="size-8" />}>
                        {projects.length === 0
                            ? 'No bills yet. Your reservation fee bill appears here after your consultation.'
                            : filter === 'attention'
                              ? "You're all caught up. No bill needs paying right now."
                              : 'No projects match this filter or search.'}
                    </ListEmpty>
                ) : (
                    <ListTable
                        rows={visible}
                        rowKey={(p) => p.id}
                        href={(p) => p.url}
                        marked={(p) => p.attention}
                        columns={[
                            { header: 'Code', cell: (p) => p.code, className: 'whitespace-nowrap font-semibold text-ink-soft' },
                            {
                                header: 'Project',
                                cell: (p) => (
                                    <>
                                        <span className="block font-bold text-ink">{p.title}</span>
                                        <NextLine project={p} />
                                    </>
                                ),
                            },
                            { header: 'Balance', cell: (p) => <BalanceCell total={p.total} paid={p.paid} remaining={p.remaining} /> },
                            { header: 'Due date', cell: (p) => <DueDateCell dueDate={dueDateOf(p)} late={!!p.nextBill?.pastDue} /> },
                            { header: 'Status', cell: (p) => <BillingStatusPill status={p.billingStatus} attention={p.attention} /> },
                        ]}
                        card={(p) => (
                            <ListCard
                                top={<CodeLine code={p.code} attention={p.attention} />}
                                tag={<BillingStatusPill status={p.billingStatus} attention={p.attention} />}
                                title={p.title}
                                bottom={
                                    <>
                                        <NextLine project={p} />
                                        <span className="mt-0.5 block text-xs">
                                            {peso(p.remaining)} left
                                            {dueDateOf(p) && (
                                                <>
                                                    {' · due '}
                                                    <DueDateCell dueDate={dueDateOf(p)} late={!!p.nextBill?.pastDue} />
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

/** A dispute puts the bill on hold, so it has no due date to show. */
const dueDateOf = (p: BillingProject) => (p.nextBill && p.nextBill.state !== 'disputed' ? p.nextBill.dueDate : null);

/** "reservation fee", "final bill" or "additional charge", as it reads inside a line. */
const billName = (b: NonNullable<BillingProject['nextBill']>) => (b.kind === 'additional_charge' ? 'additional charge' : b.title.toLowerCase());

/** Under the title: the bill to pay in gold when it's the customer's turn, otherwise where the bills stand in grey. */
function NextLine({ project: p }: { project: BillingProject }) {
    const b = p.nextBill;

    const text = (() => {
        if (b && p.attention) return `Pay ${billName(b)} · ${peso(b.amount)}`;
        if (b && b.state === 'under_review') return `Your ${billName(b)} payment is being checked`;
        if (b && b.state === 'disputed') return `Your ${billName(b)} is disputed`;
        if (b) return `${b.title} · ${peso(b.amount)}`;
        if (p.billingStatus === 'cancelled') return 'This project was cancelled';
        if (p.billingStatus === 'nothing_due' && p.total === null) return 'Your final bill comes with your contract';
        return null;
    })();

    if (!text) return null;

    return (
        <span className={cx('mt-0.5 line-clamp-1 block text-xs', p.attention ? 'font-bold text-gold-dark' : 'text-ink-soft')} title={text}>
            {text}
        </span>
    );
}
