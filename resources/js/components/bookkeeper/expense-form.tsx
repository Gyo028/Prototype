import { useForm } from '@inertiajs/react';
import { CheckCircle2, Paperclip, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import { Field, GoldButton, OutlineButton, cx, inputClass, selectClass } from '@/components/dashboard/ui';
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';
import { PROJECTS_URL, money } from './types';
import type { Category, Expense, FolderProject, ReceiptRules } from './types';

/*
 * Add or edit one expense in a pop-up (a full-screen sheet on phones).
 * "Save and add another" keeps the form open with the same date and category, for a
 * stack of receipts from one purchase run.
 */

type Props = {
    open: boolean;
    project: FolderProject;
    /** The expense being edited, or null to add one. */
    editing: Expense | null;
    categories: { value: string; label: string }[];
    today: string;
    receiptRules: ReceiptRules;
    onClose: () => void;
};

type FormData = {
    expense_type: Category;
    amount: string;
    expense_date: string;
    description: string;
    receipt: File | null;
};

export default function ExpenseForm({ open, project, editing, categories, today, receiptRules, onClose }: Props) {
    const blank = (keep?: Pick<FormData, 'expense_type' | 'expense_date'>): FormData => ({
        expense_type: keep?.expense_type ?? ((categories[0]?.value ?? 'materials') as Category),
        expense_date: keep?.expense_date ?? today,
        amount: '',
        description: '',
        receipt: null,
    });

    const { data, setData, post, processing, errors, clearErrors } = useForm<FormData>(blank());
    const [saved, setSaved] = useState<string | null>(null);
    const fileInput = useRef<HTMLInputElement>(null);
    const description = useRef<HTMLInputElement>(null);

    // Fill the form each time it opens.
    useEffect(() => {
        if (!open) return;
        clearErrors();
        setSaved(null);
        setData(
            editing
                ? { expense_type: editing.category, amount: String(editing.amount), expense_date: editing.date, description: editing.description, receipt: null }
                : blank(),
        );
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open, editing]);

    const submit = (another: boolean) => {
        const url = editing ? `${PROJECTS_URL}/${project.id}/expenses/${editing.id}` : `${PROJECTS_URL}/${project.id}/expenses`;
        const summary = `${data.description.trim()}, ${money(Number(data.amount) || 0)}`;

        post(url, {
            forceFormData: true,
            // Keeps the pop-up open while the folder refreshes behind it.
            preserveState: true,
            preserveScroll: true,
            onSuccess: () => {
                if (!another) {
                    onClose();
                    return;
                }
                setSaved(summary);
                setData(blank({ expense_type: data.expense_type, expense_date: data.expense_date }));
                if (fileInput.current) fileInput.current.value = '';
                description.current?.focus();
            },
        });
    };

    const onSubmit = (e: FormEvent) => {
        e.preventDefault();
        submit(false);
    };

    const accept = receiptRules.types.map((t) => `.${t}`).join(',');

    return (
        <Dialog open={open} onOpenChange={(o) => !o && !processing && onClose()}>
            <DialogContent
                className={cx(
                    'flex max-h-[92vh] flex-col gap-0 overflow-hidden p-0 sm:max-w-lg [&>button:last-child]:hidden',
                    'max-sm:inset-0 max-sm:h-dvh max-sm:max-h-none max-sm:w-screen max-sm:max-w-none max-sm:translate-x-0 max-sm:translate-y-0 max-sm:rounded-none max-sm:border-0 max-sm:data-[state=closed]:zoom-out-100 max-sm:data-[state=open]:zoom-in-100',
                )}
            >
                <div className="flex shrink-0 items-start gap-3 border-b border-black/10 px-5 py-4">
                    <div className="min-w-0 flex-1">
                        <DialogTitle className="text-lg font-bold text-ink">{editing ? 'Edit expense' : 'Add expense'}</DialogTitle>
                        <DialogDescription className="mt-0.5 truncate text-xs text-ink-soft">
                            {project.code} · {project.title}
                        </DialogDescription>
                    </div>
                    <button
                        type="button"
                        aria-label="Close"
                        onClick={onClose}
                        disabled={processing}
                        className="inline-flex size-9 shrink-0 items-center justify-center rounded-lg border border-black/15 bg-white text-ink transition hover:border-gold"
                    >
                        <X className="size-4" />
                    </button>
                </div>

                <form id="expense-form" noValidate onSubmit={onSubmit} className="grid flex-1 content-start gap-4 overflow-y-auto p-5 sm:grid-cols-2">
                    {saved && (
                        <p role="status" className="flex items-start gap-2 rounded-lg border border-green-300 bg-green-50 px-3 py-2 text-sm text-green-900 sm:col-span-2">
                            <CheckCircle2 className="mt-0.5 size-4 shrink-0" />
                            <span>
                                <span className="font-bold">Saved:</span> {saved}. The date and category are kept for the next one.
                            </span>
                        </p>
                    )}

                    <Field label="Date" htmlFor="expense-date" required error={errors.expense_date}>
                        <input
                            id="expense-date"
                            type="date"
                            max={today}
                            value={data.expense_date}
                            onChange={(e) => setData('expense_date', e.target.value)}
                            className={cx(inputClass, errors.expense_date && 'border-red-500')}
                        />
                    </Field>

                    <Field label="Category" htmlFor="expense-category" required error={errors.expense_type}>
                        <select
                            id="expense-category"
                            value={data.expense_type}
                            onChange={(e) => setData('expense_type', e.target.value as Category)}
                            className={cx(selectClass, errors.expense_type && 'border-red-500')}
                        >
                            {categories.map((c) => (
                                <option key={c.value} value={c.value}>
                                    {c.label}
                                </option>
                            ))}
                        </select>
                    </Field>

                    <Field label="Amount" htmlFor="expense-amount" required error={errors.amount} className="sm:col-span-2">
                        <div className="relative">
                            <span className="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-sm text-ink-soft">₱</span>
                            <input
                                id="expense-amount"
                                type="number"
                                inputMode="decimal"
                                min="1"
                                step="0.01"
                                placeholder="0.00"
                                value={data.amount}
                                onChange={(e) => setData('amount', e.target.value)}
                                className={cx(inputClass, 'pl-7', errors.amount && 'border-red-500')}
                            />
                        </div>
                    </Field>

                    <Field label="Description" htmlFor="expense-description" required error={errors.description} className="sm:col-span-2">
                        <input
                            id="expense-description"
                            ref={description}
                            maxLength={255}
                            placeholder="e.g. Foam flowers for the backdrop"
                            value={data.description}
                            onChange={(e) => setData('description', e.target.value)}
                            className={cx(inputClass, errors.description && 'border-red-500')}
                        />
                    </Field>

                    <Field
                        label={editing?.receipt ? 'Replace receipt (optional)' : 'Receipt (optional)'}
                        htmlFor="expense-receipt"
                        error={errors.receipt}
                        className="sm:col-span-2"
                    >
                        <label
                            htmlFor="expense-receipt"
                            className={cx(
                                'flex cursor-pointer items-center gap-3 rounded-lg border-2 border-dashed px-4 py-3 text-sm transition hover:border-gold',
                                errors.receipt ? 'border-red-400' : 'border-black/15',
                            )}
                        >
                            <Paperclip className="size-4 shrink-0 text-ink-soft" />
                            <span className="min-w-0 flex-1">
                                <span className="block truncate font-semibold text-ink">
                                    {data.receipt?.name ?? (editing?.receipt ? `Current: ${editing.receipt.name}` : 'Choose a file')}
                                </span>
                                <span className="block text-xs text-ink-soft">
                                    {receiptRules.types.filter((t) => t !== 'jpeg').map((t) => t.toUpperCase()).join(', ')}, up to {receiptRules.maxMb} MB
                                </span>
                            </span>
                        </label>
                        <input
                            id="expense-receipt"
                            ref={fileInput}
                            type="file"
                            accept={accept}
                            className="sr-only"
                            onChange={(e) => setData('receipt', e.target.files?.[0] ?? null)}
                        />
                    </Field>
                </form>

                <div className="flex shrink-0 flex-wrap justify-end gap-2 border-t border-black/10 px-5 py-4">
                    <OutlineButton onClick={onClose} disabled={processing} className="border-black/15!">
                        Cancel
                    </OutlineButton>
                    {!editing && (
                        <OutlineButton onClick={() => submit(true)} disabled={processing}>
                            Save and add another
                        </OutlineButton>
                    )}
                    <GoldButton type="submit" form="expense-form" disabled={processing}>
                        {processing ? 'Saving...' : 'Save'}
                    </GoldButton>
                </div>
            </DialogContent>
        </Dialog>
    );
}
