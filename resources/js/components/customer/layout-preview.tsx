import { Maximize2 } from 'lucide-react';
import { cx } from '@/components/dashboard/ui';

/*
 * The preliminary layout canvas, used on the request form (Services & Assets),
 * on Request Details, and full screen on /customer/layout-view (a new tab).
 */

/** Where the canvas is handed to the full-screen tab. */
export const LAYOUT_VIEW_KEY = 'eventurepro.layout-view';

export type LayoutViewData = { themeName: string | null; items: PreviewItem[] };

/**
 * Opens the canvas full screen in a new tab. The data goes through this
 * browser's localStorage, so the tab shows exactly what is on screen (the
 * form's layout isn't saved anywhere yet). The open tab follows later changes.
 */
export function openLayoutView(data: LayoutViewData) {
    try {
        window.localStorage.setItem(LAYOUT_VIEW_KEY, JSON.stringify(data));
    } catch {
        // Storage can be blocked (e.g. private mode): the tab then says so.
    }
    window.open('/customer/layout-view', '_blank', 'noopener');
}

/** Keeps an open full-screen tab in step with the canvas on this page. */
export function syncLayoutView(data: LayoutViewData) {
    try {
        window.localStorage.setItem(LAYOUT_VIEW_KEY, JSON.stringify(data));
    } catch {
        // ignore
    }
}

type ZoneId = 'stage' | 'entrance' | 'entertainment' | 'dining' | 'food' | 'photo' | 'lighting';

// Database items have no spot of their own, so the name decides first (it says the
// most), then the category.
const ZONE_KEYWORDS: [RegExp, ZoneId][] = [
    [/photo|video/i, 'photo'],
    [/\b(entrance|arch|welcome|balloons?)\b/i, 'entrance'],
    [/\b(backdrop|stage|host|emcee)\b/i, 'stage'],
    [/\b(chairs?|tables?|centerpieces?|seats?|seating)\b/i, 'dining'],
    [/\b(cater\w*|buffet|food|desserts?|cakes?)\b/i, 'food'],
    [/light|lamps?|neon/i, 'lighting'],
    [/\b(dj|band|sound|music)\b/i, 'entertainment'],
];

const CATEGORY_ZONES: Record<string, ZoneId> = {
    Entertainment: 'entertainment',
    'Photo & Video': 'photo',
    Catering: 'food',
    Host: 'stage',
    Seating: 'dining',
    Tables: 'dining',
    Furniture: 'dining',
    Structures: 'stage',
    Decors: 'entrance',
    Lighting: 'lighting',
};

const zoneFor = (name: string, category: string): ZoneId =>
    ZONE_KEYWORDS.find(([pattern]) => pattern.test(name))?.[1] ?? CATEGORY_ZONES[category] ?? 'dining';

const isTable = (item: PreviewItem) => item.category === 'Tables' || /\btables?\b/i.test(item.name);
const isChair = (item: PreviewItem) => item.category === 'Seating' || /\b(chairs?|seats?|seating|stools?)\b/i.test(item.name);
const IS_CENTERPIECE = /\bcenterpieces?\b/i;

/**
 * Something to draw on the floor plan. Assets are gold, services black. The
 * quantity sets how many tables and chairs are drawn (missing: a default set).
 */
export type PreviewItem = { key: string; name: string; category: string; kind: 'asset' | 'service'; quantity?: number };

/** The most tables drawn, however many guests: the plan stays readable. */
export const MAX_TABLES = 20;
/** The most chairs drawn around one table. */
const MAX_CHAIRS_PER_TABLE = 12;
/** Drawn when the tables or chairs have no quantity (older saved layouts). */
const DEFAULT_TABLES = 10;
const DEFAULT_CHAIRS_PER_TABLE = 8;
/** Lines written in one box; the rest are counted as "+N more". */
const MAX_LINES = 4;

// The floor plan's own units. It scales to fit its box, keeping its shape.
const W = 640;
const H = 440;
const WALL = 8;
const FONT = 13;
const LINE = 17;
const CHAR = 7.4;

const truncate = (text: string, max = 26) => (text.length > max ? `${text.slice(0, max - 1)}…` : text);

/** The names written in a box, at most MAX_LINES (the last says how many more). */
function boxLines(items: PreviewItem[]): PreviewItem[] {
    if (items.length <= MAX_LINES) return items;
    const shown = items.slice(0, MAX_LINES - 1);
    return [...shown, { key: 'more', name: `+${items.length - shown.length} more`, category: '', kind: 'service' }];
}

const textWidth = (lines: PreviewItem[]) => Math.max(...lines.map((l) => truncate(l.name).length)) * CHAR;

/** "Cocktail Tables × 15" */
const withCount = (item: PreviewItem) => (item.quantity ? `${item.name} × ${item.quantity}` : item.name);

type Area = { x: number; y: number; w: number; h: number };

/** Width of the aisle down the middle, from the entrance to the stage. */
const AISLE = 56;

/**
 * Places the tables in neat rows on both sides of a centre aisle: half on
 * the left, half on the right, filled from the aisle outward and from the
 * front (stage) back. Both sides share the same rows, so they line up.
 */
function tableSpots(count: number, area: Area) {
    if (count === 0) return { spots: [], size: 0 };

    const sideW = (area.w - AISLE) / 2;
    const leftCount = Math.ceil(count / 2);
    const cols = Math.max(1, Math.min(4, Math.round(Math.sqrt((leftCount * sideW) / area.h))));
    const rows = Math.ceil(leftCount / cols);
    const cellW = sideW / cols;
    const cellH = area.h / rows;
    const middle = area.x + area.w / 2;
    const spots: { x: number; y: number }[] = [];

    [leftCount, count - leftCount].forEach((sideCount, side) => {
        const direction = side === 0 ? -1 : 1;
        for (let i = 0; i < sideCount; i++) {
            const row = Math.floor(i / cols);
            const col = i % cols; // 0 = next to the aisle
            spots.push({
                x: middle + direction * (AISLE / 2 + (col + 0.5) * cellW),
                y: area.y + (row + 0.5) * cellH,
            });
        }
    });

    return { spots, size: Math.min(cellW, cellH) };
}

/** A labelled box: horizontal text, or turned to run along a side wall. */
function ZoneBox({
    x,
    y,
    w,
    h,
    lines,
    vertical = false,
}: {
    x: number;
    y: number;
    w: number;
    h: number;
    lines: PreviewItem[];
    vertical?: boolean;
}) {
    const cx = x + w / 2;
    const cy = y + h / 2;
    const offset = ((lines.length - 1) * LINE) / 2;

    return (
        <g>
            <rect x={x} y={y} width={w} height={h} rx={3} className="fill-white stroke-ink" strokeWidth={2.5} />
            {lines.map((line, i) => (
                <text
                    key={line.key}
                    x={vertical ? cx + (i * LINE - offset) : cx}
                    y={vertical ? cy : cy + (i * LINE - offset)}
                    textAnchor="middle"
                    dominantBaseline="central"
                    transform={vertical ? `rotate(90 ${cx + (i * LINE - offset)} ${cy})` : undefined}
                    fontSize={FONT}
                    fontWeight={700}
                    className={line.key === 'more' ? 'fill-ink-soft' : line.kind === 'asset' ? 'fill-gold-dark' : 'fill-ink'}
                >
                    <title>{line.name}</title>
                    {truncate(line.name)}
                </text>
            ))}
        </g>
    );
}

/** A box's place on the plan. */
type Placed = { x: number; y: number; w: number; h: number; lines: PreviewItem[] };

/** Photo and video items each get their own box; at most this many are drawn. */
const MAX_OWN_BOXES = 6;

/** The floor plan drawn from the picked items. */
function FloorPlan({ themeName, items }: { themeName?: string | null; items: PreviewItem[] }) {
    const byZone = (zone: ZoneId) => items.filter((item) => zoneFor(item.name, item.category) === zone);

    const stage = boxLines(byZone('stage'));
    const entrance = boxLines(byZone('entrance'));
    const entertainment = boxLines(byZone('entertainment'));
    const food = boxLines(byZone('food'));
    const photo = byZone('photo');
    const lighting = byZone('lighting');
    const dining = byZone('dining');

    // Boxes: sized to their text.
    const across = (lines: PreviewItem[], min: number) => Math.min(300, Math.max(min, textWidth(lines) + 28));
    const tall = (lines: PreviewItem[]) => 14 + lines.length * LINE;

    const stageBox = stage.length ? { w: across(stage, 180), h: Math.max(44, tall(stage)) } : null;
    const entranceBox = entrance.length ? { w: across(entrance, 150), h: Math.max(36, tall(entrance)) } : null;
    const sideBox = (lines: PreviewItem[]) => (lines.length ? { w: tall(lines), h: Math.min(280, Math.max(150, textWidth(lines) + 28)) } : null);
    const leftBox = sideBox(entertainment);
    const rightBox = sideBox(food);

    const inner = { left: WALL + 14, right: W - WALL - 14, top: 52, bottom: H - WALL - 6 };
    const stageY = inner.top + 6;
    const sideY = (box: { h: number }) => Math.max(stageY + 20, (H - box.h) / 2 - 10);

    // Photo and video: one box each, in the bottom corners (right first, then
    // left, taking turns), stacked upward. The last one drawn counts the rest.
    const ownBoxes: Placed[] = [];
    const stackTop = [inner.bottom, inner.bottom];
    const shown = photo.length > MAX_OWN_BOXES ? photo.slice(0, MAX_OWN_BOXES - 1) : photo;
    const boxItems = photo.length > MAX_OWN_BOXES ? [...shown.map((p) => [p]), [{ key: 'more', name: `+${photo.length - shown.length} more`, category: '', kind: 'service' as const }]] : shown.map((p) => [p]);
    boxItems.forEach((lines, i) => {
        const corner = i % 2; // 0 = right, 1 = left
        const w = across(lines, 100);
        const h = 38;
        const y = stackTop[corner] - h;
        stackTop[corner] = y - 8;
        ownBoxes.push({ x: corner === 0 ? inner.right - w : inner.left, y, w, h, lines });
    });

    // The tables and chairs: their counts, then as many as fit the plan.
    const tables = dining.filter(isTable);
    const chairs = dining.filter((item) => !isTable(item) && isChair(item));
    const hasCenterpieces = dining.some((item) => IS_CENTERPIECE.test(item.name));
    const sum = (list: PreviewItem[]) => list.reduce((total, item) => total + (item.quantity ?? 0), 0);
    const chairCount = chairs.length ? sum(chairs) || DEFAULT_TABLES * DEFAULT_CHAIRS_PER_TABLE : 0;
    const tableCount = tables.length ? sum(tables) || DEFAULT_TABLES : chairs.length ? Math.ceil(chairCount / 10) : 0;
    const drawnTables = Math.min(MAX_TABLES, tableCount);
    const chairsPerTable = tableCount ? Math.min(MAX_CHAIRS_PER_TABLE, Math.round(chairCount / tableCount)) : 0;

    const captionY = stageY + (stageBox?.h ?? 0) + 22;
    const caption = dining.map(withCount).join(' · ');
    const half = Math.ceil(dining.length / 2);
    const captionLines = caption.length > 80 ? [dining.slice(0, half), dining.slice(half)].map((part) => part.map(withCount).join(' · ')) : caption ? [caption] : [];
    if (tableCount > drawnTables) captionLines.push(`Showing ${drawnTables} of ${tableCount} tables`);

    // The floor: between the side boxes, above the entrance and the corner boxes.
    const lowest = Math.min(inner.bottom - (entranceBox?.h ?? 0), ...stackTop.map((top) => (top < inner.bottom ? top + 8 : inner.bottom)));
    const floorTop = captionY + captionLines.length * 14 + 4;
    const floorLeft = (leftBox ? inner.left + leftBox.w : inner.left) + 14;
    const floorRight = (rightBox ? inner.right - rightBox.w : inner.right) - 14;
    const floor: Area = { x: floorLeft, y: floorTop, w: floorRight - floorLeft, h: Math.max(60, lowest - 12 - floorTop) };

    const { spots, size } = tableSpots(drawnTables, floor);
    const outer = Math.min(30, size * 0.42);
    const tableR = Math.max(6, chairsPerTable ? outer * 0.66 : outer * 0.85);
    const chairRing = tableR + Math.max(4, outer * 0.24);
    const chairR = Math.max(2, Math.min(4.5, outer * 0.15));

    const doorW = Math.max(120, (entranceBox?.w ?? 0) - 20);
    const aisleTop = stageBox ? stageY + stageBox.h : floorTop;
    const aisleBottom = entranceBox ? inner.bottom - entranceBox.h : H - WALL;
    const empty = items.length === 0;

    return (
        <svg viewBox={`0 0 ${W} ${H}`} preserveAspectRatio="xMidYMid meet" className="absolute inset-0 size-full" aria-hidden="true">
            {/* The room: walls, with the doorway at the bottom */}
            <rect x={WALL / 2} y={WALL / 2} width={W - WALL} height={H - WALL} rx={4} className="fill-white/70 stroke-ink-soft" strokeWidth={3} />
            <line x1={(W - doorW) / 2} y1={H - WALL / 2} x2={(W + doorW) / 2} y2={H - WALL / 2} className="stroke-neutral-50" strokeWidth={5} />

            {/* The aisle: a runner from the entrance to the stage */}
            {drawnTables > 0 && (
                <rect x={(W - AISLE * 0.6) / 2} y={aisleTop} width={AISLE * 0.6} height={Math.max(0, aisleBottom - aisleTop)} className="fill-gold-light/25" />
            )}

            <text x={W / 2} y={30} textAnchor="middle" fontSize={15} fontWeight={700} className="fill-ink-soft">
                {themeName ?? 'No theme selected yet'}
            </text>

            {/* Lighting: a string of lights along the top wall */}
            {lighting.length > 0 && (
                <g>
                    <path d={`M ${inner.left} 44 Q ${W / 2} 60 ${inner.right} 44`} fill="none" className="stroke-gold" strokeWidth={1.8} strokeDasharray="2 7" strokeLinecap="round" />
                    <text x={inner.left + 4} y={38} fontSize={11} fontWeight={700} className={lighting.some((l) => l.kind === 'asset') ? 'fill-gold-dark' : 'fill-ink'}>
                        {truncate(lighting.map((l) => l.name).join(' · '), 40)}
                    </text>
                </g>
            )}

            {stageBox && <ZoneBox x={(W - stageBox.w) / 2} y={stageY} w={stageBox.w} h={stageBox.h} lines={stage} />}
            {leftBox && <ZoneBox x={inner.left} y={sideY(leftBox)} w={leftBox.w} h={leftBox.h} lines={entertainment} vertical />}
            {rightBox && <ZoneBox x={inner.right - rightBox.w} y={sideY(rightBox)} w={rightBox.w} h={rightBox.h} lines={food} vertical />}
            {ownBoxes.map((box) => (
                <ZoneBox key={box.lines[0].key} x={box.x} y={box.y} w={box.w} h={box.h} lines={box.lines} />
            ))}
            {entranceBox && <ZoneBox x={(W - entranceBox.w) / 2} y={inner.bottom - entranceBox.h} w={entranceBox.w} h={entranceBox.h} lines={entrance} />}

            {/* Guest seating: what was picked, with counts, then the tables in rows on both sides of the aisle */}
            {captionLines.map((line, i) => (
                <text key={i} x={W / 2} y={captionY + i * 14} textAnchor="middle" fontSize={11} fontWeight={700} className={i === captionLines.length - 1 && tableCount > drawnTables ? 'fill-ink-soft' : 'fill-gold-dark'}>
                    {line}
                </text>
            ))}
            {spots.map((spot, i) => (
                <g key={i}>
                    {Array.from({ length: chairsPerTable }, (_, k) => {
                        const angle = (2 * Math.PI * k) / chairsPerTable - Math.PI / 2;
                        return (
                            <circle
                                key={k}
                                cx={spot.x + chairRing * Math.cos(angle)}
                                cy={spot.y + chairRing * Math.sin(angle)}
                                r={chairR}
                                className="fill-white stroke-ink-soft"
                                strokeWidth={1.3}
                            />
                        );
                    })}
                    <circle cx={spot.x} cy={spot.y} r={tableR} className="fill-white stroke-ink" strokeWidth={2.2} />
                    {hasCenterpieces && <circle cx={spot.x} cy={spot.y} r={Math.max(2, tableR * 0.22)} className="fill-gold-light" />}
                </g>
            ))}

            {empty && (
                <text x={W / 2} y={H / 2} textAnchor="middle" fontSize={12} className="fill-ink-soft">
                    Pick services or design assets and they appear here.
                </text>
            )}
        </svg>
    );
}

const gridBackground = {
    backgroundImage: 'linear-gradient(rgba(0,0,0,0.04) 1px, transparent 1px), linear-gradient(90deg, rgba(0,0,0,0.04) 1px, transparent 1px)',
    backgroundSize: '24px 24px',
};

/**
 * The Design Preview canvas: a simple floor plan of the picked items. Each item
 * sits in the area of the room it belongs to (backdrop at the top, entrance
 * arch by the door, catering along a wall, each photo and video service in its
 * own box in a corner), and the tables and chairs stand in rows on both sides
 * of a centre aisle, at most MAX_TABLES so large events stay readable.
 * Assets are written in gold, services in black.
 */
export default function LayoutPreview({
    themeName,
    items,
    className,
    expandable = false,
}: {
    themeName?: string | null;
    items: PreviewItem[];
    className?: string;
    /** Click (or tap) opens the canvas full screen in a new tab. */
    expandable?: boolean;
}) {
    const open = () => openLayoutView({ themeName: themeName ?? null, items });

    return (
        <div
            aria-label={expandable ? 'Layout preview. Open full screen in a new tab' : 'Layout preview'}
            role={expandable ? 'button' : 'img'}
            tabIndex={expandable ? 0 : undefined}
            onClick={expandable ? open : undefined}
            onKeyDown={expandable ? (e) => (e.key === 'Enter' || e.key === ' ') && (e.preventDefault(), open()) : undefined}
            className={cx(
                'relative min-h-0 flex-1 overflow-hidden rounded-lg border border-black/15 bg-neutral-50',
                expandable && 'group cursor-zoom-in focus-visible:ring-2 focus-visible:ring-gold focus-visible:outline-none',
                className,
            )}
            style={gridBackground}
        >
            <FloorPlan themeName={themeName} items={items} />
            {expandable && (
                <span className="absolute top-2 right-2 z-10 inline-flex items-center gap-1 rounded-md bg-white/90 px-2 py-1 text-[11px] font-bold text-ink shadow-sm ring-1 ring-black/10 transition group-hover:bg-gold group-hover:text-white">
                    <Maximize2 className="size-3.5" /> Full view
                </span>
            )}
        </div>
    );
}
