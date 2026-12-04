import { router } from '@inertiajs/react';
import { Copy, FileText, Link2, MessageSquareWarning, Plus, Trash2, Upload, X } from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { toast } from 'sonner';
import { peso } from '@/components/customer/project-types';
import { GoldButton, OutlineButton, Pill, cx, inputClass } from '@/components/dashboard/ui';
import type { CopyFrom, ProposalPage, QuoteLine, VersionDetail } from '@/components/design-specialist/types';
import { VersionDialog, VersionTable, stamp } from '@/components/design-specialist/version-history';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';

/*
 * Design Specialist > project > Proposal:
 *  - the remarks of a returned version first, so they're read before revising;
 *  - the version being prepared: one 2D design file (PDF, JPG, PNG or DOCX), an optional
 *    3D visualization (file, or a Drive / OneDrive link when it's over the limit), and the
 *    quotation (item, quantity, unit, unit price); 10 MB per file;
 *  - Save draft keeps it for later (only the Design Specialist sees it); Submit sends it to
 *    the Project Manager after a confirmation, and needs the 2D design and a complete quotation;
 *  - the version history as a table; a row opens the version in a pop-up (version-history),
 *    whose details load the first time it opens and stay kept in the address (?version=N).
 * The form shows only while it is the Design Specialist's turn.
 */

type Line = { key: string; name: string; quantity: string; unit: string; unitPrice: string };

type Errors = Partial<Record<'design2d' | 'design3d' | 'externalLink' | 'items' | 'proposal', string>>;

let lineSeq = 0;
const newKey = () => `line-${++lineSeq}`;

const toLine = (q: QuoteLine): Line => ({
    key: newKey(),
    name: q.name,
    quantity: String(q.quantity || 1),
    unit: q.unit ?? '',
    // A draft line without a price yet is saved as 0: show it blank.
    unitPrice: q.unitPrice ? String(q.unitPrice) : '',
});

const blankLine = (): Line => ({ key: newKey(), name: '', quantity: '1', unit: '', unitPrice: '' });

const lineTotal = (l: Line) => (Number(l.quantity) || 0) * (Number(l.unitPrice) || 0);

const ext = (name: string) => name.split('.').pop()?.toLowerCase() ?? '';

/** The version in the address (?version=37), if any. */
function versionInAddress(): number | null {
    if (typeof window === 'undefined') return null;
    const v = Number(new URLSearchParams(window.location.search).get('version'));
    return Number.isInteger(v) && v > 0 ? v : null;
}

/** Puts the open version in the address, or takes it out, without a visit. */
function versionToAddress(version: number | null) {
    const url = new URL(window.location.href);
    if (version === null) {
        url.searchParams.delete('version');
        url.searchParams.delete('view'); // the pop-up's tab goes with it
    } else url.searchParams.set('version', String(version));
    window.history.replaceState(window.history.state, '', url.toString());
}

export default function ProposalPanel({
    projectId,
    proposal,
    copyFrom,
    versionDetail,
}: {
    projectId: number;
    proposal: ProposalPage;
    /** Deferred: undefined until it arrives right after the page. */
    copyFrom?: CopyFrom;
    /** The optional prop: the last version asked for with ?version=N (undefined until asked). */
    versionDetail?: VersionDetail | null;
}) {
    // The version pop-up: which version is open, and every version's details once loaded.
    const [open, setOpen] = useState<number | null>(versionInAddress);
    const [details, setDetails] = useState<Record<number, VersionDetail | null>>({});
    const [loading, setLoading] = useState<number | null>(null);
    // "Use in version N": the lines to put in the form (the nonce makes the same lines apply twice).
    const [useLines, setUseLines] = useState<{ items: QuoteLine[]; nonce: number } | null>(null);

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

    const openVersion = (v: number) => {
        setOpen(v);
        versionToAddress(v);
    };
    const close = () => {
        setOpen(null);
        versionToAddress(null);
    };

    return (
        <div className="grid gap-4">
            {proposal.canEdit && proposal.returned && <ReturnedRemarks returned={proposal.returned} onView={() => openVersion(proposal.returned!.version)} />}
            {proposal.canEdit && <VersionForm projectId={projectId} proposal={proposal} copyFrom={copyFrom ?? null} useLines={useLines} />}
            {!proposal.canEdit && proposal.history.length === 0 && (
                <p className="rounded-xl border border-dashed border-black/15 p-4 text-sm text-ink-soft">No design proposal was submitted for this project.</p>
            )}
            {proposal.history.length > 0 && <VersionTable rows={proposal.history} onOpen={openVersion} />}

            <VersionDialog
                rows={proposal.history}
                version={open}
                detail={open === null ? undefined : details[open]}
                onClose={close}
                useLabel={`Use in version ${proposal.nextVersion}`}
                onUse={
                    proposal.canEdit
                        ? (items) => {
                              setUseLines({ items, nonce: Date.now() });
                              close();
                              toast.success(`Quotation from version ${open} put in version ${proposal.nextVersion}. Save the draft to keep it.`);
                          }
                        : null
                }
            />
        </div>
    );
}

function ReturnedRemarks({ returned, onView }: { returned: NonNullable<ProposalPage['returned']>; onView: () => void }) {
    const by = returned.by.charAt(0).toUpperCase() + returned.by.slice(1);

    return (
        <section className="rounded-xl border border-amber-300 bg-amber-50 p-4 sm:p-5">
            <h3 className="flex items-center gap-2 font-bold text-amber-900">
                <MessageSquareWarning className="size-5 shrink-0" /> Revision remarks on version {returned.version}
            </h3>
            <p className="mt-1 text-xs text-amber-900/80">
                {by}
                {returned.at && ` · ${stamp(returned.at)}`}
            </p>
            <p className="mt-2 text-sm break-words whitespace-pre-line text-amber-950">{returned.remarks || 'No remarks were written.'}</p>
            <button type="button" onClick={onView} className="mt-3 text-sm font-bold text-gold-dark hover:underline">
                View version {returned.version}
            </button>
        </section>
    );
}

/* ---------------- The version being prepared ---------------- */

function VersionForm({
    projectId,
    proposal,
    copyFrom,
    useLines,
}: {
    projectId: number;
    proposal: ProposalPage;
    copyFrom: CopyFrom;
    /** Lines picked with "Use in version N" in a version's pop-up. */
    useLines: { items: QuoteLine[]; nonce: number } | null;
}) {
    const draft = proposal.draft;
    const { maxMb, types2d, types3d } = proposal.upload;

    const [lines, setLines] = useState<Line[]>(() => (draft?.items.length ? draft.items.map(toLine) : [blankLine()]));
    const [file2d, setFile2d] = useState<File | null>(null);
    const [file3d, setFile3d] = useState<File | null>(null);
    const [remove3d, setRemove3d] = useState(false);
    const [link, setLink] = useState(draft?.externalLink ?? '');
    const [showLink, setShowLink] = useState(!!draft?.externalLink);
    const [errors, setErrors] = useState<Errors>({});
    const [saving, setSaving] = useState<'draft' | 'submit' | null>(null);
    const [confirming, setConfirming] = useState(false);
    const input2d = useRef<HTMLInputElement>(null);
    const input3d = useRef<HTMLInputElement>(null);

    // After a save, the saved files come back on the draft: the picked files are cleared.
    useEffect(() => {
        setFile2d(null);
        setFile3d(null);
        setRemove3d(false);
        if (input2d.current) input2d.current.value = '';
        if (input3d.current) input3d.current.value = '';
    }, [draft?.savedAt]);

    // "Use in version N" from a version's pop-up replaces the lines.
    useEffect(() => {
        if (!useLines) return;
        setLines(useLines.items.length ? useLines.items.map(toLine) : [blankLine()]);
        setErrors((e) => ({ ...e, items: undefined }));
    }, [useLines]);

    const total = useMemo(() => lines.reduce((sum, l) => sum + lineTotal(l), 0), [lines]);
    const existing2d = draft?.design2d ?? null;
    const existing3d = remove3d ? null : (draft?.design3d ?? null);

    const setLine = (key: string, patch: Partial<Line>) => {
        setLines((ls) => ls.map((l) => (l.key === key ? { ...l, ...patch } : l)));
        setErrors((e) => ({ ...e, items: undefined }));
    };

    const pick = (which: '2d' | '3d', f: File | undefined) => {
        if (!f) return;
        const types = which === '2d' ? types2d : types3d;
        const field = which === '2d' ? 'design2d' : 'design3d';

        if (!types.includes(ext(f.name))) {
            setErrors((e) => ({
                ...e,
                [field]: which === '2d' ? 'The 2D design must be a PDF, JPG, PNG or DOCX file.' : `The 3D visualization must be one of: ${types.join(', ')}.`,
            }));
            return;
        }
        if (f.size > maxMb * 1024 * 1024) {
            setErrors((e) => ({
                ...e,
                [field]:
                    which === '2d'
                        ? `The 2D design must be ${maxMb} MB or smaller.`
                        : `The 3D visualization must be ${maxMb} MB or smaller. For a bigger file, add a Drive or OneDrive link instead.`,
            }));
            return;
        }

        setErrors((e) => ({ ...e, [field]: undefined }));
        if (which === '2d') setFile2d(f);
        else {
            setFile3d(f);
            setRemove3d(false);
        }
    };

    const copy = () => {
        if (!copyFrom) return;
        setLines(copyFrom.items.length ? copyFrom.items.map(toLine) : [blankLine()]);
        setErrors((e) => ({ ...e, items: undefined }));
        toast.success(`Quotation filled in ${copyFrom.label.replace('Copy from ', 'from ')}.`);
    };

    /** Submit's own checks, so the confirmation only opens for a complete version. */
    const checkComplete = (): boolean => {
        const e: Errors = {};
        if (!file2d && !existing2d) e.design2d = 'Upload the 2D design proposal before submitting.';
        const filled = lines.filter((l) => l.name.trim() || l.unitPrice || l.unit.trim());
        if (filled.length === 0) e.items = 'Add at least one line to the quotation before submitting.';
        else if (filled.some((l) => !l.name.trim() || !(Number(l.quantity) >= 1) || !(Number(l.unitPrice) > 0)))
            e.items = 'Every quotation line needs an item name, a quantity and a price before submitting.';
        setErrors(e);
        return Object.keys(e).length === 0;
    };

    const send = (action: 'draft' | 'submit') => {
        setSaving(action);
        setConfirming(false);

        router.post(
            `/design-specialist/projects/${projectId}/proposal`,
            {
                action,
                ...(file2d ? { design2d: file2d } : {}),
                ...(file3d ? { design3d: file3d } : {}),
                remove3d: remove3d ? 1 : 0,
                externalLink: showLink ? link.trim() : '',
                items: lines.map((l) => ({ name: l.name.trim(), quantity: l.quantity || '1', unit: l.unit.trim(), unitPrice: l.unitPrice || '0' })),
            },
            {
                forceFormData: true,
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => {
                    setErrors({});
                    toast.success(
                        action === 'submit'
                            ? `Version ${proposal.nextVersion} was sent to the Project Manager for review.`
                            : `Draft of version ${proposal.nextVersion} saved.`,
                    );
                },
                onError: (server) => {
                    const itemKey = Object.keys(server).find((k) => k.startsWith('items'));
                    setErrors({
                        design2d: server.design2d,
                        design3d: server.design3d,
                        externalLink: server.externalLink,
                        items: itemKey ? server[itemKey] : undefined,
                        proposal: server.proposal ?? server.action,
                    });
                },
                onFinish: () => setSaving(null),
            },
        );
    };

    return (
        <section className="rounded-xl border border-black/10 p-4 sm:p-5">
            <div className="flex flex-wrap items-center gap-2">
                <h3 className="text-lg font-bold text-ink">Version {proposal.nextVersion}</h3>
                {draft && <Pill tone="gray">Draft</Pill>}
                {draft?.savedAt && <span className="ml-auto text-xs text-ink-soft">Saved {stamp(draft.savedAt)}</span>}
            </div>
            <p className="mt-1 text-sm text-ink-soft">
                Save a draft anytime. Submit sends it to the Project Manager for review, then the Owner, then the customer.
            </p>

            {errors.proposal && <p className="mt-3 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">{errors.proposal}</p>}

            {/* Files */}
            <div className="mt-5 grid gap-5 md:grid-cols-2">
                <div className="grid content-start gap-1.5">
                    <p className="text-sm text-ink">
                        2D design proposal <span className="text-red-600">*</span>
                    </p>
                    {file2d || existing2d ? (
                        <PickedFile
                            name={file2d?.name ?? existing2d!.name}
                            url={file2d ? null : existing2d!.url}
                            note={file2d ? 'Not saved yet' : null}
                            action={
                                <button type="button" onClick={() => input2d.current?.click()} className="text-xs font-bold text-gold-dark hover:underline">
                                    Replace
                                </button>
                            }
                        />
                    ) : (
                        <DropButton onClick={() => input2d.current?.click()}>Choose the 2D design</DropButton>
                    )}
                    <p className="text-xs text-ink-soft">One file · PDF, JPG, PNG or DOCX · up to {maxMb} MB</p>
                    <input
                        ref={input2d}
                        type="file"
                        className="hidden"
                        accept={types2d.map((t) => `.${t}`).join(',')}
                        onChange={(e) => pick('2d', e.target.files?.[0])}
                    />
                    {errors.design2d && <p className="text-xs text-red-600">{errors.design2d}</p>}
                </div>

                <div className="grid content-start gap-1.5">
                    <p className="text-sm text-ink">
                        3D visualization <span className="text-ink-soft">(optional)</span>
                    </p>
                    {file3d || existing3d ? (
                        <PickedFile
                            name={file3d?.name ?? existing3d!.name}
                            url={file3d ? null : existing3d!.url}
                            note={file3d ? 'Not saved yet' : null}
                            action={
                                <button
                                    type="button"
                                    aria-label="Remove the 3D file"
                                    onClick={() => {
                                        if (file3d) {
                                            setFile3d(null);
                                            if (input3d.current) input3d.current.value = '';
                                        } else setRemove3d(true);
                                    }}
                                    className="rounded p-1 text-ink-soft hover:bg-black/5"
                                >
                                    <X className="size-4" />
                                </button>
                            }
                        />
                    ) : (
                        <DropButton onClick={() => input3d.current?.click()}>Choose a 3D file</DropButton>
                    )}
                    <p className="text-xs text-ink-soft">PDF, image or raw 3D file · up to {maxMb} MB</p>
                    <input
                        ref={input3d}
                        type="file"
                        className="hidden"
                        accept={types3d.map((t) => `.${t}`).join(',')}
                        onChange={(e) => pick('3d', e.target.files?.[0])}
                    />
                    {errors.design3d && <p className="text-xs text-red-600">{errors.design3d}</p>}

                    {showLink ? (
                        <div className="mt-1 grid gap-1">
                            <label htmlFor="ds-link" className="text-xs text-ink-soft">
                                Drive or OneDrive link (for a file over {maxMb} MB)
                            </label>
                            <div className="flex gap-2">
                                <input
                                    id="ds-link"
                                    type="url"
                                    className={inputClass}
                                    placeholder="https://drive.google.com/…"
                                    value={link}
                                    onChange={(e) => {
                                        setLink(e.target.value);
                                        setErrors((x) => ({ ...x, externalLink: undefined }));
                                    }}
                                />
                                <button
                                    type="button"
                                    aria-label="Remove the link"
                                    onClick={() => {
                                        setShowLink(false);
                                        setLink('');
                                    }}
                                    className="rounded-lg border border-black/15 px-2 text-ink-soft hover:bg-black/5"
                                >
                                    <X className="size-4" />
                                </button>
                            </div>
                            {errors.externalLink && <p className="text-xs text-red-600">{errors.externalLink}</p>}
                        </div>
                    ) : (
                        <button
                            type="button"
                            onClick={() => setShowLink(true)}
                            className="inline-flex w-fit items-center gap-1.5 text-xs font-bold text-gold-dark hover:underline"
                        >
                            <Link2 className="size-3.5" /> Bigger file? Add a Drive or OneDrive link
                        </button>
                    )}
                </div>
            </div>

            {/* Quotation */}
            <div className="mt-6">
                <div className="mb-2 flex flex-wrap items-center gap-2">
                    <p className="text-sm text-ink">
                        Quotation <span className="text-red-600">*</span>
                    </p>
                    {copyFrom && (
                        <button type="button" onClick={copy} className="ml-auto inline-flex items-center gap-1.5 text-xs font-bold text-gold-dark hover:underline">
                            <Copy className="size-3.5" /> {copyFrom.label}
                        </button>
                    )}
                </div>

                {/* Tablet and up: one row per line. Phones: each line stacks. */}
                <div className="hidden grid-cols-[minmax(0,1fr)_5rem_6rem_8rem_7rem_2rem] gap-2 px-1 text-xs text-ink-soft md:grid">
                    <span>Item</span>
                    <span>Qty</span>
                    <span>Unit</span>
                    <span>Unit price (₱)</span>
                    <span className="text-right">Subtotal</span>
                    <span />
                </div>
                <ul className="grid gap-2">
                    {lines.map((l, i) => (
                        <li
                            key={l.key}
                            className="grid grid-cols-2 gap-2 rounded-lg border border-black/10 p-2 md:grid-cols-[minmax(0,1fr)_5rem_6rem_8rem_7rem_2rem] md:items-center md:border-0 md:p-0"
                        >
                            <input
                                aria-label={`Item ${i + 1}`}
                                className={cx(inputClass, 'col-span-2 md:col-span-1')}
                                placeholder="Stage backdrop"
                                maxLength={150}
                                value={l.name}
                                onChange={(e) => setLine(l.key, { name: e.target.value })}
                            />
                            <input
                                aria-label={`Quantity of item ${i + 1}`}
                                className={inputClass}
                                type="number"
                                min={1}
                                step={1}
                                inputMode="numeric"
                                value={l.quantity}
                                onChange={(e) => setLine(l.key, { quantity: e.target.value })}
                            />
                            <input
                                aria-label={`Unit of item ${i + 1}`}
                                className={inputClass}
                                placeholder="set"
                                maxLength={20}
                                value={l.unit}
                                onChange={(e) => setLine(l.key, { unit: e.target.value })}
                            />
                            <input
                                aria-label={`Unit price of item ${i + 1}`}
                                className={cx(inputClass, 'col-span-2 md:col-span-1')}
                                type="number"
                                min={0}
                                step="0.01"
                                inputMode="decimal"
                                placeholder="0.00"
                                value={l.unitPrice}
                                onChange={(e) => setLine(l.key, { unitPrice: e.target.value })}
                            />
                            <span className="text-sm font-semibold text-ink md:text-right">{peso(lineTotal(l))}</span>
                            <button
                                type="button"
                                aria-label={`Remove item ${i + 1}`}
                                onClick={() => setLines((ls) => (ls.length > 1 ? ls.filter((x) => x.key !== l.key) : [blankLine()]))}
                                className="justify-self-end rounded p-1.5 text-ink-soft hover:bg-black/5 hover:text-red-600"
                            >
                                <Trash2 className="size-4" />
                            </button>
                        </li>
                    ))}
                </ul>
                <button
                    type="button"
                    onClick={() => setLines((ls) => [...ls, blankLine()])}
                    className="mt-2 inline-flex items-center gap-1.5 text-sm font-bold text-gold-dark hover:underline"
                >
                    <Plus className="size-4" /> Add item
                </button>
                {errors.items && <p className="mt-2 text-xs text-red-600">{errors.items}</p>}

                <div className="mt-3 flex items-baseline justify-between border-t border-black/10 pt-3">
                    <span className="font-bold text-ink">Total</span>
                    <span className="text-xl font-bold text-ink">{peso(total)}</span>
                </div>
            </div>

            <div className="mt-5 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                <OutlineButton onClick={() => send('draft')} disabled={saving !== null}>
                    {saving === 'draft' ? 'Saving…' : 'Save draft'}
                </OutlineButton>
                <GoldButton onClick={() => checkComplete() && setConfirming(true)} disabled={saving !== null}>
                    {saving === 'submit' ? 'Submitting…' : 'Submit for PM review'}
                </GoldButton>
            </div>

            <Dialog open={confirming} onOpenChange={setConfirming}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>Submit version {proposal.nextVersion}?</DialogTitle>
                        <DialogDescription>
                            The Project Manager will be emailed to review it. You can&apos;t change this version while it is being reviewed.
                        </DialogDescription>
                    </DialogHeader>
                    <dl className="grid gap-2 rounded-lg border border-black/10 p-3 text-sm">
                        <div className="flex justify-between gap-3">
                            <dt className="text-ink-soft">2D design</dt>
                            <dd className="truncate font-semibold text-ink">{file2d?.name ?? existing2d?.name}</dd>
                        </div>
                        <div className="flex justify-between gap-3">
                            <dt className="text-ink-soft">3D visualization</dt>
                            <dd className="truncate font-semibold text-ink">
                                {file3d?.name ?? existing3d?.name ?? (showLink && link.trim() ? 'Link' : 'None')}
                            </dd>
                        </div>
                        <div className="flex justify-between gap-3 border-t border-black/10 pt-2">
                            <dt className="text-ink-soft">Quotation total</dt>
                            <dd className="font-bold text-ink">{peso(total)}</dd>
                        </div>
                    </dl>
                    <DialogFooter>
                        <OutlineButton onClick={() => setConfirming(false)}>Cancel</OutlineButton>
                        <GoldButton onClick={() => send('submit')}>Submit</GoldButton>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </section>
    );
}

function DropButton({ onClick, children }: { onClick: () => void; children: string }) {
    return (
        <button
            type="button"
            onClick={onClick}
            className="flex items-center justify-center gap-2 rounded-lg border border-dashed border-black/25 bg-black/[0.02] px-3 py-4 text-sm font-semibold text-ink hover:border-gold hover:bg-gold/5"
        >
            <Upload className="size-4 text-gold-dark" /> {children}
        </button>
    );
}

function PickedFile({ name, url, note, action }: { name: string; url: string | null; note: string | null; action: ReactNode }) {
    return (
        <div className="flex items-center gap-3 rounded-lg border border-black/15 px-3 py-2 text-sm">
            <FileText className="size-4 shrink-0 text-gold-dark" />
            <span className="min-w-0 flex-1">
                <span className="block truncate text-ink" title={name}>
                    {url ? (
                        <a href={url} target="_blank" rel="noopener" className="hover:underline">
                            {name}
                        </a>
                    ) : (
                        name
                    )}
                </span>
                {note && <span className="block text-xs text-ink-soft">{note}</span>}
            </span>
            {action}
        </div>
    );
}
