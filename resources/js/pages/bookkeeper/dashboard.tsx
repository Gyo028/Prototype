import { Head, Link } from '@inertiajs/react';
import BookkeeperLayout from '@/layouts/bookkeeper-layout';
import { useState } from 'react';

type ProjectStatus = 'Ongoing' | 'Completed';

type ExpenseCategory =
    | 'Materials'
    | 'Fabrication'
    | 'Equipment rental'
    | 'Labor'
    | 'Transportation';

interface Project {
    id: number;
    name: string;
    code: string;
    eventDate: string | null;
    status: ProjectStatus;
    billed: number;
    paid: number;
    expenses: number;
    net: number;
    balance: number;
    paidPercent: number;
    nextDue: string | null;
}

interface Transaction {
    id: string;
    date: string;
    description: string;
    project: string;
    category: ExpenseCategory | 'Payment';
    amount: number;
    type: 'income' | 'expense';
}

interface Props {
    userName?: string;
    monthLabel?: string;
    todo?: { missingReceipts: number; expensesThisMonth: number; largestExpense: Transaction | null };
    stats?: { cashIn: number; cashOut: number; net: number; outstanding: number; outstandingCount: number };
    cashFlow?: { month: string; cashIn: number; cashOut: number }[];
    categories?: { name: ExpenseCategory; amount: number; percentage: number }[];
    projects?: Project[];
    outstandingBalances?: Project[];
    transactions?: Transaction[];
}

const categoryColors: Record<ExpenseCategory, string> = {
    Materials: '#171717',
    Fabrication: '#facc15',
    'Equipment rental': '#3b82f6',
    Labor: '#16a34a',
    Transportation: '#dc2626',
};

const formatDate = (value: string | null) =>
    value
        ? new Date(`${value}T00:00:00`).toLocaleDateString('en-PH', { month: 'short', day: 'numeric', year: 'numeric' })
        : '—';

const formatCurrency = (amount: number) =>
    `₱${Math.abs(amount).toLocaleString('en-PH', {
        minimumFractionDigits: amount % 1 === 0 ? 0 : 2,
        maximumFractionDigits: 2,
    })}`;

// "₱40M", "₱887K" for chart labels.
const compactCurrency = (amount: number) =>
    '₱' + new Intl.NumberFormat('en-PH', { notation: 'compact', maximumFractionDigits: 1 }).format(amount);

export default function Dashboard({
    userName = 'Bookkeeper',
    monthLabel = '',
    todo = { missingReceipts: 0, expensesThisMonth: 0, largestExpense: null },
    stats = { cashIn: 0, cashOut: 0, net: 0, outstanding: 0, outstandingCount: 0 },
    cashFlow = [],
    categories = [],
    projects = [],
    outstandingBalances = [],
    transactions = [],
}: Props) {
    const chartMax = Math.max(1, ...cashFlow.flatMap((m) => [m.cashIn, m.cashOut]));

    const [activeFilter, setActiveFilter] = useState('All');
    const [showAll, setShowAll] = useState(false);

    // Things the Bookkeeper should act on, most important first.
    const attention = [
        todo.missingReceipts > 0 && {
            text: `${todo.missingReceipts} ${todo.missingReceipts === 1 ? 'expense has' : 'expenses have'} no receipt attached.`,
            action: 'Attach receipts',
            href: '/bookkeeper/expenses',
        },
        todo.largestExpense && todo.largestExpense.amount >= 1_000_000 && {
            text: `"${todo.largestExpense.description}" is ${formatCurrency(todo.largestExpense.amount)}. If that's a typo (extra zeros), fix it.`,
            action: 'Check it',
            href: '/bookkeeper/expenses',
        },
        todo.expensesThisMonth === 0 && {
            text: `No expenses recorded for ${monthLabel} yet.`,
            action: 'Record one',
            href: '/bookkeeper/expenses?new=1',
        },
    ].filter(Boolean) as { text: string; action: string; href: string }[];

    const filteredProjects = projects.filter(
        (project) =>
            activeFilter === 'All' || project.status === activeFilter,
    );

    const displayedTransactions = showAll
        ? transactions
        : transactions.slice(0, 4);

    return (
        <BookkeeperLayout>
            <Head title="Bookkeeper Dashboard" />

            <main className="flex flex-col gap-5">
                <header className="flex flex-col justify-between gap-4 lg:flex-row lg:items-start">
                    <div>
                        <p className="text-xs text-neutral-500">
                            {new Date().toLocaleDateString('en-PH', { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' })}
                        </p>
                        <h1 className="mt-1 text-2xl font-bold text-neutral-900">
                            Welcome back, {userName}
                        </h1>
                        <p className="mt-1 text-sm text-neutral-500">
                            Financial overview of GR3AT A's projects.
                        </p>
                    </div>

                    <div className="w-full rounded-xl border border-neutral-200 bg-white p-3 lg:max-w-sm">
                        <p className="text-[11px] font-bold text-neutral-900">Needs your attention</p>
                        {attention.length === 0 ? (
                            <p className="mt-1 text-[11px] text-green-700">✓ All caught up</p>
                        ) : (
                            <ul className="mt-1.5 flex flex-col gap-1.5">
                                {attention.map((item) => (
                                    <li key={item.text} className="flex items-center justify-between gap-2 rounded-md bg-orange-50 px-2 py-1.5">
                                        <span className="text-[10px] leading-snug text-neutral-700">⚠ {item.text}</span>
                                        <Link
                                            href={item.href}
                                            className="whitespace-nowrap text-[10px] font-semibold text-orange-800 hover:underline"
                                        >
                                            {item.action} →
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>
                </header>

                <section className="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <StatCard
                        label="Cash In"
                        value={formatCurrency(stats.cashIn)}
                        description={`Verified customer payments · ${monthLabel}`}
                        color="#facc15"
                        href="/bookkeeper/financial-reports"
                    />

                    <StatCard
                        label="Cash Out"
                        value={formatCurrency(stats.cashOut)}
                        description={`Recorded expenses · ${monthLabel}`}
                        color="#171717"
                        href="/bookkeeper/expenses"
                    />

                    <StatCard
                        label="Net Cash Flow"
                        value={`${stats.net < 0 ? '−' : ''}${formatCurrency(stats.net)}`}
                        description={stats.net < 0 ? 'More went out than came in this month' : 'Cash In minus Cash Out this month'}
                        color="#171717"
                        href="#cash-flow"
                    />

                    <StatCard
                        label="Outstanding Balance"
                        value={formatCurrency(stats.outstanding)}
                        description={`${stats.outstandingCount} ${stats.outstandingCount === 1 ? 'project' : 'projects'} with unpaid balances`}
                        color="#facc15"
                        href="#outstanding-balances"
                    />
                </section>

                <div className="grid grid-cols-1 gap-4 xl:grid-cols-12">
                    <section
                        id="cash-flow"
                        className="scroll-mt-6 rounded-xl border border-neutral-200 bg-white p-4 xl:col-span-8"
                    >
                        <div className="mb-5 flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <h2 className="text-sm font-bold text-neutral-900">
                                    Cash flow
                                </h2>
                                <p className="mt-1 text-xs text-neutral-500">
                                    Last 6 months. Yellow = payments received, black = expenses
                                </p>
                            </div>

                            <div className="flex gap-3 text-[10px] text-neutral-600">
                                <span className="flex items-center gap-1">
                                    <span className="size-2 rounded-full bg-yellow-400" />
                                    Cash In
                                </span>
                                <span className="flex items-center gap-1">
                                    <span className="size-2 rounded-full bg-neutral-900" />
                                    Cash Out
                                </span>
                            </div>
                        </div>

                        <div className="flex h-52 items-end justify-around gap-3 border-b border-neutral-100 px-2">
                            {cashFlow.map((item) => (
                                <div
                                    key={item.month}
                                    className="flex h-full flex-1 items-end justify-center gap-2"
                                >
                                    <div className="flex flex-col items-center gap-1">
                                        <span className="text-[9px] text-neutral-500">
                                            {compactCurrency(item.cashIn)}
                                        </span>
                                        <div
                                            className="w-8 rounded-t-md bg-yellow-400"
                                            style={{
                                                height: `${item.cashIn > 0 ? Math.max(3, (item.cashIn / chartMax) * 145) : 0}px`,
                                            }}
                                        />
                                    </div>

                                    <div className="flex flex-col items-center gap-1">
                                        <span className="text-[9px] text-neutral-500">
                                            {compactCurrency(item.cashOut)}
                                        </span>
                                        <div
                                            className="w-8 rounded-t-md bg-neutral-900"
                                            style={{
                                                height: `${item.cashOut > 0 ? Math.max(3, (item.cashOut / chartMax) * 145) : 0}px`,
                                            }}
                                        />
                                    </div>
                                </div>
                            ))}
                        </div>

                        <div className="mt-2 flex justify-around text-[10px] text-neutral-500">
                            {cashFlow.map((item) => (
                                <span key={item.month}>{item.month}</span>
                            ))}
                        </div>
                    </section>

                    <section className="rounded-xl border border-neutral-200 bg-white p-4 xl:col-span-4">
                        <h2 className="text-sm font-bold text-neutral-900">
                            Expenses by category
                        </h2>
                        <p className="mt-1 text-xs text-neutral-500">
                            {monthLabel}
                        </p>

                        <div className="mt-5 flex flex-col gap-4">
                            {categories.length === 0 && <EmptyState text="No expenses recorded this month." />}
                            {categories.map((item) => (
                                <CategoryItem
                                    key={item.name}
                                    label={item.name}
                                    amount={formatCurrency(item.amount)}
                                    percentage={`${item.percentage}%`}
                                />
                            ))}
                        </div>

                        <div className="mt-5 rounded-lg bg-yellow-50 p-3">
                            <p className="text-xs text-neutral-600">
                                Total expenses
                            </p>
                            <p className="mt-1 text-xl font-bold text-neutral-900">
                                {formatCurrency(stats.cashOut)}
                            </p>
                        </div>
                    </section>
                </div>

                <section className="rounded-xl border border-neutral-200 bg-white p-4">
                    <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h2 className="text-sm font-bold text-neutral-900">
                                Project finances
                            </h2>
                            <p className="mt-1 text-xs text-neutral-500">
                                Financial records for assigned projects
                            </p>
                        </div>

                        <div className="flex gap-1">
                            {['All', 'Ongoing', 'Completed'].map((filter) => (
                                <button
                                    key={filter}
                                    type="button"
                                    onClick={() => setActiveFilter(filter)}
                                    className={`rounded-lg px-3 py-2 text-[10px] font-semibold ${
                                        activeFilter === filter
                                            ? 'bg-yellow-400 text-neutral-900'
                                            : 'bg-neutral-100 text-neutral-600 hover:bg-neutral-200'
                                    }`}
                                >
                                    {filter}
                                </button>
                            ))}
                        </div>
                    </div>

                    {filteredProjects.length === 0 ? (
                        <EmptyState text="No project records available." />
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[650px] text-left">
                                <thead>
                                    <tr className="border-b border-neutral-100 bg-neutral-50 text-[11px] text-neutral-500">
                                        <th className="px-3 py-3 font-medium">Project</th>
                                        <th className="px-3 py-3 font-medium">Status</th>
                                        <th className="px-3 py-3 font-medium">Billed</th>
                                        <th className="px-3 py-3 font-medium">Paid</th>
                                        <th className="px-3 py-3 font-medium">Expenses</th>
                                        <th className="px-3 py-3 font-medium">Net</th>
                                    </tr>
                                </thead>

                                <tbody>
                                    {filteredProjects.map((project) => (
                                        <tr
                                            key={project.id}
                                            className="border-b border-neutral-100 last:border-0 hover:bg-neutral-50"
                                        >
                                            <td className="px-3 py-3">
                                                <p className="text-xs font-semibold text-neutral-900">
                                                    {project.name}
                                                </p>
                                                <p className="mt-1 text-[10px] text-neutral-500">
                                                    {project.code} · {formatDate(project.eventDate)}
                                                </p>
                                            </td>

                                            <td className="px-3 py-3">
                                                <span
                                                    className={`rounded-full px-2 py-1 text-[10px] font-semibold ${
                                                        project.status === 'Ongoing'
                                                            ? 'bg-yellow-100 text-yellow-800'
                                                            : 'bg-neutral-100 text-neutral-700'
                                                    }`}
                                                >
                                                    {project.status}
                                                </span>
                                            </td>

                                            <td className="px-3 py-3 text-xs text-neutral-600">
                                                {formatCurrency(project.billed)}
                                            </td>

                                            <td className="px-3 py-3 text-xs text-neutral-600">
                                                {formatCurrency(project.paid)}
                                            </td>

                                            <td className="px-3 py-3 text-xs text-neutral-600">
                                                {formatCurrency(project.expenses)}
                                            </td>

                                            <td className="px-3 py-3 text-xs font-semibold text-neutral-900">
                                                {formatCurrency(project.net)}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>

                <div className="grid grid-cols-1 gap-4 xl:grid-cols-12">
                    <section
                        id="outstanding-balances"
                        className="scroll-mt-6 rounded-xl border border-neutral-200 bg-white p-4 xl:col-span-5"
                    >
                        <h2 className="text-sm font-bold text-neutral-900">
                            Outstanding balances
                        </h2>
                        <p className="mt-1 text-xs text-neutral-500">
                            Projects with remaining customer payments
                        </p>

                        <div className="mt-4 flex flex-col gap-4">
                            {outstandingBalances.length === 0 && <EmptyState text="No unpaid balances." />}
                            {outstandingBalances.map((item) => (
                                <div key={item.id}>
                                    <div className="flex justify-between gap-2">
                                        <p className="text-xs font-semibold text-neutral-800">
                                            {item.name}
                                        </p>
                                        <p className="whitespace-nowrap text-xs font-bold text-neutral-900">
                                            {formatCurrency(item.balance)}
                                        </p>
                                    </div>

                                    <p className="mt-1 text-[10px] text-neutral-500">
                                        {item.paidPercent}% paid{item.nextDue ? ` · Due ${formatDate(item.nextDue)}` : ''}
                                    </p>
                                </div>
                            ))}
                        </div>
                    </section>

                    <section className="rounded-xl border border-neutral-200 bg-white p-4 xl:col-span-7">
                        <div className="mb-4 flex items-center justify-between">
                            <div>
                                <h2 className="text-sm font-bold text-neutral-900">
                                    Recent transactions
                                </h2>
                                <p className="mt-1 text-xs text-neutral-500">
                                    Latest recorded payments and expenses
                                </p>
                            </div>

                            <Link
                                href="/bookkeeper/expenses"
                                className="text-xs font-semibold text-neutral-800 underline decoration-yellow-500 underline-offset-4 hover:text-yellow-700"
                            >
                                View all
                            </Link>
                        </div>

                        <div className="flex flex-col">
                            {transactions.length === 0 && <EmptyState text="No payments or expenses recorded yet." />}
                            {displayedTransactions.map((transaction) => (
                                <div
                                    key={transaction.id}
                                    className="flex flex-col gap-2 border-b border-neutral-100 py-3 last:border-0 sm:flex-row sm:items-center sm:justify-between"
                                >
                                    <div className="min-w-0">
                                        <p className="text-xs font-semibold text-neutral-800">
                                            {transaction.description}
                                        </p>
                                        <p className="mt-1 text-[10px] text-neutral-500">
                                            {transaction.project} · {formatDate(transaction.date)}
                                        </p>
                                    </div>

                                    <div className="flex items-center justify-between gap-3 sm:justify-end">
                                        <span
                                            className="rounded-full px-2 py-1 text-[9px] font-medium"
                                            style={{
                                                backgroundColor:
                                                    transaction.type === 'income'
                                                        ? '#fef3c7'
                                                        : `${categoryColors[transaction.category as ExpenseCategory]}20`,
                                                color:
                                                    transaction.type === 'income'
                                                        ? '#854d0e'
                                                        : categoryColors[transaction.category as ExpenseCategory],
                                            }}
                                        >
                                            {transaction.category}
                                        </span>

                                        <span className={`text-xs font-bold ${transaction.type === 'income' ? 'text-green-700' : 'text-red-600'}`}>
                                            {transaction.type === 'expense' ? '−' : '+'}
                                            {formatCurrency(transaction.amount)}
                                        </span>
                                    </div>
                                </div>
                            ))}
                        </div>
                    </section>
                </div>
            </main>
        </BookkeeperLayout>
    );
}

function StatCard({
    label,
    value,
    description,
    color,
    href,
}: {
    label: string;
    value: string;
    description: string;
    color: string;
    href: string;
}) {
    return (
        <a
            href={href}
            className="block rounded-xl border border-neutral-200 bg-white p-4 transition-all duration-200 hover:-translate-y-1 hover:border-yellow-400 hover:shadow-md focus:outline-none focus:ring-2 focus:ring-yellow-400"
        >
            <p className="text-xs text-neutral-500">{label}</p>
            <p className="mt-3 text-2xl font-bold text-neutral-900">
                {value}
            </p>
            <p className="mt-2 text-[10px] text-neutral-500">
                {description}
            </p>
            <div
                className="mt-3 h-1 w-10 rounded-full"
                style={{ backgroundColor: color }}
            />
        </a>
    );
}

function CategoryItem({
    label,
    amount,
    percentage,
}: {
    label: ExpenseCategory;
    amount: string;
    percentage: string;
}) {
    return (
        <div>
            <div className="flex items-center justify-between">
                <p className="text-xs font-medium text-neutral-700">
                    {label}
                </p>
                <p className="text-xs font-semibold text-neutral-900">
                    {amount}
                </p>
            </div>

            <div className="mt-2 flex items-center gap-2">
                <div className="h-1.5 flex-1 rounded-full bg-neutral-100">
                    <div
                        className="h-full rounded-full"
                        style={{
                            width: percentage,
                            backgroundColor: categoryColors[label],
                        }}
                    />
                </div>
                <span className="w-8 text-right text-[10px] text-neutral-500">
                    {percentage}
                </span>
            </div>
        </div>
    );
}

function EmptyState({ text }: { text: string }) {
    return (
        <div className="rounded-lg bg-neutral-50 px-4 py-8 text-center">
            <p className="text-xs text-neutral-500">{text}</p>
        </div>
    );
}