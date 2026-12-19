import { X } from 'lucide-react';
import { useEffect, useState } from 'react';
import { cx } from '@/components/dashboard/ui';
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';
import { Skeleton } from '@/components/ui/skeleton';
import type { Expense, HistoryEntry } from './types';

/*
 * An expense's change history: who did what and when, newest first, with old and new values.
 * Loaded only when the pop-up opens.
 */

/** "2026-12-13 15:42" → "Dec 13, 2026, 3:42 PM" */
function stamp(at: string) {
    const [date, time = '00:00'] = at.split(' ');
    const [y, m, d] = date.split('-').map(Number);
    const [h, min] = time.split(':').map(Number);
    return new Date(y, m - 1, d, h, min).toLocaleString('en-US', { month: 'short', day: 'numeric', year: 'numeric', hour: 'numeric', minute: '2-digit' });
}

export default function ExpenseHistory({ expense, onClose }: { expense: Expense | null; onClose: () => void }) {
    const [entries, setEntries] = useState<HistoryEntry[] | null>(null);
    const [failed, setFailed] = useState(false);

    useEffect(() => {
        if (!expense) return;

        const controller = new AbortController();
        setEntries(null);
        setFailed(false);

        fetch(`/project-expenses/${expense.id}/history`, { headers: { Accept: 'application/json' }, credentials: 'same-origin', signal: controller.signal })
            .then((r) => (r.ok ? r.json() : Promise.reject(new Error(String(r.status)))))
            .then((body: { history: HistoryEntry[] }) => setEntries(body.history))
            .catch((e: Error) => e.name !== 'AbortError' && setFailed(true));

        return () => controller.abort();
    }, [expense]);

    return (
        <Dialog open={expense !== null} onOpenChange={(o) => !o && onClose()}>
            <DialogContent
                className={cx(
                    'flex max-h-[85vh] flex-col gap-0 overflow-hidden p-0 sm:max-w-md [&>button:last-child]:hidden',
                    'max-sm:inset-0 max-sm:h-dvh max-sm:max-h-none max-sm:w-screen max-sm:max-w-none max-sm:translate-x-0 max-sm:translate-y-0 max-sm:rounded-none max-sm:border-0 max-sm:data-[state=closed]:zoom-out-100 max-sm:data-[state=open]:zoom-in-100',
                )}
            >
                <div className="flex shrink-0 items-start gap-3 border-b border-black/10 px-5 py-4">
                    <div className="min-w-0 flex-1">
                        <DialogTitle className="text-lg font-bold text-ink">Change history</DialogTitle>
                        <DialogDescription className="mt-0.5 truncate text-xs text-ink-soft">{expense?.description ?? ' '}</DialogDescription>
                    </div>
                    <button
                        type="button"
                        aria-label="Close"
                        onClick={onClose}
                        className="inline-flex size-9 shrink-0 items-center justify-center rounded-lg border border-black/15 bg-white text-ink transition hover:border-gold"
                    >
                        <X className="size-4" />
                    </button>
                </div>

                <div className="flex-1 overflow-y-auto p-5">
                    {failed ? (
                        <p className="text-sm text-red-700">The history could not be loaded. Close this and try again.</p>
                    ) : entries === null ? (
                        <div className="grid gap-4">
                            {[0, 1, 2].map((i) => (
                                <div key={i} className="grid gap-1.5 border-l-2 border-black/10 pl-3">
                                    <Skeleton className="h-4 w-28" />
                                    <Skeleton className="h-3 w-44" />
                                </div>
                            ))}
                        </div>
                    ) : (
                        <ol className="grid gap-4 text-sm">
                            {entries.map((h, i) => (
                                <li key={i} className={cx('border-l-2 pl-3', i === entries.length - 1 ? 'border-black/15' : 'border-gold')}>
                                    <p className="font-bold text-ink">{h.label}</p>
                                    <p className="text-xs text-ink-soft">
                                        {stamp(h.at)} · {h.by}
                                    </p>
                                    {h.changes.map((c) => (
                                        <p key={c.field} className="mt-1 break-words text-ink">
                                            {c.field}:{' '}
                                            {c.old !== null && (
                                                <>
                                                    <span className="text-ink-soft line-through">{c.old}</span> →{' '}
                                                </>
                                            )}
                                            {c.new ?? '—'}
                                        </p>
                                    ))}
                                </li>
                            ))}
                        </ol>
                    )}
                </div>
            </DialogContent>
        </Dialog>
    );
}
