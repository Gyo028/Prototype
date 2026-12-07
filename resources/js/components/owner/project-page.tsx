import { Deferred, Link, router } from '@inertiajs/react';
import { ArrowLeft, Check, FileText, Hammer, ListChecks, Loader2, MessageSquare, Undo2 } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { toast } from 'sonner';
import PhotoViewer from '@/components/customer/photo-viewer';
import { StepHeader, StepSkeleton, Stepper, TimelineStrip } from '@/components/customer/project-folder';
import { formatDate, formatDay } from '@/components/customer/project-types';
import type { Step, StepKey } from '@/components/customer/project-types';
import { Pill, cx, textareaClass } from '@/components/dashboard/ui';
import type { PillTone } from '@/components/dashboard/ui';
import { projectStatusTone } from '@/components/project-manager/project-status';
import { QuotationSummary } from '@/components/project-manager/quotation-editor';
import { formatDateTime, peso } from '@/components/project-manager/request-details';
import { EstimateLine, Files, Tracker } from '@/components/project-manager/steps/design-proposal-step';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { quotationTotal } from '@/data/project-manager/projects';
import type { DesignProposal, ProjectStatus, Quotation } from '@/data/project-manager/projects';

/*
 * Owner > Projects > a project, read-only, laid out like the customer's project page:
 * one container with the header and the status band, the steps (a row grouped by phase
 * on tablets and up, a scrolling strip on phones), then the selected step's details.
 *
 * Only finished, approved or final details are shown (OwnerProjects); a step in progress
 * shows where it stands in one line. A design proposal waiting for the Owner is reviewed
 * on the Proposal step, with Approve and Return for revision.
 *
 * The current step's details come with the page; the others arrive right after it, and a
 * step opened before then shows the skeleton.
 */

type FileLink = { name: string; url: string };

type Bill = { id: number; kind: 'reservation_fee' | 'final_bill' | 'additional_charge'; title: string; amount: number; status: 'Paid' | 'Unpaid' | 'Overdue'; paidOn: string | null; dueDate: string | null };

export type OwnerProposal = Pick<DesignProposal, 'version' | 'submittedBy' | 'submittedAt' | 'notes' | 'files' | 'externalLink' | 'review' | 'estimate'> & {
    status: 'Awaiting Owner' | 'Approved';
    quotation: Quotation;
    approvedAt: string | null;
};

export type OwnerProjectProps = {
    project: {
        id: number;
        code: string;
        title: string;
        custom: boolean;
        customer: string;
        startDate: string;
        endDate: string;
        venue: string;
        status: ProjectStatus;
        cancelled: boolean;
        eventMove: { from: string; to: string; reason: string; at: string } | null;
        finalBillState: 'unpaid' | 'under_review' | 'disputed' | 'overdue' | null; // completed, final bill not yet paid
        handledBy: { projectManager: string | null; designer: string | null };
    };
    steps: Step[];
    currentStep: StepKey;
    band: { text: string | null; attention: boolean };
    // The current step's parts come with the page; the others are deferred.
    consultation?: { date: string; mode: string | null; decision: string; summary: string; additionalNotes: string | null; changes: string[] | null; notesFile: FileLink | null } | null;
    siteAssessment?: { date: string; findings: string | null; report: FileLink; photos: { id: number; name: string; url: string }[] } | null;
    proposal?: OwnerProposal | null;
    contract?: { code: string; version: number; amount: number; verifiedAt: string; file: FileLink | null } | null;
    bills?: { items: Bill[]; billed: number; paid: number; unpaid: number };
    execution?: { id: number; phase: 'fabrication' | 'installation'; startDate: string; endDate: string }[];
};

const BILL_TONE: Record<Bill['status'], PillTone> = { Paid: 'green', Unpaid: 'yellow', Overdue: 'red' };

export default function OwnerProjectPage(props: OwnerProjectProps) {
    const { project: p, steps, currentStep, band } = props;
    const [selected, setSelected] = useState<StepKey>(currentStep);
    const step = steps.find((s) => s.key === selected) ?? steps[0];
    const number = steps.indexOf(step) + 1;
    const current = steps.find((s) => s.key === currentStep) ?? steps[0];
    const onCurrent = step.key === currentStep;

    return (
        <div className="mx-auto w-full max-w-[1150px]">
            <Link href="/owner/projects" className="mb-4 inline-flex items-center gap-1.5 text-sm font-bold text-gold-dark hover:underline">
                <ArrowLeft className="size-4" /> Projects
            </Link>

            <section className="overflow-clip rounded-2xl border border-black/10 bg-white shadow-sm">
                <div className="flex flex-col border-b border-black/10 md:flex-row md:items-stretch">
                    <div className="flex min-w-0 flex-col gap-3 px-4 py-4 sm:flex-row sm:items-center sm:justify-between sm:gap-4 sm:px-5 md:w-1/2 md:shrink-0 lg:px-6">
                        <div className="min-w-0">
                            <p className="text-xs font-semibold tracking-wide text-ink-soft uppercase">{p.code}</p>
                            <h1 className="mt-1 text-xl font-bold break-words text-ink sm:text-2xl">
                                {p.title}
                                {p.custom && <span className="ml-2 rounded bg-gold/15 px-1.5 py-0.5 align-middle text-[10px] font-bold text-gold-dark">Custom</span>}
                            </h1>
                            <p className="mt-0.5 text-sm text-ink-soft">
                                {formatDay(p)} · {p.customer}
                            </p>
                            {p.eventMove && (
                                <p className="mt-0.5 text-xs break-words text-ink-soft">
                                    Moved from {p.eventMove.from}: {p.eventMove.reason}
                                </p>
                            )}
                            <p className="mt-0.5 text-sm text-ink-soft">
                                Handled by {p.handledBy.projectManager ?? '—'}
                                {p.handledBy.designer ? ` and ${p.handledBy.designer}` : ' · designer not assigned'}
                            </p>
                            <div className="mt-2">
                                <Pill tone={projectStatusTone[p.status] ?? 'gray'} className="whitespace-nowrap">
                                    {p.status}
                                </Pill>
                                {p.finalBillState && (
                                    <Pill tone={p.finalBillState === 'overdue' || p.finalBillState === 'disputed' ? 'red' : 'yellow'} className="ml-1.5 whitespace-nowrap">
                                        {{ unpaid: 'Unpaid', under_review: 'Payment to verify', disputed: 'Disputed', overdue: 'Overdue' }[p.finalBillState]}
                                    </Pill>
                                )}
                            </div>
                        </div>
                        <Link
                            href={`/owner/projects/${p.id}/request`}
                            className="inline-flex w-full shrink-0 items-center justify-center gap-1.5 rounded-lg border border-gold bg-white px-3 py-2 text-sm font-bold whitespace-nowrap text-ink hover:bg-gold/10 sm:w-auto sm:py-1.5"
                        >
                            <FileText className="size-4" /> View project details
                        </Link>
                    </div>
                    <Band
                        band={band}
                        cancelled={p.cancelled}
                        viewing={onCurrent ? null : `${number}. ${step.label}`}
                        current={`${steps.indexOf(current) + 1}. ${current.label}`}
                        onBack={() => setSelected(currentStep)}
                    />
                </div>

                <div className="border-b border-black/10 bg-black/[0.015]">
                    <TimelineStrip steps={steps} selected={step.key} onSelect={setSelected} />
                    <Stepper steps={steps} selected={step.key} onSelect={setSelected} />
                </div>

                <div className="min-w-0 p-4 sm:p-5 lg:p-6">
                    <StepHeader step={step} number={number} />
                    <StepDetails step={step} {...props} />
                </div>
            </section>
        </div>
    );
}

/** Beside the title: what waits for the Owner, where things stand, or a way back to the current step. */
function Band({ band, cancelled, viewing, current, onBack }: { band: OwnerProjectProps['band']; cancelled: boolean; viewing: string | null; current: string; onBack: () => void }) {
    if (viewing) {
        return (
            <div className="flex flex-1 flex-col justify-center gap-1 border-t border-black/10 bg-neutral-50 px-4 py-3 sm:px-5 md:border-t-0 md:border-l">
                <p className="text-[11px] font-bold tracking-wide text-ink-soft uppercase">Viewing {viewing}</p>
                <button type="button" onClick={onBack} className="self-start text-sm font-bold text-gold-dark hover:underline">
                    Now at {current} →
                </button>
            </div>
        );
    }

    const tone = cancelled ? 'bg-red-50 text-red-800' : band.attention ? 'bg-gold/15 text-ink' : 'bg-neutral-50 text-ink';
    return (
        <div className={cx('flex flex-1 flex-col justify-center gap-1 border-t border-black/10 px-4 py-3 sm:px-5 md:border-t-0 md:border-l', tone)}>
            <p className={cx('text-[11px] font-bold tracking-wide uppercase', band.attention ? 'text-gold-dark' : cancelled ? 'text-red-700' : 'text-ink-soft')}>
                {band.attention ? 'Waiting for you' : 'Where things stand'}
            </p>
            <p className="font-bold">{cancelled ? 'This project was cancelled.' : (band.text ?? 'Nothing is waiting.')}</p>
        </div>
    );
}

/* ---------------- Step details ---------------- */

function StepDetails({ step, ...props }: OwnerProjectProps & { step: Step }) {
    const inProgress = <NotYet step={step} band={props.band} />;

    switch (step.key) {
        case 'consultation':
            return (
                <Deferred data={['consultation', 'bills']} fallback={<StepSkeleton />}>
                    {() => (
                        <div className="grid gap-4">
                            {props.consultation ? <Consultation c={props.consultation} /> : inProgress}
                            <BillList bills={props.bills!.items.filter((b) => b.kind === 'reservation_fee')} />
                        </div>
                    )}
                </Deferred>
            );
        case 'ocular_visit':
            return step.state === 'skipped' ? (
                <Box>No ocular visit was needed for this project.</Box>
            ) : (
                <Deferred data="siteAssessment" fallback={<StepSkeleton />}>
                    {() => (props.siteAssessment ? <SiteAssessment a={props.siteAssessment} /> : inProgress)}
                </Deferred>
            );
        case 'design':
            return (
                <Deferred data="proposal" fallback={<StepSkeleton />}>
                    {() => (props.proposal ? <ProposalCard projectId={props.project.id} proposal={props.proposal} /> : inProgress)}
                </Deferred>
            );
        case 'contract':
            return (
                <Deferred data={['contract', 'bills']} fallback={<StepSkeleton />}>
                    {() => (
                        <div className="grid gap-4">
                            {props.contract ? <Contract c={props.contract} /> : inProgress}
                            <BillList bills={props.bills!.items.filter((b) => b.kind !== 'reservation_fee')} />
                        </div>
                    )}
                </Deferred>
            );
        case 'fabrication':
        case 'installation':
            return (
                <Deferred data="execution" fallback={<StepSkeleton />}>
                    {() => {
                        const done = props.execution!.filter((e) => e.phase === step.key);
                        return done.length > 0 ? <Phases list={done} /> : inProgress;
                    }}
                </Deferred>
            );
        default:
            return (
                <Deferred data="bills" fallback={<StepSkeleton />}>
                    {() => (step.state === 'done' ? <BillTotals bills={props.bills!} /> : inProgress)}
                </Deferred>
            );
    }
}

/** A step with nothing final yet: where it stands, in one line. */
function NotYet({ step, band }: { step: Step; band: OwnerProjectProps['band'] }) {
    if (step.state === 'cancelled') return <Box>The project was cancelled at this step.</Box>;
    if (step.state === 'current') return <Box>In progress{band.text && !band.attention ? ` · ${band.text}` : ''}.</Box>;
    return <Box>No final record for this step.</Box>;
}

function Box({ children }: { children: ReactNode }) {
    return <p className="rounded-xl border border-dashed border-black/15 p-4 text-sm text-ink-soft">{children}</p>;
}

function Card({ title, children }: { title?: string; children: ReactNode }) {
    return (
        <div className="rounded-xl border border-black/10 p-4 sm:p-5">
            {title && <h3 className="mb-3 text-xs font-bold tracking-wide text-ink-soft uppercase">{title}</h3>}
            {children}
        </div>
    );
}

function Fact({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div className="min-w-0">
            <p className="text-xs text-ink-soft">{label}</p>
            <div className="mt-0.5 text-sm font-semibold break-words text-ink">{children}</div>
        </div>
    );
}

function FileButton({ file, label }: { file: FileLink; label?: string }) {
    return (
        <a href={file.url} target="_blank" rel="noopener" className="inline-flex max-w-full items-center gap-2 rounded-lg border border-black/15 px-3 py-1.5 text-sm font-semibold text-ink hover:border-gold">
            <FileText className="size-4 shrink-0 text-gold-dark" />
            <span className="truncate">{label ?? file.name}</span>
        </a>
    );
}

function Consultation({ c }: { c: NonNullable<OwnerProjectProps['consultation']> }) {
    return (
        <Card title="Recorded outcome">
            <div className="grid gap-x-6 gap-y-3 sm:grid-cols-3">
                <Fact label="Held">{formatDate(c.date)}</Fact>
                <Fact label="Customer's decision">{c.decision}</Fact>
                {c.notesFile && (
                    <Fact label="Notes file">
                        <FileButton file={c.notesFile} />
                    </Fact>
                )}
            </div>
            {c.summary && (
                <div className="mt-3">
                    <Fact label="Summary">
                        <span className="font-normal whitespace-pre-line">{c.summary}</span>
                    </Fact>
                </div>
            )}
            {c.changes && c.changes.length > 0 && (
                <div className="mt-3">
                    <Fact label="Special requests or changes">
                        <ul className="list-disc pl-5 font-normal">
                            {c.changes.map((x) => (
                                <li key={x}>{x}</li>
                            ))}
                        </ul>
                    </Fact>
                </div>
            )}
            {c.additionalNotes && (
                <div className="mt-3">
                    <Fact label="Additional details">
                        <span className="font-normal">{c.additionalNotes}</span>
                    </Fact>
                </div>
            )}
        </Card>
    );
}

function SiteAssessment({ a }: { a: NonNullable<OwnerProjectProps['siteAssessment']> }) {
    const [photo, setPhoto] = useState<number | null>(null);

    return (
        <Card title="Site assessment">
            <div className="grid gap-x-6 gap-y-3 sm:grid-cols-[auto_1fr]">
                <Fact label="Visited">{formatDate(a.date)}</Fact>
                <Fact label="Report">
                    <FileButton file={a.report} />
                </Fact>
            </div>
            {a.findings && (
                <div className="mt-3">
                    <Fact label="Notes for the designer">
                        <span className="font-normal whitespace-pre-line">{a.findings}</span>
                    </Fact>
                </div>
            )}
            {a.photos.length > 0 && (
                <ul className="mt-3 grid grid-cols-3 gap-2 sm:grid-cols-6">
                    {a.photos.map((ph, i) => (
                        <li key={ph.id}>
                            <button
                                type="button"
                                onClick={() => setPhoto(i)}
                                aria-label={`Open ${ph.name}`}
                                className="block aspect-square w-full overflow-hidden rounded-lg border border-black/10 bg-neutral-100 hover:border-gold"
                            >
                                <img src={ph.url} alt={ph.name} loading="lazy" className="size-full object-cover" />
                            </button>
                        </li>
                    ))}
                </ul>
            )}
            <PhotoViewer photos={a.photos} index={photo} onIndex={setPhoto} caption={`Ocular visit on ${formatDate(a.date)}`} />
        </Card>
    );
}

function Contract({ c }: { c: NonNullable<OwnerProjectProps['contract']> }) {
    return (
        <Card title="Verified contract">
            <div className="grid gap-x-6 gap-y-3 sm:grid-cols-4">
                <Fact label="Contract">
                    {c.code} · version {c.version}
                </Fact>
                <Fact label="Amount">{peso(c.amount)}</Fact>
                <Fact label="Verified">{formatDateTime(c.verifiedAt)}</Fact>
                {c.file && (
                    <Fact label="Signed copy">
                        <FileButton file={c.file} label="View" />
                    </Fact>
                )}
            </div>
        </Card>
    );
}

function Phases({ list }: { list: NonNullable<OwnerProjectProps['execution']> }) {
    return (
        <Card title="Done">
            <ul className="grid gap-1.5">
                {list.map((e) => (
                    <li key={e.id} className="flex items-center gap-2 text-sm text-ink">
                        <Hammer className="size-4 text-gold-dark" /> {formatDay(e)}
                    </li>
                ))}
            </ul>
        </Card>
    );
}

function BillList({ bills }: { bills: Bill[] }) {
    if (bills.length === 0) return null;

    return (
        <Card title={bills.length === 1 ? 'Bill' : 'Bills'}>
            <ul className="divide-y divide-black/10">
                {bills.map((b) => (
                    <li key={b.id} className="flex flex-wrap items-center gap-x-3 gap-y-1 py-2 text-sm first:pt-0 last:pb-0">
                        <span className="min-w-0 flex-1 font-semibold text-ink">{b.title}</span>
                        <span className="text-xs text-ink-soft">{b.paidOn ? `Paid ${formatDate(b.paidOn)}` : b.dueDate ? `Due ${formatDate(b.dueDate)}` : ''}</span>
                        <span className="text-ink">{peso(b.amount)}</span>
                        <Pill tone={BILL_TONE[b.status]}>{b.status}</Pill>
                    </li>
                ))}
            </ul>
        </Card>
    );
}

function BillTotals({ bills }: { bills: NonNullable<OwnerProjectProps['bills']> }) {
    return (
        <Card title="Bills">
            <div className="grid grid-cols-3 gap-2 text-center">
                <Fact label="Billed">{peso(bills.billed)}</Fact>
                <Fact label="Paid">{peso(bills.paid)}</Fact>
                <Fact label="Unpaid">
                    <span className={bills.unpaid > 0 ? 'text-red-600' : ''}>{peso(bills.unpaid)}</span>
                </Fact>
            </div>
        </Card>
    );
}

/* ---------------- Proposal ---------------- */

function ProposalCard({ projectId, proposal: d }: { projectId: number; proposal: OwnerProposal }) {
    const [dialog, setDialog] = useState<'approve' | 'return' | 'quotation' | null>(null);
    const waiting = d.status === 'Awaiting Owner';
    const total = quotationTotal(d.quotation);

    return (
        <section className={cx('overflow-clip rounded-xl border bg-white', waiting ? 'border-gold' : 'border-black/10')}>
            <div className={cx('px-4 py-3 sm:px-5', waiting && 'bg-gold/10')}>
                <div className="flex flex-wrap items-center gap-x-2 gap-y-1">
                    <h3 className="text-base font-bold text-ink">{waiting ? `Version ${d.version} waits for your review` : `Approved by the customer · version ${d.version}`}</h3>
                    <span className="ml-auto text-lg font-bold text-ink">{peso(total)}</span>
                </div>
                <p className="text-sm text-ink-soft">
                    By {d.submittedBy} · {formatDateTime(d.submittedAt)}
                    {d.approvedAt && ` · approved ${formatDate(d.approvedAt.slice(0, 10))}`}
                </p>
                {waiting && <Tracker proposal={{ ...d, status: 'Awaiting Owner' } as DesignProposal} labels={['Project Manager', 'You', 'Customer']} />}
            </div>

            {waiting && d.review && (
                <div className="border-t border-black/10 px-4 py-3 sm:px-5">
                    <p className="flex items-center gap-1.5 text-sm font-bold text-ink">
                        <MessageSquare className="size-4 text-gold-dark" /> {d.review.reviewedBy} approved it · {formatDate(d.review.reviewedAt.slice(0, 10))}
                    </p>
                    <p className="mt-0.5 text-sm text-ink-soft">{d.review.remarks || 'No remarks.'}</p>
                </div>
            )}

            <div className="border-t border-black/10 px-4 py-4 sm:px-5">
                <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                    <Files proposal={d} />
                    {d.notes && (
                        <div className="rounded-xl bg-neutral-50 px-3 py-2.5">
                            <p className="text-[11px] font-semibold text-ink-soft uppercase">Notes</p>
                            <p className="text-sm break-words whitespace-pre-line text-ink">{d.notes}</p>
                        </div>
                    )}
                </div>
            </div>

            <div className="flex flex-wrap items-center gap-2 border-t border-black/10 px-4 py-3 sm:px-5">
                <button
                    type="button"
                    onClick={() => setDialog('quotation')}
                    className="inline-flex items-center gap-1.5 rounded-lg border border-black/15 bg-white px-3 py-1.5 text-sm font-bold text-ink hover:border-gold"
                >
                    <ListChecks className="size-4" /> View quotation
                </button>
                <span className="ml-auto">
                    <EstimateLine estimate={d.estimate} total={total} />
                </span>
            </div>

            {waiting && (
                <div className="sticky bottom-0 z-10 flex flex-col gap-3 border-t border-black/10 bg-[#fcfcfc]/95 px-4 py-3 backdrop-blur sm:flex-row sm:items-center sm:px-5">
                    <p className="flex-1 text-sm text-ink-soft">Approve sends it to the customer. Returning sends your remarks to the Design Specialist; the next version is due in 3 working days.</p>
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
                            onClick={() => setDialog('approve')}
                            className="inline-flex items-center justify-center gap-1.5 rounded-lg bg-gold px-4 py-2 text-sm font-bold text-white hover:bg-gold-dark"
                        >
                            <Check className="size-4" /> Approve
                        </button>
                    </div>
                </div>
            )}

            <Dialog open={dialog === 'quotation'} onOpenChange={(o) => !o && setDialog(null)}>
                <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                    <DialogHeader>
                        <DialogTitle>Quotation · version {d.version}</DialogTitle>
                        <DialogDescription>Finalized by the Project Manager.</DialogDescription>
                    </DialogHeader>
                    <QuotationSummary quotation={d.quotation} />
                </DialogContent>
            </Dialog>
            {waiting && <DecisionDialog kind={dialog === 'approve' || dialog === 'return' ? dialog : null} onClose={() => setDialog(null)} projectId={projectId} version={d.version} total={total} />}
        </section>
    );
}

function DecisionDialog({ kind, onClose, projectId, version, total }: { kind: 'approve' | 'return' | null; onClose: () => void; projectId: number; version: number; total: number }) {
    const [remarks, setRemarks] = useState('');
    const [error, setError] = useState('');
    const [saving, setSaving] = useState(false);
    const approving = kind === 'approve';

    const submit = () => {
        if (!approving && !remarks.trim()) {
            setError('Tell the Design Specialist what to change.');
            return;
        }
        router.patch(
            `/owner/design-proposals/${projectId}/${approving ? 'approve' : 'return'}`,
            { remarks: remarks.trim() || null },
            {
                preserveScroll: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
                onSuccess: () => {
                    onClose();
                    setRemarks('');
                    toast.success(approving ? `Version ${version} approved. The customer was emailed.` : `Version ${version} returned. The Design Specialist was emailed.`);
                },
                onError: (err) => setError(String(Object.values(err)[0] ?? 'The decision was not saved.')),
            },
        );
    };

    return (
        <Dialog
            open={kind !== null}
            onOpenChange={(o) => {
                if (!o && !saving) {
                    setError('');
                    onClose();
                }
            }}
        >
            <DialogContent className="gap-0 overflow-hidden p-0 sm:max-w-md">
                <DialogHeader className="border-b border-black/10 px-5 py-4 pr-12 text-left">
                    <DialogTitle>{approving ? `Approve version ${version}?` : `Return version ${version}`}</DialogTitle>
                    <DialogDescription>
                        {approving ? `The customer is emailed and can review it at ${peso(total)}.` : 'The Design Specialist is emailed your remarks; the next version is due in 3 working days.'}
                    </DialogDescription>
                </DialogHeader>
                <div className="px-5 py-4">
                    <label htmlFor="owner-remarks" className="mb-1 block text-sm font-semibold text-ink">
                        {approving ? 'Remarks (optional)' : 'What should change?'} {!approving && <span className="text-red-600">*</span>}
                    </label>
                    <textarea
                        id="owner-remarks"
                        maxLength={1000}
                        value={remarks}
                        onChange={(e) => {
                            setRemarks(e.target.value);
                            setError('');
                        }}
                        placeholder={approving ? 'A note for the record' : 'Use the gold chiavari chairs and move the photo wall near the entrance.'}
                        className={cx(textareaClass, 'min-h-24', error && 'border-red-500')}
                    />
                    {error && <p className="mt-1 text-xs text-red-600">{error}</p>}
                </div>
                <DialogFooter className="gap-2 border-t border-black/10 px-5 py-3 sm:gap-2">
                    <button
                        type="button"
                        onClick={onClose}
                        disabled={saving}
                        className="inline-flex items-center justify-center rounded-lg border border-black/15 bg-white px-4 py-2 text-sm font-bold text-ink hover:bg-black/[0.03] disabled:opacity-50"
                    >
                        Cancel
                    </button>
                    <button
                        type="button"
                        onClick={submit}
                        disabled={saving}
                        className={cx(
                            'inline-flex items-center justify-center gap-1.5 rounded-lg px-4 py-2 text-sm font-bold text-white disabled:opacity-60',
                            approving ? 'bg-gold hover:bg-gold-dark' : 'bg-red-600 hover:bg-red-700',
                        )}
                    >
                        {saving ? <Loader2 className="size-4 animate-spin" /> : approving ? <Check className="size-4" /> : <Undo2 className="size-4" />}
                        {approving ? 'Approve' : 'Return'}
                    </button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
