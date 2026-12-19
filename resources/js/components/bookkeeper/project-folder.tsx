import { Link, router } from '@inertiajs/react';
import { Archive, ArrowLeft, History, MoreHorizontal, Pencil, Plus, Receipt, RotateCcw } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import { formatDate } from '@/components/customer/project-types';
import { GoldButton, Pill, cx } from '@/components/dashboard/ui';
import type { PillTone } from '@/components/dashboard/ui';
import { projectStatusTone } from '@/components/project-manager/project-status';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import type { ProjectStatus } from '@/data/project-manager/projects';
import BillsPanel, { BillsSkeleton } from './bills-panel';
import ExpenseForm from './expense-form';
import ExpenseHistory from './expense-history';
import { PROJECTS_URL, money } from './types';
import type { Bill, Category, Expense, FolderProject, ReceiptRules } from './types';

/*
 * One project's folder for the Bookkeeper: the header, a summary strip (billed, collected,
 * expenses), and two tabs. Expenses are recorded here; Bills & payments is view only and
 * loads the first time it is opened.
 */

type Tab = 'expenses' | 'bills';

type Props = {
    project: FolderProject;
    expenses: Expense[];
    bills?: Bill[];
    categories: { value: string; label: string }[];
    today: string;
    receiptRules: ReceiptRules;
};

const CATEGORY_TONE: Record<Category, PillTone> = {
    materials: 'gray',
    fabrication: 'yellow',
    equipment_rental: 'blue',
    labor: 'green',
    transportation: 'purple',
};

/** "Jan 24, 2027", or "Dec 1, 2026 – Jan 6, 2027" for a multi-day run. */
function eventDates(p: FolderProject) {
    if (!p.startDate) return null;
    if (!p.endDate || p.endDate === p.startDate) return formatDate(p.startDate);
    return `${formatDate(p.startDate)} – ${formatDate(p.endDate)}`;
}

/** "Dec 13 by Bea Cruz", with the year when it isn't this year. */
function encodedLine(e: Expense) {
    const [y, m, d] = e.recordedAt.split('-').map(Number);
    const sameYear = y === new Date().getFullYear();
    const day = new Date(y, m - 1, d).toLocaleDateString('en-US', sameYear ? { month: 'short', day: 'numeric' } : { month: 'short', day: 'numeric', year: 'numeric' });
    return `Encoded ${day} by ${e.recordedBy}`;
}

function SummaryCell({ label, value, note, noteClass }: { label: string; value: number; note: string; noteClass?: string }) {
    return (
        <div className="min-w-0 p-3 sm:p-4">
            <p className="text-[11px] font-semibold tracking-wide text-ink-soft uppercase">{label}</p>
            <p className="mt-0.5 truncate text-base font-bold text-ink sm:text-xl">{money(value)}</p>
            <p className={cx('truncate text-[11px]', noteClass ?? 'text-ink-soft')}>{note}</p>
        </div>
    );
}

export default function ProjectFolder({ project, expenses, bills, categories, today, receiptRules }: Props) {
    const [tab, setTab] = useState<Tab>(() => (new URLSearchParams(window.location.search).get('tab') === 'bills' ? 'bills' : 'expenses'));
    const [showArchived, setShowArchived] = useState(false);
    const [formOpen, setFormOpen] = useState(false);
    const [editing, setEditing] = useState<Expense | null>(null);
    const [historyOf, setHistoryOf] = useState<Expense | null>(null);
    const [loadingBills, setLoadingBills] = useState(false);

    const active = useMemo(() => expenses.filter((e) => !e.archived), [expenses]);
    const archived = useMemo(() => expenses.filter((e) => e.archived), [expenses]);
    const shown = showArchived ? archived : active;
    const total = active.reduce((sum, e) => sum + e.amount, 0);

    // Bills & payments loads the first time its tab is shown.
    useEffect(() => {
        if (tab !== 'bills' || bills !== undefined || loadingBills) return;
        setLoadingBills(true);
        router.reload({ only: ['bills'], onFinish: () => setLoadingBills(false) });
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [tab]);

    const openTab = (t: Tab) => {
        setTab(t);
        const url = new URL(window.location.href);
        if (t === 'bills') url.searchParams.set('tab', 'bills');
        else url.searchParams.delete('tab');
        window.history.replaceState(window.history.state, '', url);
    };

    const addExpense = () => {
        setEditing(null);
        setFormOpen(true);
    };
    const editExpense = (e: Expense) => {
        setEditing(e);
        setFormOpen(true);
    };
    const toggleArchive = (e: Expense) => {
        if (!e.archived && !window.confirm('Archive this expense? It will no longer count in totals and reports. You can restore it later.')) return;
        router.patch(`${PROJECTS_URL}/${project.id}/expenses/${e.id}/${e.archived ? 'restore' : 'archive'}`, {}, { preserveScroll: true, preserveState: true });
    };

    const rowMenu = (e: Expense) => (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <button type="button" aria-label={`Actions for ${e.description}`} className="inline-flex size-9 items-center justify-center rounded-lg text-ink-soft transition hover:bg-black/5 hover:text-ink">
                    <MoreHorizontal className="size-5" />
                </button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="w-48">
                {!e.archived && (
                    <DropdownMenuItem onSelect={() => editExpense(e)}>
                        <Pencil /> Edit
                    </DropdownMenuItem>
                )}
                <DropdownMenuItem onSelect={() => setHistoryOf(e)}>
                    <History /> Change history
                </DropdownMenuItem>
                <DropdownMenuSeparator />
                {e.archived ? (
                    <DropdownMenuItem onSelect={() => toggleArchive(e)}>
                        <RotateCcw /> Restore
                    </DropdownMenuItem>
                ) : (
                    <DropdownMenuItem onSelect={() => toggleArchive(e)} className="text-red-700 focus:text-red-700">
                        <Archive className="text-red-700!" /> Archive
                    </DropdownMenuItem>
                )}
            </DropdownMenuContent>
        </DropdownMenu>
    );

    const receiptLink = (e: Expense, label: string) =>
        e.receipt ? (
            <a href={e.receipt.url} target="_blank" rel="noreferrer" title={e.receipt.name} className="inline-flex items-center gap-1 font-semibold text-gold-dark hover:underline">
                <Receipt className="size-3.5" /> {label}
            </a>
        ) : null;

    const { summary } = project;

    return (
        <div className="mx-auto w-full max-w-[1150px]">
            <Link href={PROJECTS_URL} className="mb-4 inline-flex items-center gap-1.5 text-sm font-bold text-gold-dark hover:underline">
                <ArrowLeft className="size-4" /> Projects
            </Link>

            <section className="overflow-clip rounded-2xl border border-black/10 bg-white shadow-sm">
                {/* Header */}
                <div className="flex flex-wrap items-start justify-between gap-3 border-b border-black/10 p-4 sm:p-6">
                    <div className="min-w-0">
                        <p className="text-xs font-semibold text-ink-soft">{project.code}</p>
                        <h1 className="mt-0.5 text-xl font-bold break-words text-ink sm:text-2xl">{project.title}</h1>
                        <p className="mt-1 text-sm text-ink-soft">
                            {project.customer}
                            {eventDates(project) && ` · Event ${eventDates(project)}`}
                        </p>
                    </div>
                    <Pill tone={projectStatusTone[project.status as ProjectStatus] ?? 'gray'} className="whitespace-nowrap">
                        {project.status}
                    </Pill>
                </div>

                {/* Summary strip */}
                <div className="grid grid-cols-3 divide-x divide-black/10 border-b border-black/10 bg-cream/40">
                    <SummaryCell label="Billed" value={summary.billed} note={`${summary.billCount} bill${summary.billCount === 1 ? '' : 's'}`} />
                    <SummaryCell
                        label="Collected"
                        value={summary.collected}
                        note={summary.balance > 0 ? `${money(summary.balance)} balance` : summary.billCount > 0 ? 'Fully paid' : 'Nothing billed yet'}
                        noteClass={summary.balance > 0 ? 'font-semibold text-yellow-800' : undefined}
                    />
                    <SummaryCell label="Expenses" value={total} note={`${active.length} recorded`} />
                </div>

                {/* Tabs */}
                <div role="tablist" className="flex gap-6 border-b border-black/10 px-4 pt-4 sm:px-6">
                    {(
                        [
                            ['expenses', 'Expenses'],
                            ['bills', 'Bills & payments'],
                        ] as const
                    ).map(([key, label]) => (
                        <button
                            key={key}
                            type="button"
                            role="tab"
                            aria-selected={tab === key}
                            onClick={() => openTab(key)}
                            className={cx('-mb-px border-b-2 px-1 pb-3 text-sm font-semibold transition', tab === key ? 'border-gold text-ink' : 'border-transparent text-ink-soft hover:text-ink')}
                        >
                            {label}
                        </button>
                    ))}
                </div>

                {tab === 'expenses' ? (
                    <div role="tabpanel">
                        <div className="flex flex-wrap items-center gap-2 p-3 sm:p-4">
                            <div className="flex flex-1 flex-wrap gap-2" role="group" aria-label="Show">
                                {(
                                    [
                                        [false, `Active · ${active.length}`],
                                        [true, `Archived · ${archived.length}`],
                                    ] as const
                                ).map(([value, label]) => (
                                    <button
                                        key={label}
                                        type="button"
                                        aria-pressed={showArchived === value}
                                        onClick={() => setShowArchived(value)}
                                        className={cx(
                                            'rounded-full border px-3 py-1.5 text-xs font-bold transition',
                                            showArchived === value ? 'border-ink bg-ink text-white' : 'border-black/15 bg-white text-ink hover:border-gold',
                                        )}
                                    >
                                        {label}
                                    </button>
                                ))}
                            </div>
                            <GoldButton onClick={addExpense}>
                                <Plus className="size-4" /> Add expense
                            </GoldButton>
                        </div>

                        {shown.length === 0 ? (
                            <p className="border-t border-black/10 px-6 py-12 text-center text-sm text-ink-soft">
                                {showArchived ? 'No archived expenses.' : 'No expenses recorded for this project yet.'}
                            </p>
                        ) : (
                            <>
                                {/* Tablet and up */}
                                <table className="hidden w-full text-left text-sm md:table">
                                    <thead className="bg-black/[0.03] text-xs tracking-wide text-ink-soft uppercase">
                                        <tr>
                                            <th className="px-4 py-3 pl-6 font-semibold">Date</th>
                                            <th className="px-4 py-3 font-semibold">Description</th>
                                            <th className="px-4 py-3 font-semibold">Category</th>
                                            <th className="px-4 py-3 text-right font-semibold">Amount</th>
                                            <th className="px-4 py-3 font-semibold">Receipt</th>
                                            <th className="w-px px-4 py-3 pr-6">
                                                <span className="sr-only">Actions</span>
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {shown.map((e) => (
                                            <tr key={e.id} className="border-t border-black/10 align-top">
                                                <td className="px-4 py-3 pl-6 whitespace-nowrap">
                                                    <span className="block text-ink">{formatDate(e.date)}</span>
                                                    <span className="block text-xs text-ink-soft">{encodedLine(e)}</span>
                                                </td>
                                                <td className="px-4 py-3 break-words text-ink">{e.description}</td>
                                                <td className="px-4 py-3">
                                                    <Pill tone={CATEGORY_TONE[e.category]} className="whitespace-nowrap">
                                                        {e.categoryLabel}
                                                    </Pill>
                                                </td>
                                                <td className="px-4 py-3 text-right font-semibold whitespace-nowrap text-ink">{money(e.amount)}</td>
                                                <td className="px-4 py-3">{receiptLink(e, 'View') ?? <span className="text-xs text-ink-soft">None</span>}</td>
                                                <td className="px-4 py-2 pr-6">{rowMenu(e)}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                    {!showArchived && (
                                        <tfoot>
                                            <tr className="border-t-2 border-black/10 font-bold text-ink">
                                                <td className="px-4 py-3 pl-6" colSpan={3}>
                                                    Total
                                                </td>
                                                <td className="px-4 py-3 text-right whitespace-nowrap">{money(total)}</td>
                                                <td colSpan={2} />
                                            </tr>
                                        </tfoot>
                                    )}
                                </table>

                                {/* Phones */}
                                <ul className="divide-y divide-black/10 border-t border-black/10 md:hidden">
                                    {shown.map((e) => (
                                        <li key={e.id} className="flex items-start gap-2 py-3 pr-2 pl-4">
                                            <div className="min-w-0 flex-1">
                                                <div className="flex items-start justify-between gap-2">
                                                    <span className="text-xs text-ink-soft">{formatDate(e.date)}</span>
                                                    <span className="font-bold whitespace-nowrap text-ink">{money(e.amount)}</span>
                                                </div>
                                                <p className="mt-0.5 text-sm break-words text-ink">{e.description}</p>
                                                <div className="mt-1 flex flex-wrap items-center gap-2 text-xs">
                                                    <Pill tone={CATEGORY_TONE[e.category]} className="whitespace-nowrap">
                                                        {e.categoryLabel}
                                                    </Pill>
                                                    {receiptLink(e, 'Receipt')}
                                                </div>
                                                <p className="mt-1 text-xs text-ink-soft">{encodedLine(e)}</p>
                                            </div>
                                            {rowMenu(e)}
                                        </li>
                                    ))}
                                </ul>
                                {!showArchived && (
                                    <div className="flex justify-between border-t-2 border-black/10 px-4 py-3 text-sm font-bold text-ink md:hidden">
                                        <span>Total</span>
                                        <span>{money(total)}</span>
                                    </div>
                                )}
                            </>
                        )}
                    </div>
                ) : (
                    <div role="tabpanel" className="p-3 sm:p-6">
                        {bills === undefined ? <BillsSkeleton /> : <BillsPanel bills={bills} />}
                    </div>
                )}
            </section>

            <ExpenseForm
                open={formOpen}
                project={project}
                editing={editing}
                categories={categories}
                today={today}
                receiptRules={receiptRules}
                onClose={() => setFormOpen(false)}
            />
            <ExpenseHistory expense={historyOf} onClose={() => setHistoryOf(null)} />
        </div>
    );
}
