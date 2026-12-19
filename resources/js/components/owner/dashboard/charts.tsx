import { useLayoutEffect, useRef, useState } from 'react';
import type { PointerEvent } from 'react';
import { cx } from '@/components/dashboard/ui';
import { peso, pesoShort } from './types';
import type { ProjectStages, TrendMonth } from './types';

/*
 * The Owner dashboard's charts, drawn as plain SVG (no chart library): a line chart for the
 * cash flow, donuts for parts of a whole, a meter for the collection rate and bars for the
 * projects by stage. Each has a text version for screen readers.
 */

export const CASH_IN_COLOR = '#C9A013';
export const CASH_OUT_COLOR = '#555555';

/** Slices in this order; a slice's colour follows its category, never its size. */
export const SLICE_COLORS = [
    '#C9A013',
    '#8B6914',
    '#475569',
    '#E8D5A0',
    '#A3A3A3',
];

/** The element's width, kept up to date as the page resizes. */
function useWidth<T extends HTMLElement>() {
    const ref = useRef<T>(null);
    const [width, setWidth] = useState(0);

    useLayoutEffect(() => {
        const el = ref.current;
        if (!el) return;
        setWidth(el.clientWidth);
        const observer = new ResizeObserver(([entry]) =>
            setWidth(entry.contentRect.width),
        );
        observer.observe(el);

        return () => observer.disconnect();
    }, []);

    return [ref, width] as const;
}

/** A round axis top and its step, e.g. 412,500 → 500,000 in steps of 125,000. */
function niceScale(max: number, ticks = 4) {
    if (max <= 0) return { top: 1000 * ticks, step: 1000 };
    const raw = max / ticks;
    const power = 10 ** Math.floor(Math.log10(raw));
    const step =
        [1, 2, 2.5, 5, 10].map((m) => m * power).find((s) => s >= raw) ??
        10 * power;

    return { top: step * ticks, step };
}

/* ---------------- Cash flow: line chart ---------------- */

export function CashFlowChart({ months }: { months: TrendMonth[] }) {
    const [ref, width] = useWidth<HTMLDivElement>();
    const [hover, setHover] = useState<number | null>(null);

    const height = 230;
    const pad = { top: 12, right: 14, bottom: 28, left: 56 };
    const plotW = Math.max(width - pad.left - pad.right, 0);
    const plotH = height - pad.top - pad.bottom;
    const { top, step } = niceScale(
        Math.max(0, ...months.flatMap((m) => [m.cashIn, m.cashOut])),
    );

    const x = (i: number) =>
        pad.left +
        (months.length === 1 ? plotW / 2 : (i * plotW) / (months.length - 1));
    const y = (v: number) => pad.top + plotH - (v / top) * plotH;
    const line = (key: 'cashIn' | 'cashOut') =>
        months.map((m, i) => `${i ? 'L' : 'M'}${x(i)},${y(m[key])}`).join(' ');
    const area = `${line('cashIn')} L${x(months.length - 1)},${y(0)} L${x(0)},${y(0)} Z`;

    const onMove = (e: PointerEvent<SVGRectElement>) => {
        const box = e.currentTarget.getBoundingClientRect();
        const pos = e.clientX - box.left;
        const i =
            months.length === 1
                ? 0
                : Math.round((pos / box.width) * (months.length - 1));
        setHover(Math.min(Math.max(i, 0), months.length - 1));
    };

    const hovered = hover === null ? null : months[hover];

    return (
        <div>
            <div className="text-ink-soft mb-2 flex flex-wrap gap-4 text-xs">
                <span className="flex items-center gap-1.5">
                    <span
                        className="inline-block w-4 border-t-2"
                        style={{ borderColor: CASH_IN_COLOR }}
                    />
                    Cash in
                </span>
                <span className="flex items-center gap-1.5">
                    <span
                        className="inline-block w-4 border-t-2 border-dashed"
                        style={{ borderColor: CASH_OUT_COLOR }}
                    />
                    Cash out
                </span>
            </div>

            <div ref={ref} className="relative" style={{ height }}>
                {width > 0 && (
                    <svg
                        width={width}
                        height={height}
                        role="img"
                        aria-label={`Line chart of cash in and cash out per month, ${months[0]?.fullLabel} to ${months[months.length - 1]?.fullLabel}`}
                    >
                        {Array.from({ length: 5 }, (_, t) => (
                            <g key={t}>
                                <line
                                    x1={pad.left}
                                    x2={width - pad.right}
                                    y1={y(t * step)}
                                    y2={y(t * step)}
                                    stroke={t === 0 ? '#c2c2c2' : '#ececec'}
                                />
                                <text
                                    x={pad.left - 8}
                                    y={y(t * step)}
                                    dy="0.32em"
                                    textAnchor="end"
                                    fontSize={11}
                                    fill="#555555"
                                >
                                    {pesoShort(t * step)}
                                </text>
                            </g>
                        ))}

                        {months.map((m, i) => (
                            <text
                                key={m.key}
                                x={x(i)}
                                y={height - 8}
                                textAnchor="middle"
                                fontSize={11}
                                fill="#555555"
                            >
                                {m.label}
                            </text>
                        ))}

                        {hover !== null && (
                            <line
                                x1={x(hover)}
                                x2={x(hover)}
                                y1={pad.top}
                                y2={y(0)}
                                stroke="#c2c2c2"
                            />
                        )}

                        <path d={area} fill={CASH_IN_COLOR} opacity={0.1} />
                        <path
                            d={line('cashOut')}
                            fill="none"
                            stroke={CASH_OUT_COLOR}
                            strokeWidth={2}
                            strokeDasharray="3 4"
                            strokeLinecap="round"
                            strokeLinejoin="round"
                        />
                        <path
                            d={line('cashIn')}
                            fill="none"
                            stroke={CASH_IN_COLOR}
                            strokeWidth={2}
                            strokeLinecap="round"
                            strokeLinejoin="round"
                        />

                        {months.map((m, i) => (
                            <g key={m.key}>
                                <circle
                                    cx={x(i)}
                                    cy={y(m.cashOut)}
                                    r={hover === i ? 4.5 : 3.5}
                                    fill={CASH_OUT_COLOR}
                                    stroke="#fff"
                                    strokeWidth={2}
                                />
                                <circle
                                    cx={x(i)}
                                    cy={y(m.cashIn)}
                                    r={hover === i ? 4.5 : 3.5}
                                    fill={CASH_IN_COLOR}
                                    stroke="#fff"
                                    strokeWidth={2}
                                />
                            </g>
                        ))}

                        <rect
                            x={pad.left}
                            y={pad.top}
                            width={plotW}
                            height={plotH}
                            fill="transparent"
                            onPointerMove={onMove}
                            onPointerLeave={() => setHover(null)}
                        />
                    </svg>
                )}

                {hovered && hover !== null && (
                    <div
                        className="pointer-events-none absolute z-10 min-w-40 rounded-lg border border-black/10 bg-white px-3 py-2 text-xs shadow-md"
                        style={{
                            top: 4,
                            left: Math.min(
                                Math.max(x(hover) - 80, 0),
                                Math.max(width - 170, 0),
                            ),
                        }}
                    >
                        <p className="text-ink font-bold">
                            {hovered.fullLabel}
                        </p>
                        <p className="text-ink-soft mt-1 flex justify-between gap-3">
                            Cash in{' '}
                            <span className="text-ink font-semibold">
                                {peso(hovered.cashIn)}
                            </span>
                        </p>
                        <p className="text-ink-soft flex justify-between gap-3">
                            Cash out{' '}
                            <span className="text-ink font-semibold">
                                {peso(hovered.cashOut)}
                            </span>
                        </p>
                        <p className="text-ink-soft mt-1 flex justify-between gap-3 border-t border-black/10 pt-1">
                            Net{' '}
                            <span className="text-ink font-semibold">
                                {peso(hovered.cashIn - hovered.cashOut)}
                            </span>
                        </p>
                    </div>
                )}
            </div>

            <table className="sr-only">
                <caption>Cash in and cash out per month</caption>
                <thead>
                    <tr>
                        <th>Month</th>
                        <th>Cash in</th>
                        <th>Cash out</th>
                    </tr>
                </thead>
                <tbody>
                    {months.map((m) => (
                        <tr key={m.key}>
                            <td>{m.fullLabel}</td>
                            <td>{peso(m.cashIn)}</td>
                            <td>{peso(m.cashOut)}</td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

/* ---------------- Parts of a whole: donut ---------------- */

export function Donut({
    items,
    total,
    centerLabel,
    emptyText,
}: {
    items: { label: string; amount: number }[];
    total: number;
    centerLabel: string;
    emptyText: string;
}) {
    const size = 148;
    const stroke = 20;
    const r = (size - stroke) / 2;
    const circumference = 2 * Math.PI * r;
    const used = items.filter((i) => i.amount > 0).length;
    const gap = used > 1 ? 2 : 0;

    let offset = 0;
    const slices = items.map((item, i) => {
        const length = total > 0 ? (item.amount / total) * circumference : 0;
        const slice = {
            ...item,
            color: SLICE_COLORS[i % SLICE_COLORS.length],
            dash: Math.max(length - gap, 0),
            offset,
        };
        offset += length;

        return slice;
    });

    const share = (amount: number) => {
        if (total <= 0) return '0%';
        const p = Math.round((amount / total) * 100);

        return amount > 0 && p < 1 ? '<1%' : `${p}%`;
    };

    return (
        <div className="flex flex-col items-center gap-5 sm:flex-row sm:items-center">
            <div
                className="relative shrink-0"
                style={{ width: size, height: size }}
            >
                <svg
                    width={size}
                    height={size}
                    viewBox={`0 0 ${size} ${size}`}
                    role="img"
                    aria-label={`${centerLabel}: ${items.map((i) => `${i.label} ${share(i.amount)}`).join(', ')}`}
                >
                    <circle
                        cx={size / 2}
                        cy={size / 2}
                        r={r}
                        fill="none"
                        stroke="#efefef"
                        strokeWidth={stroke}
                    />
                    {total > 0 &&
                        slices.map(
                            (s) =>
                                s.dash > 0 && (
                                    <circle
                                        key={s.label}
                                        cx={size / 2}
                                        cy={size / 2}
                                        r={r}
                                        fill="none"
                                        stroke={s.color}
                                        strokeWidth={stroke}
                                        strokeDasharray={`${s.dash} ${circumference - s.dash}`}
                                        strokeDashoffset={-s.offset}
                                        transform={`rotate(-90 ${size / 2} ${size / 2})`}
                                    />
                                ),
                        )}
                </svg>
                <div className="absolute inset-0 flex flex-col items-center justify-center text-center">
                    <span className="text-ink-soft text-[11px]">
                        {centerLabel}
                    </span>
                    <span className="text-ink text-sm font-bold">
                        {total > 0 ? pesoShort(total) : '₱0'}
                    </span>
                </div>
            </div>

            {total > 0 ? (
                <ul className="w-full min-w-0 flex-1 space-y-2 text-sm">
                    {slices.map((s) => (
                        <li key={s.label} className="flex items-center gap-2">
                            <span
                                className="size-2.5 shrink-0 rounded-sm"
                                style={{ background: s.color }}
                            />
                            <span className="text-ink min-w-0 flex-1 truncate">
                                {s.label}
                            </span>
                            <span className="text-ink-soft tabular-nums">
                                {peso(s.amount)}
                            </span>
                            <span className="text-ink w-10 text-right font-semibold tabular-nums">
                                {share(s.amount)}
                            </span>
                        </li>
                    ))}
                </ul>
            ) : (
                <p className="text-ink-soft text-sm">{emptyText}</p>
            )}
        </div>
    );
}

/* ---------------- Collection rate: meter ---------------- */

export function Meter({
    rate,
    collected,
    unpaid,
}: {
    rate: number;
    collected: number;
    unpaid: number;
}) {
    return (
        <div>
            <div
                className="h-3 overflow-hidden rounded-full bg-black/[0.07]"
                role="meter"
                aria-valuemin={0}
                aria-valuemax={100}
                aria-valuenow={rate}
                aria-label="Share of billed amount collected"
            >
                <div
                    className="h-full rounded-full"
                    style={{ width: `${rate}%`, background: CASH_IN_COLOR }}
                />
            </div>
            <div className="text-ink-soft mt-2 flex flex-wrap justify-between gap-2 text-xs">
                <span>
                    Collected{' '}
                    <span className="text-ink font-semibold">
                        {peso(collected)}
                    </span>
                </span>
                <span>
                    Unpaid{' '}
                    <span className="text-ink font-semibold">
                        {peso(unpaid)}
                    </span>
                </span>
            </div>
        </div>
    );
}

/* ---------------- Projects by stage: bars ---------------- */

export function StageBars({ stages }: { stages: ProjectStages['stages'] }) {
    const max = Math.max(1, ...stages.map((s) => s.count));

    return (
        <ul className="space-y-2" aria-label="Projects by stage">
            {stages.map((s) => (
                <li
                    key={s.label}
                    className="grid grid-cols-[96px_minmax(0,1fr)_28px] items-center gap-3 text-sm sm:grid-cols-[110px_minmax(0,1fr)_28px]"
                >
                    <span className="text-ink-soft truncate">{s.label}</span>
                    <span className="h-2.5 overflow-hidden rounded-full bg-black/[0.06]">
                        <span
                            className={cx(
                                'block h-full rounded-full',
                                s.phase === 'closed' &&
                                    s.label === 'Cancelled' &&
                                    'bg-black/25',
                            )}
                            style={{
                                width: `${(s.count / max) * 100}%`,
                                background:
                                    s.label === 'Cancelled'
                                        ? undefined
                                        : s.phase === 'closed'
                                          ? '#8B6914'
                                          : CASH_IN_COLOR,
                            }}
                        />
                    </span>
                    <span className="text-ink text-right font-semibold tabular-nums">
                        {s.count}
                    </span>
                </li>
            ))}
        </ul>
    );
}
