import { router } from '@inertiajs/react';
import { Box, Check, CheckCircle2, ChevronDown, Download, ExternalLink, FileText, History, ListChecks, MessageSquare, Palette } from 'lucide-react';
import { Fragment, useState } from 'react';
import type { ReactNode } from 'react';
import { toast } from 'sonner';
import { Block, BlockHeader, Notice } from '@/components/customer/appointment-parts';
import { formatDate, peso } from '@/components/customer/project-types';
import type { DesignFile, DesignInfo, DesignProposalVersion } from '@/components/customer/project-types';
import { Field, GoldButton, OutlineButton, Pill, cx, textareaClass } from '@/components/dashboard/ui';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';

/*
 * The Proposal step (the project status stays "Designing"): review, approve or ask
 * for changes to the design proposal. One card, so it reads without much scrolling:
 *
 *  - top: the version, its status and dates, and the quotation total with
 *    View quotation (the line items, reservation fee paid and remaining balance
 *    in a pop-up)
 *  - your comments, when you asked for changes
 *  - while it waits for you: the 3 review steps (open the design, check the
 *    quotation, approve or request changes), ticking off as you open things
 *  - the files as tiles, two per row: the 2D design and the 3D visualization
 *    (files, or the shared Google Drive / OneDrive link for raw 3D files). The designer's
 *    "other" files aren't shown to customers: they can be anything, with no label.
 *  - while it waits for you: Request changes and Approve proposal in a bar at the
 *    bottom (side by side on phones)
 *  - earlier versions, folded
 *
 * Approving moves the project to Contract; asking for changes sends comments to the
 * Design Specialist, who prepares the next version. The header band already says
 * where things stand (e.g. a revision in progress), so the card doesn't repeat it.
 */

type Props = {
    projectId: number;
    design: DesignInfo;
};

const DECISION: Record<DesignProposalVersion['decision'], { label: string; tone: 'yellow' | 'green' | 'red' }> = {
    pending: { label: 'Waiting for your review', tone: 'yellow' },
    approved: { label: 'Approved', tone: 'green' },
    revision_requested: { label: 'Changes requested', tone: 'red' },
};

export default function DesignProposalPanel({ projectId, design }: Props) {
    const { latest, history, canDecide, reservationFeePaid, remarksMax } = design;

    const [dialog, setDialog] = useState<'approve' | 'revise' | null>(null);
    const [quotation, setQuotation] = useState<DesignProposalVersion | null>(null);
    // The review guide ticks off as the customer opens the files and the quotation.
    const [openedFiles, setOpenedFiles] = useState(false);
    const [openedQuotation, setOpenedQuotation] = useState(false);
    const [comments, setComments] = useState('');
    const [error, setError] = useState<string | null>(null);
    const [saving, setSaving] = useState(false);

    const open = (kind: 'approve' | 'revise') => {
        setComments('');
        setError(null);
        setDialog(kind);
    };

    const submit = (kind: 'approve' | 'revise') => {
        if (!latest) return;
        if (kind === 'revise' && comments.trim().length < 10) {
            setError('Tell us what you would like changed (at least 10 characters).');
            return;
        }

        setSaving(true);
        router.post(
            `/customer/projects/${projectId}/design-proposals/${latest.id}/${kind === 'approve' ? 'approve' : 'revision'}`,
            kind === 'approve' ? {} : { comments },
            {
                preserveScroll: true,
                onSuccess: (page) => {
                    const errors = (page.props.errors ?? {}) as Record<string, string>;
                    if (errors.design || errors.comments) {
                        setError(errors.design ?? errors.comments);
                        return;
                    }
                    toast.success(
                        kind === 'approve'
                            ? 'Proposal approved. Your contract and final billing are next.'
                            : 'Changes requested. We will let you know when the new version is ready.',
                    );
                    setDialog(null);
                },
                onError: (errors) => setError((errors as Record<string, string>).comments ?? (errors as Record<string, string>).design ?? null),
                onFinish: () => setSaving(false),
            },
        );
    };

    if (!latest) {
        return (
            <Block>
                <BlockHeader title="Your proposal" icon={<Palette className="size-5" />} />
                <Notice>
                    {design.designerAssigned
                        ? 'Our team is preparing your design and quotation. It will appear here once our team has reviewed it.'
                        : 'Our team will start on your design soon.'}
                </Notice>
            </Block>
        );
    }

    const d = DECISION[latest.decision];

    return (
        <section className="overflow-hidden rounded-xl border border-black/10 bg-white">
            {/* Version, status and dates; the quotation total with View quotation. */}
            <div className="flex flex-col gap-3 border-b border-black/10 p-4 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                <div className="min-w-0">
                    <p className="flex flex-wrap items-center gap-2 text-base font-bold text-ink">
                        Version {latest.version} <Pill tone={d.tone}>{d.label}</Pill>
                    </p>
                    <p className="text-xs text-ink-soft">{dateLine(latest)}</p>
                </div>
                <div className="flex items-center justify-between gap-4 sm:justify-end">
                    <div className="sm:text-right">
                        <p className="text-[11px] text-ink-soft">Quotation</p>
                        <p className="text-lg leading-tight font-bold text-ink">{peso(latest.quotationAmount)}</p>
                    </div>
                    <OutlineButton
                        onClick={() => {
                            setQuotation(latest);
                            setOpenedQuotation(true);
                        }}
                        className="shrink-0"
                    >
                        <ListChecks className="size-4" /> View quotation
                    </OutlineButton>
                </div>
            </div>

            {latest.decision === 'revision_requested' && latest.comments && (
                <div className="border-b border-black/10 bg-neutral-50 px-4 py-3 sm:px-5">
                    <Comments text={latest.comments} date={latest.decidedAt} />
                </div>
            )}

            {/* How to review it: only while it waits for the customer. */}
            {canDecide && (
                <Guide
                    steps={[
                        { title: 'Open the design', hint: 'The 2D design PDF and the 3D files', done: openedFiles },
                        { title: 'Check the quotation', hint: "Every item, and what's left after your reservation fee", done: openedQuotation },
                        { title: 'Approve or request changes', hint: 'Approving prepares your contract', done: false },
                    ]}
                />
            )}

            <Files proposal={latest} onOpen={() => setOpenedFiles(true)} />

            {/* Waiting for the customer: the decision, buttons on the right (side by side on phones too). */}
            {canDecide && (
                <div className="flex flex-col gap-3 border-t border-gold/40 bg-gold/10 px-4 py-3 sm:px-5 md:flex-row md:items-center md:justify-between">
                    <p className="text-xs text-ink-soft">Approve to move on to your contract, or tell us what to change.</p>
                    <div className="grid grid-cols-2 gap-2 md:flex md:shrink-0">
                        <OutlineButton onClick={() => open('revise')} className="w-full md:w-auto">
                            <MessageSquare className="size-4" /> Request changes
                        </OutlineButton>
                        <GoldButton onClick={() => open('approve')} className="w-full md:w-auto">
                            <CheckCircle2 className="size-4" /> Approve <span className="hidden sm:inline">proposal</span>
                        </GoldButton>
                    </div>
                </div>
            )}

            {history.length > 0 && <EarlierVersions versions={history} onQuotation={setQuotation} />}

            {quotation && (
                <QuotationDialog
                    proposal={quotation}
                    reservationFeePaid={quotation.id === latest.id ? reservationFeePaid : null}
                    onClose={() => setQuotation(null)}
                />
            )}

            <Dialog open={dialog === 'approve'} onOpenChange={(o) => !o && setDialog(null)}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Approve version {latest.version}?</DialogTitle>
                        <DialogDescription>
                            You approve this design and the quotation of <b>{peso(latest.quotationAmount)}</b>. Your contract and final billing are
                            prepared next. This can't be undone here; contact our team if you change your mind.
                        </DialogDescription>
                    </DialogHeader>
                    {error && <Notice tone="error">{error}</Notice>}
                    <DialogFooter className="flex-row justify-center gap-2 sm:justify-center">
                        <OutlineButton onClick={() => setDialog(null)} className="flex-1 sm:flex-none">
                            Back
                        </OutlineButton>
                        <GoldButton onClick={() => submit('approve')} disabled={saving} className="flex-1 sm:flex-none">
                            {saving ? 'Approving…' : 'Yes, Approve'}
                        </GoldButton>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <Dialog open={dialog === 'revise'} onOpenChange={(o) => !o && setDialog(null)}>
                <DialogContent className="sm:max-w-xl">
                    <DialogHeader>
                        <DialogTitle>Request changes to version {latest.version}</DialogTitle>
                        <DialogDescription>Tell our team what to change: colours, pieces, layout or the quotation.</DialogDescription>
                    </DialogHeader>
                    <Field label="Your comments" htmlFor="design-comments" required error={error ?? undefined}>
                        <textarea
                            id="design-comments"
                            className={cx(textareaClass, 'min-h-32')}
                            maxLength={remarksMax}
                            placeholder="e.g. Please change the backdrop to sage green and add more flowers at the entrance."
                            value={comments}
                            onChange={(e) => setComments(e.target.value)}
                        />
                        <span className="text-right text-[11px] text-ink-soft">
                            {comments.length}/{remarksMax}
                        </span>
                    </Field>
                    <DialogFooter className="flex-row justify-center gap-2 sm:justify-center">
                        <OutlineButton onClick={() => setDialog(null)} className="flex-1 sm:flex-none">
                            Back
                        </OutlineButton>
                        <GoldButton onClick={() => submit('revise')} disabled={saving} className="flex-1 sm:flex-none">
                            {saving ? 'Sending…' : 'Send Request'}
                        </GoldButton>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </section>
    );
}

/** "Sent Nov 29, 2026 · you approved it Nov 30" */
function dateLine(p: DesignProposalVersion): string {
    const sent = p.submittedAt ? `Sent ${formatDate(p.submittedAt)}` : '';
    const decided =
        p.decidedAt && p.decision !== 'pending'
            ? `you ${p.decision === 'approved' ? 'approved it' : 'asked for changes'} ${formatDate(p.decidedAt)}`
            : '';
    return [sent, decided].filter(Boolean).join(' · ');
}

/**
 * The 2D design and the 3D visualization as tiles, two per row (stacked on phones):
 * the design files, any 3D files, and the shared link for raw 3D files.
 */
function Files({ proposal: p, onOpen }: { proposal: DesignProposalVersion; onOpen?: () => void }) {
    const tiles: ReactNode[] = [
        ...p.designFiles.map((f) => (
            <FileTile
                key={`d${f.id}`}
                kind={`2D design${f.extension === 'pdf' ? ' · PDF' : ''}`}
                icon={<FileText className="size-5" />}
                file={f}
                onOpen={onOpen}
            />
        )),
        ...p.visualizationFiles.map((f) => (
            <FileTile key={`v${f.id}`} kind="3D visualization" icon={<Box className="size-5" />} file={f} onOpen={onOpen} />
        )),
    ];

    if (p.externalLink) {
        const where = linkProvider(p.externalLink);
        tiles.push(
            <Tile
                key="link"
                kind="3D visualization · shared folder"
                icon={<Box className="size-5" />}
                name={where ? `Raw 3D files on ${where}` : 'Raw 3D files (shared link)'}
                note="Opens in a new tab. You may need a 3D app to open the files."
            >
                <a href={p.externalLink} target="_blank" rel="noreferrer" onClick={onOpen} className="inline-flex items-center gap-1 hover:underline">
                    <ExternalLink className="size-3.5" /> Open link
                </a>
            </Tile>,
        );
    }

    return (
        <div className="grid gap-3 p-4 sm:grid-cols-2 sm:px-5">
            {tiles.length > 0 ? tiles : <p className="text-sm text-ink-soft">No design files attached.</p>}
        </div>
    );
}

/** "Google Drive" or "OneDrive" from the shared link, or null for any other site. */
function linkProvider(url: string): string | null {
    let host: string;
    try {
        host = new URL(url).hostname.toLowerCase();
    } catch {
        return null;
    }
    if (host === 'drive.google.com' || host === 'docs.google.com') return 'Google Drive';
    if (host === '1drv.ms' || host.endsWith('onedrive.live.com') || host.endsWith('.sharepoint.com')) return 'OneDrive';
    return null;
}

function FileTile({ kind, icon, file, onOpen }: { kind: string; icon: ReactNode; file: DesignFile; onOpen?: () => void }) {
    return (
        <Tile kind={kind} icon={icon} name={file.name}>
            {file.viewable && (
                <a href={file.url} target="_blank" rel="noreferrer" onClick={onOpen} className="inline-flex items-center gap-1 hover:underline">
                    <ExternalLink className="size-3.5" /> View
                </a>
            )}
            <a href={`${file.url}?download=1`} onClick={onOpen} className="inline-flex items-center gap-1 hover:underline">
                <Download className="size-3.5" /> Download
            </a>
        </Tile>
    );
}

function Tile({ kind, icon, name, note, children }: { kind: string; icon: ReactNode; name: string; note?: string; children: ReactNode }) {
    return (
        <div className="flex items-center gap-3 rounded-lg border border-black/10 p-3">
            <span className="flex size-10 shrink-0 items-center justify-center rounded-lg bg-gold/10 text-gold-dark">{icon}</span>
            <div className="min-w-0 flex-1">
                <p className="text-[11px] text-ink-soft">{kind}</p>
                <p className="truncate text-sm font-semibold text-ink" title={name}>
                    {name}
                </p>
                {note && <p className="text-[11px] text-ink-soft">{note}</p>}
                <div className="mt-0.5 flex flex-wrap gap-x-3 text-xs font-bold text-gold-dark">{children}</div>
            </div>
        </div>
    );
}

/** The 3 review steps across the card. Done ones turn green; the first unfinished one is gold. */
function Guide({ steps }: { steps: { title: string; hint: string; done: boolean }[] }) {
    const next = steps.findIndex((s) => !s.done);

    return (
        // gap-px over a grey background draws the dividers between steps on every layout.
        <ol className="grid grid-cols-1 gap-px border-b border-black/10 bg-black/10 sm:grid-cols-3" aria-label="How to review your proposal">
            {steps.map((s, i) => {
                const current = i === next;
                return (
                    <li key={s.title} aria-current={current ? 'step' : undefined} className="flex items-start gap-3 bg-neutral-50 px-4 py-3 sm:px-5">
                        <span
                            className={cx(
                                'flex size-6 shrink-0 items-center justify-center rounded-full text-xs font-bold',
                                s.done ? 'bg-green-600 text-white' : current ? 'bg-gold text-white' : 'bg-black/10 text-ink-soft',
                            )}
                        >
                            {s.done ? <Check className="size-3.5" /> : i + 1}
                        </span>
                        <span className="min-w-0">
                            <span className={cx('block text-sm font-bold', s.done || current ? 'text-ink' : 'text-ink-soft')}>{s.title}</span>
                            <span className="block text-xs text-ink-soft">{s.hint}</span>
                        </span>
                    </li>
                );
            })}
        </ol>
    );
}

/** The quotation's line items, total, and (latest version) the reservation fee paid and remaining balance. */
function QuotationDialog({
    proposal: p,
    reservationFeePaid,
    onClose,
}: {
    proposal: DesignProposalVersion;
    reservationFeePaid: number | null;
    onClose: () => void;
}) {
    const balance = reservationFeePaid !== null ? Math.max(p.quotationAmount - reservationFeePaid, 0) : null;

    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="max-h-[90vh] overflow-y-auto p-4 sm:max-w-2xl sm:p-6">
                <DialogHeader>
                    <DialogTitle>Quotation · Version {p.version}</DialogTitle>
                    <DialogDescription>{p.submittedAt ? `Sent ${formatDate(p.submittedAt)}` : 'Your design proposal'}</DialogDescription>
                </DialogHeader>

                {/* Laptops: a table. Phones: one row per item with its numbers under the name. */}
                <div className="overflow-hidden rounded-lg border border-black/10">
                    <table className="w-full text-sm">
                        <thead className="hidden bg-neutral-50 text-xs text-ink-soft sm:table-header-group">
                            <tr>
                                <th className="px-3 py-2 text-left font-semibold">Item</th>
                                <th className="px-3 py-2 text-right font-semibold">Qty</th>
                                <th className="px-3 py-2 text-right font-semibold">Unit price</th>
                                <th className="px-3 py-2 text-right font-semibold">Subtotal</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-black/10">
                            {p.items.map((i, index) => (
                                <Fragment key={i.id}>
                                    {sectionHeading(p.items, index) && (
                                        <tr className="bg-neutral-50">
                                            <th
                                                colSpan={4}
                                                className="px-3 py-1.5 text-left text-xs font-bold tracking-wide text-gold-dark uppercase"
                                            >
                                                {sectionHeading(p.items, index)}
                                            </th>
                                        </tr>
                                    )}
                                    <tr className="align-top">
                                        <td className="px-3 py-2">
                                            <span className="block font-semibold text-ink">{i.name}</span>
                                            {i.description && <span className="block text-xs text-ink-soft">{i.description}</span>}
                                            <span className="block text-xs text-ink-soft sm:hidden">
                                                {i.quantity} {i.unit ?? ''} × {peso(i.unitPrice)}
                                            </span>
                                        </td>
                                        <td className="hidden px-3 py-2 text-right whitespace-nowrap sm:table-cell">
                                            {i.quantity} {i.unit ?? ''}
                                        </td>
                                        <td className="hidden px-3 py-2 text-right whitespace-nowrap sm:table-cell">{peso(i.unitPrice)}</td>
                                        <td className="px-3 py-2 text-right font-semibold whitespace-nowrap text-ink">{peso(i.subtotal)}</td>
                                    </tr>
                                </Fragment>
                            ))}
                        </tbody>
                        <tfoot className="border-t border-black/10">
                            <SumRow label="Total" amount={peso(p.quotationAmount)} strong />
                            {reservationFeePaid !== null && balance !== null && (
                                <>
                                    <SumRow label="Reservation fee paid" amount={`− ${peso(reservationFeePaid)}`} />
                                    <SumRow label="Remaining balance" amount={peso(balance)} strong gold />
                                </>
                            )}
                        </tfoot>
                    </table>
                </div>

                <DialogFooter>
                    <OutlineButton onClick={onClose}>Close</OutlineButton>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

function SumRow({ label, amount, strong = false, gold = false }: { label: string; amount: string; strong?: boolean; gold?: boolean }) {
    const cls = cx(
        'px-3 py-2 text-right whitespace-nowrap',
        strong ? 'font-bold' : 'text-ink-soft',
        gold ? 'bg-gold/10 text-gold-dark' : strong && 'text-ink',
    );

    return (
        <tr>
            <td className={cx(cls, 'sm:hidden')}>{label}</td>
            <td colSpan={3} className={cx(cls, 'hidden sm:table-cell')}>
                {label}
            </td>
            <td className={cls}>{amount}</td>
        </tr>
    );
}

/** Earlier versions, folded at the bottom of the card: each with its status, total, your comments and files. */
function EarlierVersions({ versions, onQuotation }: { versions: DesignProposalVersion[]; onQuotation: (p: DesignProposalVersion) => void }) {
    const [open, setOpen] = useState(false);

    return (
        <div className="border-t border-black/10 bg-neutral-50">
            <button
                type="button"
                onClick={() => setOpen((v) => !v)}
                aria-expanded={open}
                className="flex w-full items-center gap-2 px-4 py-2.5 text-left text-sm font-semibold text-ink-soft hover:text-ink sm:px-5"
            >
                <History className="size-4" /> Earlier versions ({versions.length})
                <ChevronDown className={cx('ml-auto size-4 transition', open && 'rotate-180')} />
            </button>
            {open && (
                <ul className="grid gap-3 px-4 pb-4 sm:px-5">
                    {versions.map((p) => {
                        const d = DECISION[p.decision];
                        return (
                            <li key={p.id} className="rounded-lg border border-black/10 bg-white">
                                <div className="flex flex-wrap items-center justify-between gap-2 px-3 py-2">
                                    <span className="text-sm">
                                        <span className="font-bold text-ink">Version {p.version}</span>
                                        <span className="text-ink-soft"> · {dateLine(p)}</span>
                                    </span>
                                    <span className="flex items-center gap-3">
                                        <Pill tone={d.tone}>{d.label}</Pill>
                                        <button
                                            type="button"
                                            onClick={() => onQuotation(p)}
                                            className="text-xs font-bold text-gold-dark hover:underline"
                                        >
                                            {peso(p.quotationAmount)} · quotation
                                        </button>
                                    </span>
                                </div>
                                {p.comments && (
                                    <div className="border-t border-black/10 px-3 py-2">
                                        <Comments text={p.comments} date={p.decidedAt} />
                                    </div>
                                )}
                                <div className="border-t border-black/10 [&>div]:p-3">
                                    <Files proposal={p} />
                                </div>
                            </li>
                        );
                    })}
                </ul>
            )}
        </div>
    );
}

function Comments({ text, date }: { text: string; date: string | null }) {
    return (
        <div className="text-sm">
            <p className="text-xs font-semibold text-ink-soft">Your comments{date && ` · ${formatDate(date)}`}</p>
            <p className="mt-0.5 whitespace-pre-line text-ink">{text}</p>
        </div>
    );
}

/**
 * The heading to show above a quotation line: "Design and decor" above the first line and
 * "Logistics and venue" above the first logistics line, only when the quotation has both.
 */
function sectionHeading(items: { section?: string | null }[], index: number): string | null {
    if (!items.some((i) => i.section === 'logistics') || !items.some((i) => i.section !== 'logistics')) return null;
    const logistics = items[index].section === 'logistics';
    const previous = index > 0 ? items[index - 1].section === 'logistics' : null;
    if (previous === logistics) return null;
    return logistics ? 'Logistics and venue' : 'Design and decor';
}
