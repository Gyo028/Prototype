import type { ReactNode } from 'react';
import { cx, selectClass } from '@/components/dashboard/ui';

/*
 * Parts shared by the Owner's and the Project Manager's dashboards: the panel card, its
 * title row, the statement under a chart, and the period switch.
 */

export const overviewCard =
    'min-w-0 rounded-2xl border border-black/10 bg-white p-5 shadow-sm md:p-6';

export function PanelTitle({
    title,
    aside,
}: {
    title: ReactNode;
    aside?: ReactNode;
}) {
    return (
        <div className="mb-4 flex flex-wrap items-center justify-between gap-2">
            <h2 className="text-ink text-lg font-bold">{title}</h2>
            {aside && <div className="text-ink-soft text-xs">{aside}</div>}
        </div>
    );
}

/** The sentences under a chart, written on the server from the chart's own figures. */
export function Statement({ children }: { children: ReactNode }) {
    return (
        <p className="text-ink-soft mt-5 border-t border-black/10 pt-4 text-sm leading-relaxed">
            {children}
        </p>
    );
}

export type PeriodOption = { value: string; label: string };

/** Month / Quarter (/ Year) buttons and the period select. Changing the type picks its newest period. */
export function PeriodSwitch<T extends string>({
    types,
    type,
    value,
    options,
    onChange,
    selectId,
    compact = false,
}: {
    types: { value: T; label: string }[];
    type: T;
    value: string;
    options: Record<T, PeriodOption[]>;
    onChange: (type: T, value: string) => void;
    selectId: string;
    compact?: boolean;
}) {
    const changeType = (next: T) => {
        if (next === type) return;
        const first = options[next]?.[0];
        if (first) onChange(next, first.value);
    };

    return (
        <div className="flex flex-wrap items-center gap-2">
            <div
                role="radiogroup"
                aria-label="Period type"
                className="flex gap-1 rounded-lg bg-black/[0.06] p-1"
            >
                {types.map((t) => (
                    <button
                        key={t.value}
                        type="button"
                        role="radio"
                        aria-checked={type === t.value}
                        onClick={() => changeType(t.value)}
                        className={cx(
                            'rounded-md font-semibold transition',
                            compact
                                ? 'px-2.5 py-1 text-xs'
                                : 'px-3 py-1.5 text-sm',
                            type === t.value
                                ? 'bg-white text-ink shadow-sm'
                                : 'text-ink-soft hover:text-ink',
                        )}
                    >
                        {t.label}
                    </button>
                ))}
            </div>
            <label htmlFor={selectId} className="sr-only">
                {types.find((t) => t.value === type)?.label}
            </label>
            <select
                id={selectId}
                value={value}
                onChange={(e) => onChange(type, e.target.value)}
                className={cx(
                    selectClass,
                    compact ? 'h-8! w-44! text-xs' : 'w-56!',
                )}
            >
                {(options[type] ?? []).map((o) => (
                    <option key={o.value} value={o.value}>
                        {o.label}
                    </option>
                ))}
            </select>
        </div>
    );
}
