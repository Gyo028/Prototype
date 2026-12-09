import { router, usePage } from '@inertiajs/react';
import { Box, ChevronRight, Copy, Download, ExternalLink, FileText, Files, History as HistoryIcon, Maximize2, MessageSquare, Receipt, Search, X } from 'lucide-react';
import { Fragment, useEffect, useMemo, useRef, useState } from 'react';
import type { ComponentType } from 'react';
import { ListPager, pageSlice } from '@/components/customer/list-parts';
import { peso } from '@/components/customer/project-types';
import { OutlineButton, Pill, cx, inputClass } from '@/components/dashboard/ui';
import type { PillTone } from '@/components/dashboard/ui';
import type { ProposalFile, QuoteLine, VersionDetail, VersionRow, VersionStateKey } from '@/components/design-specialist/types';
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';
import { Skeleton } from '@/components/ui/skeleton';

/*
 * Design Specialist > project > Proposal > Version history:
 *  - a table first (version, submitted, total, outcome), 10 per page, newest first, with a
 *    search by version number, so it stays short even with 100 rounds of revisions;
 *  - a row opens the version in a large pop-up (full screen on phones), kept in the address
 *    (?version=37&view=reviews) so a refresh or a shared link reopens it, and the draft form
 *    underneath stays as it was. Three tabs, each at full width:
 *      · Files: the 2D design preview (PDF pages or the image; a DOCX shows a file card) with
 *        Open and Download, then the 3D file or link;
 *      · Reviews: the Design Specialist's note, then the review timeline; long remarks wrap
 *        and keep their line breaks;
 *      · Quotation: the full lines, and "Use in version N" while the next version is prepared.
 *    A returned version opens on Reviews (why it's opened), others on Files. No arrows:
 *    versions are picked from the table.
 * A version's details load the first time it is opened (useVersionPopup). Also used, read-only,
 * on the Project Manager's design step.
 */

const PAGE_SIZE = 10;

export const STATE_TONES: Record<VersionStateKey, PillTone> = {
    pm_review: 'gray',
    owner_review: 'gray',
    customer_review: 'gray',
    revision: 'yellow',
    approved: 'green',
};

/** The reviewer a version is waiting for, shown as the timeline's last (grey) step. */
const WAITING: Partial<Record<VersionStateKey, string>> = {
    pm_review: 'Project Manager',
    owner_review: 'Owner',
    customer_review: 'Customer',
};

export const stamp = (iso: string | null) =>
    iso
        ? new Date(iso).toLocaleString('en-US', { month: 'short', day: 'numeric', year: 'numeric', hour: 'numeric', minute: '2-digit' })
        : '';

const day = (iso: string | null) => (iso ? new Date(iso).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' }) : '—');

const ext = (name: string) => name.split('.').pop()?.toLowerCase() ?? '';

/* ---------------- Opening a version (shared by the Design Specialist and the Project Manager) ---------------- */

/** The version in the address (?version=37), if any. */
function versionInAddress(): number | null {
    if (typeof window === 'undefined') return null;
    const v = Number(new URLSearchParams(window.location.search).get('version'));
    return Number.isInteger(v) && v > 0 ? v : null;
}

/** Puts the open version in the address, or takes it out (with its tab), without a visit. */
function versionToAddress(version: number | null) {
    const url = new URL(window.location.href);
    if (version === null) {
        url.searchParams.delete('version');
        url.searchParams.delete('view');
    } else url.searchParams.set('version', String(version));
    window.history.replaceState(window.history.state, '', url.toString());
}

/**
 * The version pop-up's state. A version's details are the page's optional prop
 * "versionDetail", asked for with ?version=N the first time that version opens, and kept
 * after that; the open version stays in the address so a refresh or a link reopens it.
 */
export function useVersionPopup() {
    const { versionDetail } = usePage<{ versionDetail?: VersionDetail | null }>().props;
    const [open, setOpen] = useState<number | null>(versionInAddress);
    const [details, setDetails] = useState<Record<number, VersionDetail | null>>({});
    const [loading, setLoading] = useState<number | null>(null);
    // The version last asked for (a missing version comes back as null, without its number).
    const requested = useRef<number | null>(null);

    // Keep each version's details once they arrive.
    useEffect(() => {
        if (versionDetail === undefined) return;
        const key = versionDetail ? versionDetail.version : requested.current;
        if (key === null) return;
        setDetails((d) => ({ ...d, [key]: versionDetail }));
    }, [versionDetail]);

    // Fetch the open version's details the first time it's opened.
    useEffect(() => {
        if (open === null || open in details || loading === open) return;
        requested.current = open;
        setLoading(open);
        router.reload({
            only: ['versionDetail'],
            data: { version: open },
            onFinish: () => setLoading((v) => (v === open ? null : v)),
        });
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open, details]);

    return {
        open,
        detail: open === null ? undefined : details[open],
        openVersion: (v: number) => {
            setOpen(v);
            versionToAddress(v);
        },
        close: () => {
            setOpen(null);
            versionToAddress(null);
        },
    };
}

/* ---------------- The table ---------------- */

export function VersionTable({ rows, onOpen }: { rows: VersionRow[]; onOpen: (version: number) => void }) {
    const [query, setQuery] = useState('');
    const [page, setPage] = useState(1);

    const q = query.trim().replace(/^v/i, '');
    const shown = useMemo(() => (q ? rows.filter((r) => String(r.version).startsWith(q)) : rows), [rows, q]);
    const { current, visible } = pageSlice(shown, page, PAGE_SIZE);

    return (
        <section className="overflow-hidden rounded-xl border border-black/10">
            <div className="flex flex-wrap items-center gap-2 border-b border-black/10 p-3 sm:px-4">
                <h3 className="flex items-center gap-2 font-bold text-ink">
                    <HistoryIcon className="size-4 text-gold-dark" /> Version history <span className="font-normal text-ink-soft">· {rows.length}</span>
                </h3>
                {rows.length > PAGE_SIZE && (
                    <label className="relative ml-auto w-full sm:w-48">
                        <span className="sr-only">Find a version</span>
                        <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-ink-soft" />
                        <input
                            type="search"
                            inputMode="numeric"
                            className={cx(inputClass, 'h-9 pl-9')}
                            placeholder="Version number"
                            value={query}
                            onChange={(e) => {
                                setQuery(e.target.value);
                                setPage(1);
                            }}
                            onKeyDown={(e) => {
                                // Enter on an exact number opens it.
                                const exact = shown.find((r) => String(r.version) === q);
                                if (e.key === 'Enter' && exact) onOpen(exact.version);
                            }}
                        />
                    </label>
                )}
            </div>

            {shown.length === 0 ? (
                <p className="px-4 py-8 text-center text-sm text-ink-soft">No version matches that number.</p>
            ) : (
                <>
                    {/* Tablet and up: a table. */}
                    <table className="hidden w-full text-left text-sm md:table">
                        <thead className="bg-black/[0.03] text-xs tracking-wide text-ink-soft uppercase">
                            <tr>
                                <th className="px-4 py-2.5 font-semibold">Version</th>
                                <th className="px-4 py-2.5 font-semibold">Submitted</th>
                                <th className="px-4 py-2.5 text-right font-semibold">Total</th>
                                <th className="px-4 py-2.5 font-semibold">Outcome</th>
                                <th className="w-px px-4 py-2.5">
                                    <span className="sr-only">Open</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {visible.map((r) => (
                                <tr key={r.id} onClick={() => onOpen(r.version)} className="group cursor-pointer border-t border-black/10 transition hover:bg-gold/5">
                                    <td className="px-4 py-3 font-bold text-ink">
                                        <button
                                            type="button"
                                            onClick={(e) => {
                                                e.stopPropagation();
                                                onOpen(r.version);
                                            }}
                                            className="rounded outline-none focus-visible:ring-2 focus-visible:ring-gold"
                                        >
                                            Version {r.version}
                                        </button>
                                    </td>
                                    <td className="px-4 py-3 whitespace-nowrap text-ink-soft">{day(r.submittedAt)}</td>
                                    <td className="px-4 py-3 text-right whitespace-nowrap text-ink">{peso(r.total)}</td>
                                    <td className="px-4 py-3">
                                        <Pill tone={STATE_TONES[r.state.key]} className="whitespace-nowrap">
                                            {r.state.label}
                                        </Pill>
                                    </td>
                                    <td className="px-4 py-3">
                                        <ChevronRight className="size-4 text-ink-soft transition group-hover:translate-x-0.5 group-hover:text-gold-dark" />
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>

                    {/* Phones: one card per version. */}
                    <ul className="divide-y divide-black/10 md:hidden">
                        {visible.map((r) => (
                            <li key={r.id}>
                                <button type="button" onClick={() => onOpen(r.version)} className="flex w-full items-center gap-3 px-4 py-3 text-left active:bg-gold/5">
                                    <span className="min-w-0 flex-1">
                                        <span className="block font-bold text-ink">Version {r.version}</span>
                                        <span className="block text-xs text-ink-soft">
                                            {day(r.submittedAt)} · {peso(r.total)}
                                        </span>
                                    </span>
                                    <Pill tone={STATE_TONES[r.state.key]} className="whitespace-nowrap">
                                        {r.state.label}
                                    </Pill>
                                    <ChevronRight className="size-4 shrink-0 text-ink-soft" />
                                </button>
                            </li>
                        ))}
                    </ul>
                </>
            )}

            <ListPager page={current} pageSize={PAGE_SIZE} total={shown.length} onPage={setPage} />
        </section>
    );
}

/* ---------------- The pop-up ---------------- */

export type VersionView = 'files' | 'reviews' | 'quotation';

const VIEWS: VersionView[] = ['files', 'reviews', 'quotation'];

/** The tab in the address (?view=reviews), if any. */
function viewInAddress(): VersionView | null {
    if (typeof window === 'undefined') return null;
    const v = new URLSearchParams(window.location.search).get('view');
    return VIEWS.includes(v as VersionView) ? (v as VersionView) : null;
}

function viewToAddress(view: VersionView | null) {
    const url = new URL(window.location.href);
    if (view === null) url.searchParams.delete('view');
    else url.searchParams.set('view', view);
    window.history.replaceState(window.history.state, '', url.toString());
}

export function VersionDialog({
    rows,
    version,
    detail,
    onClose,
    onUse,
    useLabel,
}: {
    rows: VersionRow[];
    /** The version open, or null when closed. */
    version: number | null;
    /** Its details; undefined while they load, null when there is no such version. */
    detail: VersionDetail | null | undefined;
    onClose: () => void;
    /** Fills the form's quotation with these lines (only while the next version is prepared). */
    onUse: ((items: QuoteLine[]) => void) | null;
    useLabel: string;
}) {
    const row = rows.find((r) => r.version === version) ?? null;
    // A returned version opens on its reviews (the reason is why it's opened); others on the files.
    const defaultView: VersionView = row?.state.key === 'revision' ? 'reviews' : 'files';
    // The tab picked for this version (or the one in the address, for the version opened with the page).
    // Worked out before the first draw, so a returned version never flashes (and loads) the Files tab.
    const [picked, setPicked] = useState<{ version: number | null; view: VersionView } | null>(() => {
        const v = viewInAddress();
        return v ? { version, view: v } : null;
    });
    const view: VersionView = picked && picked.version === version ? picked.view : defaultView;

    const pick = (v: VersionView) => {
        setPicked({ version, view: v });
        viewToAddress(v);
    };
    const close = () => {
        viewToAddress(null);
        onClose();
    };

    return (
        <Dialog open={version !== null} onOpenChange={(open) => !open && close()}>
            <DialogContent
                className={cx(
                    // The close button comes from the header here, so the dialog's own one is hidden.
                    'flex max-h-[92vh] flex-col gap-0 overflow-hidden p-0 sm:max-w-4xl [&>button:last-child]:hidden',
                    // Phones: a full-screen sheet.
                    'max-sm:inset-0 max-sm:h-dvh max-sm:max-h-none max-sm:w-screen max-sm:max-w-none max-sm:translate-x-0 max-sm:translate-y-0 max-sm:rounded-none max-sm:border-0 max-sm:data-[state=closed]:zoom-out-100 max-sm:data-[state=open]:zoom-in-100',
                )}
            >
                {/* Header: version, outcome, who and when; close. */}
                <div className="flex shrink-0 items-start gap-3 border-b border-black/10 px-4 py-3 sm:px-5">
                    <div className="min-w-0 flex-1">
                        <div className="flex flex-wrap items-center gap-2">
                            <DialogTitle className="text-lg font-bold text-ink">Version {version}</DialogTitle>
                            {row && (
                                <Pill tone={STATE_TONES[row.state.key]} className="whitespace-nowrap">
                                    {row.state.label}
                                </Pill>
                            )}
                        </div>
                        <DialogDescription className="mt-0.5 text-xs text-ink-soft">
                            {row ? `Submitted ${stamp(row.submittedAt)}${detail ? ` by ${detail.submittedBy}` : ''} · ${peso(row.total)}` : ' '}
                        </DialogDescription>
                    </div>
                    <button
                        type="button"
                        aria-label="Close"
                        onClick={close}
                        className="inline-flex size-9 shrink-0 items-center justify-center rounded-lg border border-black/15 bg-white text-ink transition hover:border-gold"
                    >
                        <X className="size-4" />
                    </button>
                </div>

                <div role="tablist" className="flex shrink-0 overflow-x-auto border-b border-black/10 px-2 sm:px-3">
                    <TabButton active={view === 'files'} onClick={() => pick('files')} icon={Files} count={detail ? detail.files.length + (detail.externalLink ? 1 : 0) : null}>
                        Files
                    </TabButton>
                    <TabButton active={view === 'reviews'} onClick={() => pick('reviews')} icon={MessageSquare} count={detail ? detail.reviews.length : null}>
                        Reviews
                    </TabButton>
                    <TabButton active={view === 'quotation'} onClick={() => pick('quotation')} icon={Receipt} count={null}>
                        Quotation
                    </TabButton>
                </div>

                <div className="min-h-0 flex-1 overflow-y-auto overscroll-contain p-4 pb-[max(1rem,env(safe-area-inset-bottom))] sm:p-5">
                    {detail === undefined ? (
                        <DialogSkeleton />
                    ) : detail === null ? (
                        <p className="py-10 text-center text-sm text-ink-soft">This version could not be found.</p>
                    ) : view === 'files' ? (
                        <FilesTab detail={detail} />
                    ) : view === 'reviews' ? (
                        <ReviewsTab detail={detail} />
                    ) : (
                        <QuotationTab detail={detail} onUse={onUse} useLabel={useLabel} />
                    )}
                </div>
            </DialogContent>
        </Dialog>
    );
}

function FilesTab({ detail: d }: { detail: VersionDetail }) {
    const design2d = d.files.find((f) => f.category === '2d') ?? null;
    const others = d.files.filter((f) => f.category !== '2d');

    return (
        <div className="grid gap-3">
            {design2d ? <Preview file={design2d} /> : <p className="rounded-xl border border-dashed border-black/15 p-6 text-center text-sm text-ink-soft">No 2D file.</p>}
            {others.map((f) => (
                <FileRow key={f.id} file={f} />
            ))}
            {d.externalLink && (
                <a
                    href={d.externalLink}
                    target="_blank"
                    rel="noopener noreferrer"
                    className="flex items-center gap-3 rounded-xl border border-black/10 px-3 py-2.5 text-sm hover:bg-black/[0.02]"
                >
                    <Box className="size-5 shrink-0 text-gold-dark" />
                    <span className="min-w-0 flex-1">
                        <span className="block text-xs text-ink-soft">3D visualization</span>
                        <span className="block truncate text-ink">{linkHost(d.externalLink)}</span>
                    </span>
                    <span className="inline-flex items-center gap-1 text-xs font-bold text-gold-dark">
                        <ExternalLink className="size-3.5" /> Open
                    </span>
                </a>
            )}
        </div>
    );
}

/** The review timeline at full width: long remarks wrap and keep their line breaks. */
function ReviewsTab({ detail: d }: { detail: VersionDetail }) {
    const waiting = WAITING[d.state.key];

    const note = d.notes ? (
        <div className="mx-auto mb-5 max-w-3xl rounded-lg bg-black/[0.03] p-3">
            <p className="text-xs font-bold tracking-wide text-ink-soft uppercase">Note from the Design Specialist</p>
            <p className="mt-1 text-sm leading-relaxed break-words whitespace-pre-line text-ink">{d.notes}</p>
        </div>
    ) : null;

    if (d.reviews.length === 0 && waiting) {
        return (
            <>
                {note}
                <p className="py-8 text-center text-sm text-ink-soft">No reviews yet. This version is waiting for the {waiting === 'Customer' ? 'customer' : waiting}.</p>
            </>
        );
    }

    return (
        <>
        {note}
        <ol className="mx-auto grid max-w-3xl">
            {d.reviews.map((r, i) => {
                const last = i === d.reviews.length - 1 && !waiting;
                return (
                    <li key={r.role} className="grid grid-cols-[1.25rem_minmax(0,1fr)] gap-3">
                        <span className="flex flex-col items-center">
                            <span className={cx('mt-1 size-3 shrink-0 rounded-full', r.approved ? 'bg-green-600' : 'bg-amber-500')} />
                            {!last && <span className="mt-1 w-0.5 flex-1 bg-black/10" />}
                        </span>
                        <div className="pb-5">
                            <p className="text-sm text-ink">
                                <span className="font-bold">{r.role}</span> {r.approved ? 'approved' : 'returned it for revision'}
                            </p>
                            <p className="text-xs text-ink-soft">{[r.name, stamp(r.at)].filter(Boolean).join(' · ')}</p>
                            {r.remarks && (
                                <p
                                    className={cx(
                                        'mt-2 text-sm leading-relaxed break-words whitespace-pre-line',
                                        r.approved ? 'text-ink' : 'rounded-lg border border-amber-300 bg-amber-50 px-3 py-2.5 text-amber-950',
                                    )}
                                >
                                    {r.remarks}
                                </p>
                            )}
                        </div>
                    </li>
                );
            })}
            {waiting && (
                <li className="grid grid-cols-[1.25rem_minmax(0,1fr)] gap-3">
                    <span className="flex justify-center">
                        <span className="mt-1 size-3 rounded-full border-2 border-black/25 bg-white" />
                    </span>
                    <p className="pb-2 text-sm text-ink-soft">Waiting for the {waiting === 'Customer' ? 'customer' : waiting}</p>
                </li>
            )}
        </ol>
        </>
    );
}

function QuotationTab({ detail: d, onUse, useLabel }: { detail: VersionDetail; onUse: ((items: QuoteLine[]) => void) | null; useLabel: string }) {
    // The Project Manager's logistics lines are shown apart; only the design and decor lines are reused.
    const decor = d.items.filter((it) => it.section !== 'logistics');
    const logistics = d.items.filter((it) => it.section === 'logistics');
    const grouped = logistics.length > 0;
    const groups = [
        { label: 'Design and decor', items: decor },
        { label: 'Logistics and venue (added by the Project Manager)', items: logistics },
    ].filter((g) => g.items.length > 0);

    return (
        <div>
            <div className="overflow-x-auto">
                <table className="w-full min-w-[32rem] text-sm">
                    <thead className="text-xs text-ink-soft">
                        <tr>
                            <th className="py-2 text-left font-semibold">Item</th>
                            <th className="w-16 py-2 text-left font-semibold">Qty</th>
                            <th className="w-20 py-2 text-left font-semibold">Unit</th>
                            <th className="w-32 py-2 text-right font-semibold">Unit price</th>
                            <th className="w-32 py-2 text-right font-semibold">Subtotal</th>
                        </tr>
                    </thead>
                    <tbody>
                        {groups.map((g) => (
                            <Fragment key={g.label}>
                                {grouped && (
                                    <tr>
                                        <th colSpan={5} className="pt-3 pb-1 text-left text-xs font-bold tracking-wide text-gold-dark uppercase">
                                            {g.label}
                                        </th>
                                    </tr>
                                )}
                                {g.items.map((it, i) => (
                                    <tr key={i} className="border-t border-black/10">
                                        <td className="py-2 text-ink">{it.name}</td>
                                        <td className="py-2 text-ink">{it.quantity}</td>
                                        <td className="py-2 text-ink-soft">{it.unit ?? '—'}</td>
                                        <td className="py-2 text-right whitespace-nowrap text-ink">{peso(it.unitPrice)}</td>
                                        <td className="py-2 text-right whitespace-nowrap text-ink">{peso(it.quantity * it.unitPrice)}</td>
                                    </tr>
                                ))}
                            </Fragment>
                        ))}
                        <tr className="border-t border-black/15">
                            <td colSpan={4} className="py-3 font-bold text-ink">
                                Total
                            </td>
                            <td className="py-3 text-right text-lg font-bold text-ink">{peso(d.total)}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div className="mt-3 flex flex-col gap-3 sm:flex-row sm:items-center">
                {d.finalizedByPm && <p className="text-xs text-ink-soft">As finalized by the Project Manager when they approved it.</p>}
                {onUse && (
                    <OutlineButton className="sm:ml-auto" onClick={() => onUse(decor)}>
                        <Copy className="size-4" /> {useLabel}
                    </OutlineButton>
                )}
            </div>
        </div>
    );
}

/** The 2D design: PDF pages or the image in a frame; other files (DOCX) as a file card. */
function Preview({ file }: { file: ProposalFile }) {
    const type = ext(file.name);
    const image = ['jpg', 'jpeg', 'png', 'webp'].includes(type);

    return (
        <div className="overflow-hidden rounded-xl border border-black/10">
            <div className="h-[48vh] min-h-64 bg-black/[0.04] max-sm:h-[40vh]">
                {type === 'pdf' ? (
                    <iframe src={`${file.url}#toolbar=0&navpanes=0`} title={file.name} className="size-full bg-white" />
                ) : image ? (
                    <img src={file.url} alt={file.name} className="size-full object-contain" />
                ) : (
                    <div className="flex size-full flex-col items-center justify-center gap-2 p-6 text-center text-ink-soft">
                        <FileText className="size-10" />
                        <p className="text-sm">A {type.toUpperCase()} file can&apos;t be previewed here. Download it to open it.</p>
                    </div>
                )}
            </div>
            <div className="flex items-center gap-3 border-t border-black/10 px-3 py-2.5 text-sm">
                <FileText className="size-5 shrink-0 text-gold-dark" />
                <span className="min-w-0 flex-1">
                    <span className="block text-xs text-ink-soft">2D design</span>
                    <span className="block truncate text-ink" title={file.name}>
                        {file.name}
                    </span>
                </span>
                {file.viewable && (
                    <a href={file.url} target="_blank" rel="noopener" className="inline-flex items-center gap-1 text-xs font-bold text-gold-dark hover:underline">
                        <Maximize2 className="size-3.5" /> Open
                    </a>
                )}
                <a href={`${file.url}?download=1`} className="inline-flex items-center gap-1 text-xs font-bold text-gold-dark hover:underline">
                    <Download className="size-3.5" /> Download
                </a>
            </div>
        </div>
    );
}

function FileRow({ file }: { file: ProposalFile }) {
    return (
        <div className="flex items-center gap-3 rounded-xl border border-black/10 px-3 py-2.5 text-sm">
            {file.category === '3d' ? <Box className="size-5 shrink-0 text-gold-dark" /> : <FileText className="size-5 shrink-0 text-gold-dark" />}
            <span className="min-w-0 flex-1">
                <span className="block text-xs text-ink-soft">{file.category === '3d' ? '3D visualization' : 'File'}</span>
                <span className="block truncate text-ink" title={file.name}>
                    {file.name}
                </span>
            </span>
            {file.viewable && (
                <a href={file.url} target="_blank" rel="noopener" className="inline-flex items-center gap-1 text-xs font-bold text-gold-dark hover:underline">
                    <Maximize2 className="size-3.5" /> Open
                </a>
            )}
            <a href={`${file.url}?download=1`} className="inline-flex items-center gap-1 text-xs font-bold text-gold-dark hover:underline">
                <Download className="size-3.5" /> Download
            </a>
        </div>
    );
}

/** "drive.google.com" from a link, or the link itself. */
function linkHost(url: string) {
    try {
        return new URL(url).hostname.replace(/^www\./, '');
    } catch {
        return url;
    }
}

function TabButton({
    active,
    onClick,
    icon: Icon,
    count,
    children,
}: {
    active: boolean;
    onClick: () => void;
    icon: ComponentType<{ className?: string }>;
    /** How many it holds, once the version's details are in. */
    count: number | null;
    children: string;
}) {
    return (
        <button
            type="button"
            role="tab"
            aria-selected={active}
            onClick={onClick}
            className={cx(
                '-mb-px inline-flex h-11 shrink-0 items-center gap-2 border-b-2 px-3 text-sm font-bold whitespace-nowrap transition',
                active ? 'border-gold text-ink' : 'border-transparent text-ink-soft hover:text-ink',
            )}
        >
            <Icon className="size-4" />
            {children}
            {count !== null && <span className="rounded-full bg-black/5 px-1.5 text-xs font-semibold text-ink-soft">{count}</span>}
        </button>
    );
}

function DialogSkeleton() {
    return (
        <div className="grid gap-3" aria-busy="true" aria-label="Loading this version">
            <Skeleton className="h-[48vh] min-h-64 w-full rounded-xl" />
            <Skeleton className="h-14 w-full rounded-xl" />
        </div>
    );
}
