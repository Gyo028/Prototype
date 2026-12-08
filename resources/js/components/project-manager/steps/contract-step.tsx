import { router } from '@inertiajs/react';
import { Check, ChevronDown, Download, ExternalLink, FileSignature, FileText, History, Loader2, Lock, MessageSquareWarning, PenLine, Pencil, ShieldCheck, X } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { toast } from 'sonner';
import { formatDate, formatTime } from '@/components/customer/project-types';
import { Pill, cx, inputClass, textareaClass } from '@/components/dashboard/ui';
import type { PillTone } from '@/components/dashboard/ui';
import { formatDateTime, peso } from '@/components/project-manager/request-details';
import { PROJECTS_URL, WaitingNotice } from '@/components/project-manager/steps/step-ui';
import type { StepProps } from '@/components/project-manager/steps/step-ui';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { waitingReason } from '@/data/project-manager/projects';
import type { ContractStatus, ContractSubmission, ContractVersion, Project } from '@/data/project-manager/projects';
import { eventTimeProblem } from '@/lib/event-times';

/*
 * Project Manager > Projects > Contract, as one card laid out like the customer's:
 *  - Top: the contract code and version, where it stands, the contract price, and the
 *    final bill once the customer has signed (signing issues it).
 *  - What the customer reported as wrong, while it waits for a correction.
 *  - Before signing: the event details printed on it, View contract and Edit details
 *    (venue, guest count, event time). Saving issues a corrected version.
 *  - Once signed: the signed copy as a file (View in a new tab, Download) with how and
 *    when it was signed, and a link to the unsigned contract to compare; Reject and
 *    Verify in a bar that stays in view.
 *  - Once verified: the fully signed contract.
 *  - Earlier versions, folded, each with why it was replaced or not accepted.
 */

const STATUS: Record<ContractStatus, { label: string; tone: PillTone }> = {
    issued: { label: 'Waiting for the customer to sign', tone: 'gray' },
    signed: { label: 'Waiting for your verification', tone: 'yellow' },
    verified: { label: 'Verified', tone: 'green' },
    rejected: { label: 'Not accepted', tone: 'red' },
    replaced: { label: 'Replaced', tone: 'gray' },
};

type DialogKey = 'verify' | 'reject' | 'edit' | null;

export default function ContractStep({ project, usingSample }: StepProps) {
    const c = project.contract;
    const [dialog, setDialog] = useState<DialogKey>(null);

    if (!c) {
        return (
            <WaitingNotice>
                <b>{waitingReason(project, 'contract')}</b>
            </WaitingNotice>
        );
    }

    const status = STATUS[c.status];
    const previous = c.history[0] ?? null;
    const reportOpen = c.status === 'issued' && c.correction !== null;

    return (
        <section className="overflow-clip rounded-xl border border-black/10 bg-white">
            <div className="px-4 py-3 sm:px-5">
                <div className="flex flex-wrap items-center gap-x-2 gap-y-1">
                    <h3 className="text-base font-bold text-ink sm:text-lg">
                        {c.code} · Version {c.version}
                    </h3>
                    <Pill tone={status.tone}>{status.label}</Pill>
                    <span className="ml-auto text-lg font-bold text-ink">{peso(c.amount)}</span>
                </div>
                <p className="text-sm text-ink-soft">{statusLine(c)}</p>
                {c.finalBill && (
                    <p className="text-sm text-ink-soft">
                        Final bill {peso(c.finalBill.amount)} · due by {formatDate(c.finalBill.dueDate)}
                    </p>
                )}
            </div>

            {reportOpen && (
                <div role="alert" className="flex flex-col gap-3 border-t border-amber-200 bg-amber-50 px-4 py-3 sm:flex-row sm:items-start sm:px-5">
                    <MessageSquareWarning className="hidden size-5 shrink-0 text-amber-700 sm:block" />
                    <div className="min-w-0 flex-1 text-sm">
                        <p className="font-bold text-ink">The customer reported a problem · {formatDateTime(c.correction!.requestedAt)}</p>
                        <p className="break-words whitespace-pre-line text-ink">“{c.correction!.note}”</p>
                        <p className="mt-1 text-xs text-ink-soft">
                            Their own name, contact number and address are corrected by the customer in My Profile. Event details are yours to correct.
                        </p>
                    </div>
                    {c.canEdit && (
                        <ActionButton onClick={() => setDialog('edit')} icon={<Pencil className="size-4" />}>
                            Edit details
                        </ActionButton>
                    )}
                </div>
            )}

            {c.status === 'issued' && previous && previous.status !== 'issued' && (
                <p className="border-t border-black/10 bg-neutral-50 px-4 py-2 text-sm text-ink-soft sm:px-5">
                    {previous.status === 'rejected'
                        ? `Version ${previous.version} was not accepted: ${previous.rejectionReason ?? 'no reason given'}`
                        : `Version ${previous.version} was replaced: ${previous.replacedReason ?? 'details corrected'}`}
                </p>
            )}

            <div className="border-t border-black/10 px-4 py-4 sm:px-5">
                {c.status === 'issued' ? (
                    <Unsigned project={project} contract={c} onEdit={() => setDialog('edit')} />
                ) : (
                    <Signed contract={c} />
                )}
            </div>

            {c.status === 'signed' && (
                <div className="sticky bottom-0 z-10 flex flex-col gap-3 border-t border-black/10 bg-[#fcfcfc]/95 px-4 py-3 backdrop-blur sm:flex-row sm:items-center sm:px-5">
                    <p className="flex-1 text-sm text-ink-soft">Open the signed copy, then decide.</p>
                    <div className="grid grid-cols-2 gap-2 sm:flex">
                        <button
                            type="button"
                            onClick={() => setDialog('reject')}
                            className="inline-flex items-center justify-center gap-1.5 rounded-lg border border-red-400 bg-white px-3 py-2 text-sm font-bold text-red-700 hover:bg-red-50"
                        >
                            <X className="size-4" /> Reject
                        </button>
                        <button
                            type="button"
                            onClick={() => setDialog('verify')}
                            className="inline-flex items-center justify-center gap-1.5 rounded-lg bg-gold px-4 py-2 text-sm font-bold text-white hover:bg-gold-dark"
                        >
                            <Check className="size-4" /> Verify
                        </button>
                    </div>
                </div>
            )}

            {c.history.length > 0 && <EarlierVersions versions={c.history} />}

            {c.status === 'signed' && (
                <>
                    <VerifyDialog open={dialog === 'verify'} onClose={() => setDialog(null)} project={project} contract={c} usingSample={usingSample} />
                    <RejectDialog open={dialog === 'reject'} onClose={() => setDialog(null)} project={project} contract={c} usingSample={usingSample} />
                </>
            )}
            {c.canEdit && <EditDialog open={dialog === 'edit'} onClose={() => setDialog(null)} project={project} contract={c} usingSample={usingSample} />}
        </section>
    );
}

/** "Issued Dec 3, 2026, 9:00 AM · e-signed Dec 5 …" */
function statusLine(c: ContractSubmission): string {
    return [
        `Issued ${formatDateTime(c.issuedAt)}`,
        c.signedAt && signedText(c),
        c.status === 'verified' && c.reviewedAt && `verified by ${c.reviewedBy ?? 'Project Manager'} ${formatDateTime(c.reviewedAt)}`,
    ]
        .filter(Boolean)
        .join(' · ');
}

function signedText(c: ContractVersion): string {
    const when = c.signedAt ? formatDateTime(c.signedAt) : '';
    return c.signMethod === 'electronic' ? `e-signed${c.signerName ? ` by ${c.signerName}` : ''} ${when}` : `signed copy uploaded ${when}`;
}

/* ---------------- Before signing ---------------- */

function Unsigned({ project, contract: c, onEdit }: { project: Project; contract: ContractSubmission; onEdit: () => void }) {
    const d = c.details;
    const rows: [string, ReactNode][] = [
        ['Venue', d.venue],
        ...(d.guests !== null ? [['Guests', String(d.guests)] as [string, ReactNode]] : []),
        ...(d.startTime && d.endTime ? [['Event time', `${formatTime(d.startTime)} – ${formatTime(d.endTime)}`] as [string, ReactNode]] : []),
        ['Client', project.customer.name],
    ];

    return (
        <div className="grid gap-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
            <div className="grid content-start gap-3">
                <FileTile kind="Contract · PDF" file={c.file} />
                <div className="flex flex-wrap gap-2">
                    {c.canEdit && (
                        <ActionButton onClick={onEdit} icon={<Pencil className="size-4" />}>
                            Edit details
                        </ActionButton>
                    )}
                </div>
            </div>
            <div className="rounded-xl bg-neutral-50 px-3 py-2.5">
                <p className="mb-1 text-[11px] font-semibold text-ink-soft uppercase">Printed on the contract</p>
                <dl className="divide-y divide-black/5 text-sm">
                    {rows.map(([label, value]) => (
                        <div key={label} className="flex justify-between gap-3 py-1.5">
                            <dt className="text-ink-soft">{label}</dt>
                            <dd className="text-right break-words text-ink">{value}</dd>
                        </div>
                    ))}
                </dl>
            </div>
        </div>
    );
}

/* ---------------- Signed ---------------- */

function Signed({ contract: c }: { contract: ContractSubmission }) {
    const signed = c.signedFile;

    return (
        <div className="grid gap-3">
            {c.executedFile && <FileTile kind="Fully signed contract · PDF" file={c.executedFile} />}
            {signed && <FileTile kind={`Signed copy · ${(signed.extension ?? 'file').toUpperCase()}`} file={signed} note={signedText(c)} />}
            <p className="flex items-center gap-1.5 text-sm text-ink-soft">
                <FileText className="size-4 shrink-0" />
                <span>
                    Compare with the contract issued:{' '}
                    {c.file.url ? (
                        <a href={c.file.url} target="_blank" rel="noreferrer" className="font-bold text-gold-dark hover:underline">
                            View unsigned contract
                        </a>
                    ) : (
                        <span className="font-bold">View unsigned contract</span>
                    )}
                </span>
            </p>

            {c.status === 'rejected' && c.rejectionReason && (
                <p className="rounded-lg bg-red-50 px-3 py-2 text-sm text-ink">
                    <b>Not accepted{c.reviewedAt ? ` · ${formatDateTime(c.reviewedAt)}` : ''}:</b> {c.rejectionReason}
                </p>
            )}
        </div>
    );
}

/* ---------------- Earlier versions ---------------- */

function EarlierVersions({ versions }: { versions: ContractVersion[] }) {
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
                <ul className="grid gap-2 px-4 pb-4 sm:px-5">
                    {versions.map((v) => (
                        <li key={v.id} className="rounded-lg border border-black/10 bg-white p-3 text-sm">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <span>
                                    <span className="font-bold text-ink">Version {v.version}</span>
                                    <span className="text-ink-soft"> · {v.signedAt ? signedText(v) : `issued ${formatDateTime(v.issuedAt)}`}</span>
                                </span>
                                <Pill tone={STATUS[v.status].tone}>{STATUS[v.status].label}</Pill>
                            </div>
                            {(v.rejectionReason || v.replacedReason) && <p className="mt-1.5 text-ink">{v.rejectionReason ?? v.replacedReason}</p>}
                            {v.correction && <p className="mt-1 text-ink-soft">The customer reported: “{v.correction.note}”</p>}
                            <div className="mt-2 flex flex-wrap gap-x-3 text-xs font-bold text-gold-dark">
                                <a href={v.file.url || undefined} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1 hover:underline">
                                    <ExternalLink className="size-3.5" /> Contract
                                </a>
                                {v.signedFile && (
                                    <a href={v.signedFile.url || undefined} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1 hover:underline">
                                        <ExternalLink className="size-3.5" /> Signed copy
                                    </a>
                                )}
                            </div>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}

/* ---------------- Pieces ---------------- */

const linkButton = 'inline-flex items-center justify-center gap-1.5 rounded-lg border border-black/15 bg-white px-3 py-1.5 text-sm font-bold text-ink hover:border-gold';

function ActionButton({ onClick, icon, children }: { onClick: () => void; icon: ReactNode; children: ReactNode }) {
    return (
        <button type="button" onClick={onClick} className={linkButton}>
            {icon} {children}
        </button>
    );
}

/** A file as a tile: what it is, its name, then View in a new tab and Download. */
function FileTile({ kind, file, note }: { kind: string; file: { name: string; url: string }; note?: string }) {
    const download = file.url ? `${file.url}${file.url.includes('?') ? '&' : '?'}download=1` : undefined;

    return (
        <div className="flex flex-col gap-3 rounded-lg border border-black/10 p-3 sm:flex-row sm:items-center">
            <div className="flex min-w-0 flex-1 items-center gap-3">
                <span className="flex size-10 shrink-0 items-center justify-center rounded-lg bg-gold/10 text-gold-dark">
                    <FileSignature className="size-5" />
                </span>
                <div className="min-w-0">
                    <p className="text-[11px] text-ink-soft">{kind}</p>
                    <p className="truncate text-sm font-semibold text-ink" title={file.name}>
                        {file.name}
                    </p>
                    {note && (
                        <p className="flex items-center gap-1 text-xs text-ink-soft">
                            <PenLine className="size-3.5 shrink-0" />
                            <span className="first-letter:uppercase">{note}</span>
                        </p>
                    )}
                </div>
            </div>
            {file.url ? (
                <div className="grid grid-cols-2 gap-2 sm:flex">
                    <a href={file.url} target="_blank" rel="noreferrer" className={linkButton}>
                        <ExternalLink className="size-4" /> View in new tab
                    </a>
                    <a href={download} className={linkButton}>
                        <Download className="size-4" /> Download
                    </a>
                </div>
            ) : (
                <p className="text-xs text-ink-soft">Opens with the real data.</p>
            )}
        </div>
    );
}

/* ---------------- Dialogs ---------------- */

type DialogProps = { open: boolean; onClose: () => void; project: Project; contract: ContractSubmission; usingSample: boolean };

function DialogShell({ open, onClose, saving, title, description, children, footer }: {
    open: boolean;
    onClose: () => void;
    saving: boolean;
    title: string;
    description: string;
    children: ReactNode;
    footer: ReactNode;
}) {
    return (
        <Dialog open={open} onOpenChange={(o) => !saving && !o && onClose()}>
            <DialogContent className="max-h-[92vh] gap-0 overflow-y-auto p-0 sm:max-w-md">
                <DialogHeader className="border-b border-black/10 px-5 py-4 pr-12 text-left">
                    <DialogTitle>{title}</DialogTitle>
                    <DialogDescription>{description}</DialogDescription>
                </DialogHeader>
                <div className="grid gap-3 px-5 py-4">{children}</div>
                <DialogFooter className="gap-2 border-t border-black/10 px-5 py-3 sm:gap-2">
                    <button
                        type="button"
                        onClick={onClose}
                        disabled={saving}
                        className="inline-flex items-center justify-center rounded-lg border border-black/15 bg-white px-4 py-2 text-sm font-bold text-ink hover:bg-black/[0.03] disabled:opacity-50"
                    >
                        Cancel
                    </button>
                    {footer}
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

function VerifyDialog({ open, onClose, project, contract: c, usingSample }: DialogProps) {
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState('');

    const submit = () => {
        if (usingSample) {
            toast.info('Verifying works with the real data.');
            return;
        }
        router.patch(`${PROJECTS_URL}/${project.id}/contract/approve`, {}, {
            preserveScroll: true,
            onStart: () => setSaving(true),
            onFinish: () => setSaving(false),
            onSuccess: () => {
                onClose();
                toast.success(`${c.code} verified. The customer was emailed and the project moved to Fabrication.`);
            },
            onError: (err) => setError(err.remarks ?? 'The contract could not be verified.'),
        });
    };

    return (
        <Dialog open={open} onOpenChange={(o) => !saving && !o && onClose()}>
            <DialogContent className="gap-0 p-0 sm:max-w-md">
                <DialogHeader className="flex-row items-start gap-3 px-5 pt-5 pb-4 pr-12 text-left">
                    <span className="flex size-10 shrink-0 items-center justify-center rounded-lg bg-emerald-50 text-emerald-700">
                        <ShieldCheck className="size-5" />
                    </span>
                    <div className="grid gap-0.5">
                        <DialogTitle>Verify this contract?</DialogTitle>
                        <DialogDescription>This can&apos;t be undone. Work on the project starts right away.</DialogDescription>
                    </div>
                </DialogHeader>

                <div className="mx-5 mb-4 rounded-lg border border-black/10 p-3 text-sm">
                    <div className="flex items-baseline justify-between gap-3">
                        <span className="font-bold text-ink">
                            {c.code} · Version {c.version}
                        </span>
                        <span className="font-bold text-ink">{peso(c.amount)}</span>
                    </div>
                    <p className="text-ink-soft">
                        {[project.customer.name, project.eventType, project.eventDate && formatDate(project.eventDate)].filter(Boolean).join(' · ')}
                    </p>
                    <div className="mt-2 flex flex-wrap items-center justify-between gap-2 border-t border-black/10 pt-2">
                        <span className="inline-flex items-center gap-1.5 text-ink-soft">
                            <PenLine className="size-4 shrink-0" />
                            <span className="first-letter:uppercase">{signedText(c)}</span>
                        </span>
                        {c.signedFile?.url && (
                            <a href={c.signedFile.url} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1 text-xs font-bold text-gold-dark hover:underline">
                                <ExternalLink className="size-3.5" /> Open signed copy
                            </a>
                        )}
                    </div>
                </div>

                {error && <p className="mx-5 mb-3 text-sm text-red-600">{error}</p>}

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
                        className="inline-flex items-center justify-center gap-1.5 rounded-lg bg-gold px-4 py-2 text-sm font-bold text-white hover:bg-gold-dark disabled:opacity-70"
                    >
                        {saving ? <Loader2 className="size-4 animate-spin" /> : <Check className="size-4" />} {saving ? 'Verifying…' : 'Verify contract'}
                    </button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

function RejectDialog({ open, onClose, project, contract: c, usingSample }: DialogProps) {
    const [remarks, setRemarks] = useState('');
    const [error, setError] = useState('');
    const [saving, setSaving] = useState(false);

    const submit = () => {
        if (!remarks.trim()) {
            setError('Tell the customer why the signed contract was not accepted.');
            return;
        }
        if (usingSample) {
            toast.info('Rejecting works with the real data.');
            return;
        }
        router.patch(`${PROJECTS_URL}/${project.id}/contract/reject`, { remarks: remarks.trim() }, {
            preserveScroll: true,
            onStart: () => setSaving(true),
            onFinish: () => setSaving(false),
            onSuccess: () => {
                onClose();
                toast.success(`Version ${c.version} was not accepted. The customer was emailed the reason and version ${c.version + 1} to sign.`);
            },
            onError: (err) => setError(err.remarks ?? 'The decision could not be saved.'),
        });
    };

    return (
        <DialogShell
            open={open}
            onClose={onClose}
            saving={saving}
            title={`Reject version ${c.version}`}
            description={`The customer is emailed your reason and signs version ${c.version + 1}.`}
            footer={
                <button type="button" onClick={submit} disabled={saving} className="inline-flex items-center justify-center gap-1.5 rounded-lg bg-red-600 px-4 py-2 text-sm font-bold text-white hover:bg-red-700 disabled:opacity-60">
                    {saving ? <Loader2 className="size-4 animate-spin" /> : <X className="size-4" />} Reject
                </button>
            }
        >
            <label htmlFor="contract-remarks" className="text-sm font-semibold text-ink">
                Reason <span className="text-red-600">*</span>
            </label>
            <textarea
                id="contract-remarks"
                maxLength={1000}
                value={remarks}
                onChange={(e) => {
                    setRemarks(e.target.value);
                    if (error) setError('');
                }}
                placeholder="Page 3 is not signed. Please sign every page and upload it again."
                className={cx(textareaClass, error && 'border-red-500')}
            />
            {error && <p className="text-xs text-red-600">{error}</p>}
        </DialogShell>
    );
}

function EditDialog({ open, onClose, project, contract: c, usingSample }: DialogProps) {
    const d = c.details;
    const standard = d.startTime !== null;
    const [form, setForm] = useState({ venue: d.venue, guests: d.guests === null ? '' : String(d.guests), startTime: d.startTime ?? '', endTime: d.endTime ?? '' });
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [saving, setSaving] = useState(false);

    const set = (key: keyof typeof form, value: string) => {
        setForm((f) => ({ ...f, [key]: value }));
        setErrors((e) => ({ ...e, [key]: '' }));
    };

    const submit = () => {
        const e: Record<string, string> = {};
        if (!form.venue.trim()) e.venue = 'Enter the venue.';
        if (standard && !(Number(form.guests) >= 1)) e.guests = 'Enter the expected number of guests.';
        if (standard && !form.startTime) e.startTime = 'Choose a valid start time.';
        if (standard && !form.endTime) e.endTime = 'Choose a valid end time.';
        else if (standard && form.startTime && eventTimeProblem(form.startTime, form.endTime)) e.endTime = eventTimeProblem(form.startTime, form.endTime) ?? '';
        setErrors(e);
        if (Object.values(e).some(Boolean)) return;

        if (usingSample) {
            toast.info('Editing works with the real data.');
            return;
        }
        router.patch(
            `${PROJECTS_URL}/${project.id}/contract/details`,
            standard ? { venue: form.venue.trim(), guests: Number(form.guests), startTime: form.startTime, endTime: form.endTime } : { venue: form.venue.trim() },
            {
                preserveScroll: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
                onSuccess: () => {
                    onClose();
                    toast.success(`Version ${c.version + 1} was issued with the corrected details. The customer was emailed.`);
                },
                onError: (err) => setErrors(err as Record<string, string>),
            },
        );
    };

    const field = (key: keyof typeof form, label: string, input: ReactNode) => (
        <div>
            <label htmlFor={`contract-${key}`} className="mb-1 block text-sm font-semibold text-ink">
                {label}
            </label>
            {input}
            {errors[key] && <p className="mt-1 text-xs text-red-600">{errors[key]}</p>}
        </div>
    );

    return (
        <DialogShell
            open={open}
            onClose={onClose}
            saving={saving}
            title="Edit contract details"
            description={`Saving issues version ${c.version + 1} and emails the customer. Version ${c.version} can no longer be signed.`}
            footer={
                <button type="button" onClick={submit} disabled={saving} className="inline-flex items-center justify-center gap-1.5 rounded-lg bg-gold px-4 py-2 text-sm font-bold text-white hover:bg-gold-dark disabled:opacity-60">
                    {saving ? <Loader2 className="size-4 animate-spin" /> : <Check className="size-4" />} Save and issue v{c.version + 1}
                </button>
            }
        >
            {field('venue', 'Venue', <input id="contract-venue" maxLength={255} value={form.venue} onChange={(e) => set('venue', e.target.value)} className={cx(inputClass, errors.venue && 'border-red-500')} />)}
            {standard && (
                <>
                    {field('guests', 'Guests', <input id="contract-guests" type="number" min={1} inputMode="numeric" value={form.guests} onChange={(e) => set('guests', e.target.value)} className={cx(inputClass, errors.guests && 'border-red-500')} />)}
                    <div className="grid grid-cols-2 gap-3">
                        {field('startTime', 'Event starts', <input id="contract-startTime" type="time" value={form.startTime} onChange={(e) => set('startTime', e.target.value)} className={cx(inputClass, errors.startTime && 'border-red-500')} />)}
                        {field('endTime', 'Event ends', <input id="contract-endTime" type="time" value={form.endTime} onChange={(e) => set('endTime', e.target.value)} className={cx(inputClass, errors.endTime && 'border-red-500')} />)}
                    </div>
                </>
            )}
            <div className="grid gap-1 rounded-lg bg-neutral-50 px-3 py-2.5 text-sm">
                <p className="flex justify-between gap-3 text-ink-soft">
                    <span className="inline-flex items-center gap-1.5">
                        <Lock className="size-3.5" /> Contract price
                    </span>
                    <span className="text-ink">{peso(c.amount)}</span>
                </p>
                <p className="flex justify-between gap-3 text-ink-soft">
                    <span className="inline-flex items-center gap-1.5">
                        <Lock className="size-3.5" /> Event date
                    </span>
                    <span className="text-ink">{formatDate(project.eventDate)}</span>
                </p>
                <p className="text-xs text-ink-soft">The price comes from the approved quotation and the date from the schedule.</p>
            </div>
        </DialogShell>
    );
}
