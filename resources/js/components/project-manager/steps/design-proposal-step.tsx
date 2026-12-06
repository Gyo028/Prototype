import { router } from '@inertiajs/react';
import { Box, Check, Download, ExternalLink, FileText, ListChecks, Loader2, MessageSquare, Undo2 } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { toast } from 'sonner';
import { formatDate } from '@/components/customer/project-types';
import { Pill, cx, textareaClass } from '@/components/dashboard/ui';
import type { PillTone } from '@/components/dashboard/ui';
import { VersionDialog, VersionTable, useVersionPopup } from '@/components/design-specialist/version-history';
import DeadlineCalendar, { useDeadlineCalendar } from '@/components/project-manager/deadline-calendar';
import QuotationEditor, { QuotationSummary, hasQuotationErrors, initialQuotation, validateQuotation } from '@/components/project-manager/quotation-editor';
import type { QuotationErrors } from '@/components/project-manager/quotation-editor';
import { formatDateTime, peso } from '@/components/project-manager/request-details';
import { PROJECTS_URL, WaitingNotice } from '@/components/project-manager/steps/step-ui';
import type { StepProps } from '@/components/project-manager/steps/step-ui';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { quotationTotal, waitingReason } from '@/data/project-manager/projects';
import type { DesignProposal, Project, ProposalStatus, Quotation } from '@/data/project-manager/projects';

/*
 * Project Manager > Projects > Proposal: the newest version in one card, laid out like
 * the customer's.
 *  - Top: the version, where it stands, the quotation total, and the You → Owner →
 *    Customer tracker.
 *  - Why the version before was returned, while this one is reviewed (or why this one was).
 *  - The files as tiles (2D design, 3D visualization or its shared link, other files)
 *    beside the designer's notes.
 *  - The quotation, compared with the initial estimate (or the customer's budget). While it
 *    waits for the Project Manager the lines can be edited; afterwards View quotation and PDF.
 *  - Return for revision (remarks and the next deadline) and Approve, in a bar that stays
 *    in view.
 *  - Two tabs once there are earlier versions: the version to review (or the current one),
 *    and the version history of the earlier ones, the same table as on the Design
 *    Specialist's page; a row opens the version in a pop-up that loads it then.
 */

const STATUS: Record<ProposalStatus, { label: string; tone: PillTone }> = {
    Submitted: { label: 'Waiting for your review', tone: 'yellow' },
    'Awaiting Owner': { label: 'With the Owner', tone: 'blue' },
    'Awaiting Customer': { label: 'With the customer', tone: 'blue' },
    Approved: { label: 'Approved', tone: 'green' },
    'Returned for Revision': { label: 'Returned for revision', tone: 'red' },
};

const emptyErrors: QuotationErrors = { items: {} };

export default function DesignProposalStep({ project, usingSample }: StepProps) {
    const proposal = project.designProposal;
    const [quotation, setQuotation] = useState<Quotation>(() => initialQuotation(project));
    const [quoteErrors, setQuoteErrors] = useState<QuotationErrors>(emptyErrors);
    const [dialog, setDialog] = useState<'approve' | 'return' | 'quotation' | null>(null);
    const popup = useVersionPopup();
    // The version history lists the earlier versions; the current one is the first tab.
    const history = (proposal?.history ?? []).filter((r) => r.version !== proposal?.version);
    const [tab, setTab] = useState<'current' | 'history'>(() => (popup.open !== null && popup.open !== proposal?.version ? 'history' : 'current'));

    if (!proposal) {
        return (
            <WaitingNotice>
                <b>{waitingReason(project, 'designProposal') ?? 'Waiting for the Design Specialist to submit the design proposal.'}</b>
            </WaitingNotice>
        );
    }

    const reviewing = proposal.status === 'Submitted';
    const total = reviewing ? quotationTotal(quotation) : proposal.quotation ? quotationTotal(proposal.quotation) : 0;
    const designer = proposal.submittedBy;

    const changeQuotation = (q: Quotation) => {
        setQuotation(q);
        if (hasQuotationErrors(quoteErrors)) setQuoteErrors(validateQuotation(q));
    };

    const openApprove = () => {
        const e = validateQuotation(quotation);
        setQuoteErrors(e);
        if (hasQuotationErrors(e)) {
            document.getElementById('proposal-quotation')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
            return;
        }
        setDialog('approve');
    };

    return (
        <div className="grid gap-4">
            {history.length > 0 && (
                <div role="tablist" aria-label="Proposal" className="flex flex-wrap gap-2">
                    <SubTab active={tab === 'current'} onClick={() => setTab('current')}>
                        {reviewing ? `To review · version ${proposal.version}` : `Current · version ${proposal.version}`}
                    </SubTab>
                    <SubTab active={tab === 'history'} onClick={() => setTab('history')}>
                        Version history · {history.length}
                    </SubTab>
                </div>
            )}

            {/* Hidden, not removed, on the history tab: quotation edits survive a look at the earlier versions. */}
            <section hidden={tab !== 'current'} className="overflow-clip rounded-xl border border-black/10 bg-white">
                <div className="px-4 py-3 sm:px-5">
                    <div className="flex flex-wrap items-center gap-x-2 gap-y-1">
                        <h3 className="text-base font-bold text-ink sm:text-lg">Version {proposal.version}</h3>
                        <Pill tone={STATUS[proposal.status].tone}>{STATUS[proposal.status].label}</Pill>
                        <span className="ml-auto text-lg font-bold text-ink">{peso(total)}</span>
                    </div>
                    <p className="text-sm text-ink-soft">
                        Submitted by {designer} · {formatDateTime(proposal.submittedAt)}
                    </p>
                    <Tracker proposal={proposal} />
                </div>

                <ReturnNote proposal={proposal} />

                <div className="border-t border-black/10 px-4 py-4 sm:px-5">
                    <h4 className="mb-2.5 text-xs font-bold tracking-wide text-ink-soft uppercase">Files and the designer's notes</h4>
                    <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                        <Files proposal={proposal} />
                        <div className="rounded-xl bg-neutral-50 px-3 py-2.5">
                            <p className="text-[11px] font-semibold text-ink-soft uppercase">Notes</p>
                            <p className="text-sm break-words whitespace-pre-line text-ink">{proposal.notes || <span className="text-ink-soft">No notes.</span>}</p>
                        </div>
                    </div>
                </div>

                <div id="proposal-quotation" className="scroll-mt-24 border-t border-black/10 px-4 py-4 sm:px-5">
                    <div className="mb-2.5 flex flex-wrap items-center gap-2">
                        <h4 className="flex-1 text-xs font-bold tracking-wide text-ink-soft uppercase">Quotation</h4>
                        <EstimateLine estimate={proposal.estimate} total={total} />
                    </div>
                    {reviewing ? (
                        <>
                            {usingSample || proposal.quotation ? null : <p className="mb-2 text-xs text-ink-soft">The designer added no lines. Add them before approving.</p>}
                            <QuotationEditor quotation={quotation} errors={quoteErrors} onChange={changeQuotation} noDiscount />
                            {hasQuotationErrors(quoteErrors) && (
                                <p role="alert" className="mt-2 text-sm font-semibold text-red-600">
                                    Fix the lines marked in red before approving.
                                </p>
                            )}
                        </>
                    ) : (
                        <div className="flex flex-wrap gap-2">
                            {proposal.quotation && (
                                <ActionButton onClick={() => setDialog('quotation')} icon={<ListChecks className="size-4" />}>
                                    View quotation
                                </ActionButton>
                            )}
                            {proposal.quotationPdfUrl && (
                                <a
                                    href={proposal.quotationPdfUrl}
                                    className="inline-flex items-center justify-center gap-1.5 rounded-lg border border-black/15 bg-white px-3 py-1.5 text-sm font-bold text-ink hover:border-gold"
                                >
                                    <Download className="size-4" /> PDF
                                </a>
                            )}
                        </div>
                    )}
                </div>

                {reviewing && (
                    <div className="sticky bottom-0 z-10 flex flex-col gap-3 border-t border-black/10 bg-[#fcfcfc]/95 px-4 py-3 backdrop-blur sm:flex-row sm:items-center sm:px-5">
                        <p className="flex-1 text-sm text-ink-soft">Approve sends it to the Owner. Returning sends your remarks to {designer.split(' ')[0]}.</p>
                        <div className="grid grid-cols-2 gap-2 sm:flex">
                            <button
                                type="button"
                                onClick={() => setDialog('return')}
                                className="inline-flex items-center justify-center gap-1.5 rounded-lg border border-red-400 bg-white px-3 py-2 text-sm font-bold text-red-700 hover:bg-red-50"
                            >
                                <Undo2 className="size-4" /> Return
                                <span className="hidden sm:inline">for revision</span>
                            </button>
                            <button
                                type="button"
                                onClick={openApprove}
                                className="inline-flex items-center justify-center gap-1.5 rounded-lg bg-gold px-4 py-2 text-sm font-bold text-white hover:bg-gold-dark"
                            >
                                <Check className="size-4" /> Approve
                            </button>
                        </div>
                    </div>
                )}

                {reviewing && (
                    <>
                        <ApproveDialog open={dialog === 'approve'} onClose={() => setDialog(null)} project={project} quotation={quotation} usingSample={usingSample} />
                        <ReturnDialog open={dialog === 'return'} onClose={() => setDialog(null)} project={project} proposal={proposal} usingSample={usingSample} />
                    </>
                )}
                {proposal.quotation && (
                    <Dialog open={dialog === 'quotation'} onOpenChange={(o) => !o && setDialog(null)}>
                        <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                            <DialogHeader>
                                <DialogTitle>Quotation · version {proposal.version}</DialogTitle>
                                <DialogDescription>Finalized by the Project Manager.</DialogDescription>
                            </DialogHeader>
                            <QuotationSummary quotation={proposal.quotation} />
                        </DialogContent>
                    </Dialog>
                )}
            </section>

            {/* The earlier versions, as on the Design Specialist's page: a row opens it in a pop-up. */}
            {history.length > 0 && tab === 'history' && <VersionTable rows={history} onOpen={popup.openVersion} />}
            <VersionDialog rows={history} version={popup.open} detail={popup.detail} onClose={popup.close} onUse={null} useLabel="" />
        </div>
    );
}

/* ---------------- Pieces ---------------- */

function SubTab({ active, onClick, children }: { active: boolean; onClick: () => void; children: ReactNode }) {
    return (
        <button
            type="button"
            role="tab"
            aria-selected={active}
            onClick={onClick}
            className={cx(
                'inline-flex h-9 items-center rounded-full border px-4 text-sm font-bold whitespace-nowrap transition',
                active ? 'border-ink bg-ink text-white' : 'border-black/15 bg-white text-ink hover:border-gold',
            )}
        >
            {children}
        </button>
    );
}

type StageState = 'done' | 'current' | 'returned' | 'todo';

/** You → Owner → Customer, with where the version is now. The Owner's page names the stages from their side. */
export function Tracker({ proposal, labels = ['You', 'Owner', 'Customer'] }: { proposal: DesignProposal; labels?: [string, string, string] }) {
    const by = proposal.review?.reviewedBy ?? '';
    const returnedAt = proposal.status !== 'Returned for Revision' ? null : by === 'Owner' ? 1 : by.endsWith('(customer)') ? 2 : 0;
    const currentAt: Record<ProposalStatus, number> = { Submitted: 0, 'Awaiting Owner': 1, 'Awaiting Customer': 2, Approved: 3, 'Returned for Revision': -1 };

    const stateOf = (i: number): StageState => {
        if (returnedAt !== null) return i < returnedAt ? 'done' : i === returnedAt ? 'returned' : 'todo';
        const at = currentAt[proposal.status];
        return i < at ? 'done' : i === at ? 'current' : 'todo';
    };

    const STYLE: Record<StageState, string> = {
        done: 'bg-green-100 text-green-800',
        current: 'bg-gold/20 text-gold-dark font-bold',
        returned: 'bg-red-100 text-red-700 font-bold',
        todo: 'border border-black/10 text-ink-soft',
    };

    return (
        <ol className="mt-2.5 flex flex-wrap items-center gap-1.5 text-xs" aria-label="Review order">
            {labels.map((label, i) => {
                const st = stateOf(i);
                return (
                    <li key={label} className="flex items-center gap-1.5">
                        {i > 0 && <span className="text-ink-soft/50">›</span>}
                        <span className={cx('inline-flex items-center gap-1 rounded-full px-2.5 py-0.5', STYLE[st])}>
                            {st === 'done' && <Check className="size-3" />}
                            {st === 'returned' && <Undo2 className="size-3" />}
                            {label}
                        </span>
                    </li>
                );
            })}
        </ol>
    );
}

/** Why this version (or, while this one is reviewed, the one before) was returned. */
function ReturnNote({ proposal }: { proposal: DesignProposal }) {
    const own = proposal.status === 'Returned for Revision' && proposal.review;
    const prev = proposal.status === 'Submitted' ? proposal.previousReturn : null;
    if (!own && !prev) return null;

    const by = own ? proposal.review!.reviewedBy : prev!.by;
    const remarks = own ? proposal.review!.remarks : prev!.remarks;
    const at = own ? proposal.review!.reviewedAt : prev!.at;
    const version = own ? proposal.version : prev!.version;

    return (
        <div className="border-t border-red-200 bg-red-50 px-4 py-3 sm:px-5">
            <p className="flex items-center gap-1.5 text-sm font-bold text-red-800">
                <MessageSquare className="size-4" /> {by} returned version {version} · {formatDate(at.slice(0, 10))}
            </p>
            <p className="mt-0.5 text-sm break-words whitespace-pre-line text-red-800">{remarks || 'No remarks.'}</p>
            {own && <p className="mt-1 text-xs text-red-700">The Design Specialist is preparing version {proposal.version + 1}.</p>}
        </div>
    );
}

function Tile({ kind, icon, name, href, note }: { kind: string; icon: ReactNode; name: string; href: string; note?: string }) {
    return (
        <a href={href} target="_blank" rel="noopener" className="flex min-w-0 items-center gap-3 rounded-xl border border-black/10 px-3 py-2.5 hover:border-gold">
            <span className="flex size-9 shrink-0 items-center justify-center rounded-lg bg-gold/10 text-gold-dark">{icon}</span>
            <span className="min-w-0 flex-1">
                <span className="block text-[11px] font-semibold text-ink-soft uppercase">{kind}</span>
                <span className="block truncate text-sm font-semibold text-ink" title={name}>
                    {name}
                </span>
                {note && <span className="block text-xs text-ink-soft">{note}</span>}
            </span>
            <ExternalLink className="size-4 shrink-0 text-ink-soft" />
        </a>
    );
}

export function Files({ proposal }: { proposal: Pick<DesignProposal, 'files' | 'externalLink'> }) {
    const files = proposal.files ?? [];
    const link = proposal.externalLink ?? null;

    if (files.length === 0 && !link) {
        return <p className="rounded-xl border border-dashed border-black/15 px-3 py-2.5 text-sm text-ink-soft">No files were uploaded with this version.</p>;
    }

    return (
        <>
            {files.map((f) => (
                <Tile
                    key={f.url}
                    kind={f.category}
                    icon={f.category === '3D visualization' ? <Box className="size-4" /> : <FileText className="size-4" />}
                    name={f.name}
                    href={f.url}
                />
            ))}
            {link && <Tile kind="3D visualization" icon={<Box className="size-4" />} name="Shared files link" href={link} note={new URL(link).hostname.replace(/^www\./, '')} />}
        </>
    );
}

/** "Initial estimate ₱180,000 · Final ₱215,500  +₱35,500 (+20%)" */
export function EstimateLine({ estimate, total }: { estimate: DesignProposal['estimate']; total: number }) {
    if (!estimate || estimate.amount === null) return null;

    const label =
        estimate.kind === 'initial'
            ? `Initial estimate ${peso(estimate.amount)}`
            : estimate.min !== null && estimate.max !== null && estimate.min !== estimate.max
              ? `Customer's budget ${peso(estimate.min)}–${peso(estimate.max)}`
              : `Customer's budget ${peso(estimate.amount)}`;
    const diff = total - estimate.amount;
    const pct = estimate.amount > 0 ? Math.round((diff / estimate.amount) * 100) : 0;
    const over = diff > 0;

    return (
        <span className="flex flex-wrap items-center gap-2 text-xs text-ink-soft sm:text-sm">
            <span>
                {label} · Final {peso(total)}
            </span>
            {total > 0 && diff !== 0 && (
                <Pill tone={over ? (pct >= 20 ? 'red' : 'yellow') : 'green'}>
                    {over ? '+' : '−'}
                    {peso(Math.abs(diff))} ({over ? '+' : '−'}
                    {Math.abs(pct)}%)
                </Pill>
            )}
        </span>
    );
}

function ActionButton({ onClick, icon, children }: { onClick: () => void; icon: ReactNode; children: ReactNode }) {
    return (
        <button type="button" onClick={onClick} className="inline-flex items-center justify-center gap-1.5 rounded-lg border border-black/15 bg-white px-3 py-1.5 text-sm font-bold text-ink hover:border-gold">
            {icon} {children}
        </button>
    );
}

/* ---------------- Decisions ---------------- */

function DialogButtons({ onCancel, saving, children }: { onCancel: () => void; saving: boolean; children: ReactNode }) {
    return (
        <DialogFooter className="gap-2 border-t border-black/10 px-5 py-3 sm:gap-2">
            <button
                type="button"
                onClick={onCancel}
                disabled={saving}
                className="inline-flex items-center justify-center rounded-lg border border-black/15 bg-white px-4 py-2 text-sm font-bold text-ink hover:bg-black/[0.03] disabled:opacity-50"
            >
                Cancel
            </button>
            {children}
        </DialogFooter>
    );
}

function ApproveDialog({ open, onClose, project, quotation, usingSample }: { open: boolean; onClose: () => void; project: Project; quotation: Quotation; usingSample: boolean }) {
    const [remarks, setRemarks] = useState('');
    const [error, setError] = useState('');
    const [saving, setSaving] = useState(false);
    const proposal = project.designProposal!;
    const total = quotationTotal(quotation);
    const est = proposal.estimate;

    const submit = () => {
        if (usingSample) {
            toast.info('Approving works with the real data.');
            return;
        }
        router.patch(
            `${PROJECTS_URL}/${project.id}/design-proposal/approve`,
            { remarks: remarks.trim() || null, quotation },
            {
                preserveScroll: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
                onSuccess: () => {
                    onClose();
                    toast.success(`Version ${proposal.version} approved at ${peso(total)}. The Owner was emailed.`);
                },
                onError: (err) => setError(err.remarks ?? err.quotation ?? 'The approval could not be saved.'),
            },
        );
    };

    return (
        <Dialog open={open} onOpenChange={(o) => !saving && !o && onClose()}>
            <DialogContent className="gap-0 overflow-hidden p-0 sm:max-w-md">
                <DialogHeader className="border-b border-black/10 px-5 py-4 pr-12 text-left">
                    <DialogTitle>Approve version {proposal.version}?</DialogTitle>
                    <DialogDescription>It goes to the Owner, then to the customer.</DialogDescription>
                </DialogHeader>
                <div className="grid gap-3 px-5 py-4">
                    <div className="grid gap-1 rounded-lg bg-neutral-50 px-3 py-2.5 text-sm">
                        {est && est.amount !== null && (
                            <div className="flex justify-between text-ink-soft">
                                <span>{est.kind === 'initial' ? 'Initial estimate' : "Customer's budget"}</span>
                                <span>{peso(est.amount)}</span>
                            </div>
                        )}
                        <div className="flex justify-between font-bold text-ink">
                            <span>Final quotation</span>
                            <span>{peso(total)}</span>
                        </div>
                    </div>
                    <div>
                        <label htmlFor="approve-remarks" className="mb-1 block text-sm font-semibold text-ink">
                            Remarks (optional)
                        </label>
                        <textarea
                            id="approve-remarks"
                            maxLength={1000}
                            value={remarks}
                            onChange={(e) => setRemarks(e.target.value)}
                            placeholder="A note for the Owner"
                            className={cx(textareaClass, 'min-h-20')}
                        />
                    </div>
                    {error && <p className="text-sm text-red-600">{error}</p>}
                </div>
                <DialogButtons onCancel={onClose} saving={saving}>
                    <button
                        type="button"
                        onClick={submit}
                        disabled={saving}
                        className="inline-flex items-center justify-center gap-1.5 rounded-lg bg-gold px-4 py-2 text-sm font-bold text-white hover:bg-gold-dark disabled:opacity-60"
                    >
                        {saving ? <Loader2 className="size-4 animate-spin" /> : <Check className="size-4" />} Approve
                    </button>
                </DialogButtons>
            </DialogContent>
        </Dialog>
    );
}

function ReturnDialog({ open, onClose, project, proposal, usingSample }: { open: boolean; onClose: () => void; project: Project; proposal: DesignProposal; usingSample: boolean }) {
    const [remarks, setRemarks] = useState('');
    const [deadline, setDeadline] = useState(proposal.suggestedDeadline ?? '');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [saving, setSaving] = useState(false);
    const designerId = project.assignment?.specialistId ?? null;
    const { calendar, loading } = useDeadlineCalendar(open && !usingSample ? designerId : null);
    const first = proposal.submittedBy.split(' ')[0];

    const submit = () => {
        const e: Record<string, string> = {};
        if (!remarks.trim()) e.remarks = `Tell ${first} what to change.`;
        if (!deadline) e.deadline = 'Pick the deadline for the next version.';
        setErrors(e);
        if (Object.keys(e).length) return;

        if (usingSample) {
            toast.info('Returning works with the real data.');
            return;
        }
        router.patch(
            `${PROJECTS_URL}/${project.id}/design-proposal/return`,
            { remarks: remarks.trim(), deadline },
            {
                preserveScroll: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
                onSuccess: () => {
                    onClose();
                    toast.success(`Returned to ${first}, who was emailed your remarks and the deadline.`);
                },
                onError: (err) => setErrors(err as Record<string, string>),
            },
        );
    };

    return (
        <Dialog open={open} onOpenChange={(o) => !saving && !o && onClose()}>
            <DialogContent className="max-h-[92vh] gap-0 overflow-y-auto p-0 sm:max-w-lg">
                <DialogHeader className="border-b border-black/10 px-5 py-4 pr-12 text-left">
                    <DialogTitle>
                        Return version {proposal.version} to {first}
                    </DialogTitle>
                    <DialogDescription>
                        {first} is emailed your remarks and the deadline for version {proposal.version + 1}.
                    </DialogDescription>
                </DialogHeader>
                <div className="grid gap-4 px-5 py-4">
                    <div>
                        <label htmlFor="return-remarks" className="mb-1 block text-sm font-semibold text-ink">
                            What should change? <span className="text-red-600">*</span>
                        </label>
                        <textarea
                            id="return-remarks"
                            maxLength={1000}
                            value={remarks}
                            onChange={(e) => setRemarks(e.target.value)}
                            placeholder="Move the stage to the north wall and use white flowers for the arch."
                            className={cx(textareaClass, 'min-h-24', errors.remarks && 'border-red-500')}
                        />
                        {errors.remarks && <p className="mt-1 text-xs text-red-600">{errors.remarks}</p>}
                    </div>
                    <div>
                        <p className="mb-1 text-sm font-semibold text-ink">
                            Deadline for version {proposal.version + 1} <span className="text-red-600">*</span>
                        </p>
                        <DeadlineCalendar
                            value={deadline}
                            onChange={(d) => {
                                setDeadline(d);
                                setErrors((x) => ({ ...x, deadline: '' }));
                            }}
                            calendar={calendar}
                            loading={loading}
                            revision
                            eventDate={project.eventDate}
                            designerName={proposal.submittedBy}
                            hasError={!!errors.deadline}
                        />
                        {errors.deadline ? (
                            <p className="mt-1 text-xs text-red-600">{errors.deadline}</p>
                        ) : (
                            !proposal.suggestedDeadline && <p className="mt-1 text-xs text-amber-700">The event is close: pick the deadline yourself.</p>
                        )}
                    </div>
                </div>
                <DialogButtons onCancel={onClose} saving={saving}>
                    <button
                        type="button"
                        onClick={submit}
                        disabled={saving}
                        className="inline-flex items-center justify-center gap-1.5 rounded-lg bg-red-600 px-4 py-2 text-sm font-bold text-white hover:bg-red-700 disabled:opacity-60"
                    >
                        {saving ? <Loader2 className="size-4 animate-spin" /> : <Undo2 className="size-4" />} Return
                    </button>
                </DialogButtons>
            </DialogContent>
        </Dialog>
    );
}
