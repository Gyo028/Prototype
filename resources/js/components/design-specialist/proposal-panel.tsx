import { router } from '@inertiajs/react';
import { AlertCircle, CheckCircle2, CircleDashed, Copy, Eye, FileText, Link2, MessageSquareWarning, Plus, Replace, Trash2, Upload, X } from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import type { DragEvent, ReactNode } from 'react';
import { toast } from 'sonner';
import { peso } from '@/components/customer/project-types';
import { GoldButton, OutlineButton, Pill, cx, inputClass, textareaClass } from '@/components/dashboard/ui';
import type { CopyFrom, ProposalFile, ProposalPage, QuoteLine } from '@/components/design-specialist/types';
import { VersionDialog, VersionTable, stamp, useVersionPopup } from '@/components/design-specialist/version-history';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';

/*
 * Design Specialist > project > Proposal.
 * The design itself is made in other software; this is where a version is prepared and sent:
 *
 *  Left, the work in numbered parts:
 *    1. Design files: one 2D design file (PDF, JPG, PNG or DOCX) with a thumbnail, Preview and
 *       Replace; an optional 3D visualization (drop a file, or a Drive / OneDrive link when it's
 *       over the limit); 10 MB per file.
 *    2. Quotation: item, quantity, unit (suggested, anything allowed: it's a label, the subtotal
 *       is quantity × unit price) and unit price; a named line without a price says so.
 *    3. Note to the Project Manager (optional, staff only).
 *  Right, staying in view while scrolling (under the form on phones):
 *    - the remarks of the returned version ("What to change"), with View version N;
 *    - the version card: a live checklist, the total (and the change from the last version),
 *      Submit for PM review and Save draft, and an "Unsaved changes" line.
 *  Saving happens only on Save draft (no auto-save); leaving with unsaved changes asks first.
 *  Below: the version history table; a row opens the version's pop-up (version-history).
 */

type Line = { key: string; name: string; quantity: string; unit: string; unitPrice: string };

type Errors = Partial<Record<'design2d' | 'design3d' | 'externalLink' | 'items' | 'designerNotes' | 'proposal', string>>;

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

const isBlank = (l: Line) => !l.name.trim() && !l.unitPrice && !l.unit.trim();

/** A named line still missing a price (or a quantity). */
const needsPrice = (l: Line) => !!l.name.trim() && (!(Number(l.unitPrice) > 0) || !(Number(l.quantity) >= 1));

const ext = (name: string) => name.split('.').pop()?.toLowerCase() ?? '';

const isImage = (name: string) => ['jpg', 'jpeg', 'png', 'webp'].includes(ext(name));

const sizeText = (bytes: number) => (bytes >= 1024 * 1024 ? `${(bytes / 1024 / 1024).toFixed(1)} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`);

export default function ProposalPanel({
    projectId,
    proposal,
    copyFrom,
}: {
    projectId: number;
    proposal: ProposalPage;
    /** Deferred: undefined until it arrives right after the page. */
    copyFrom?: CopyFrom;
}) {
    const popup = useVersionPopup();
    // "Use in version N": the lines to put in the form (the nonce makes the same lines apply twice).
    const [useLines, setUseLines] = useState<{ items: QuoteLine[]; nonce: number } | null>(null);

    return (
        <div className="grid gap-5">
            {proposal.canEdit && (
                <VersionForm
                    projectId={projectId}
                    proposal={proposal}
                    copyFrom={copyFrom ?? null}
                    useLines={useLines}
                    onViewReturned={() => proposal.returned && popup.openVersion(proposal.returned.version)}
                />
            )}
            {!proposal.canEdit && proposal.history.length === 0 && (
                <p className="rounded-xl border border-dashed border-black/15 p-4 text-sm text-ink-soft">No design proposal was submitted for this project.</p>
            )}
            {proposal.history.length > 0 && <VersionTable rows={proposal.history} onOpen={popup.openVersion} />}

            <VersionDialog
                rows={proposal.history}
                version={popup.open}
                detail={popup.detail}
                onClose={popup.close}
                useLabel={`Use in version ${proposal.nextVersion}`}
                onUse={
                    proposal.canEdit
                        ? (items) => {
                              const from = popup.open;
                              setUseLines({ items, nonce: Date.now() });
                              popup.close();
                              toast.success(`Quotation from version ${from} put in version ${proposal.nextVersion}. Save the draft to keep it.`);
                          }
                        : null
                }
            />
        </div>
    );
}

/* ---------------- The version being prepared ---------------- */

function VersionForm({
    projectId,
    proposal,
    copyFrom,
    useLines,
    onViewReturned,
}: {
    projectId: number;
    proposal: ProposalPage;
    copyFrom: CopyFrom;
    /** Lines picked with "Use in version N" in a version's pop-up. */
    useLines: { items: QuoteLine[]; nonce: number } | null;
    onViewReturned: () => void;
}) {
    const draft = proposal.draft;
    const { maxMb, types2d, types3d, notesMax, units } = proposal.upload;
    const previousTotal = proposal.history[0]?.total ?? null;

    const [lines, setLines] = useState<Line[]>(() => (draft?.items.length ? draft.items.map(toLine) : [blankLine()]));
    const [file2d, setFile2d] = useState<File | null>(null);
    const [file3d, setFile3d] = useState<File | null>(null);
    const [remove3d, setRemove3d] = useState(false);
    const [link, setLink] = useState(draft?.externalLink ?? '');
    const [showLink, setShowLink] = useState(!!draft?.externalLink);
    const [notes, setNotes] = useState(draft?.notes ?? '');
    const [errors, setErrors] = useState<Errors>({});
    const [saving, setSaving] = useState<'draft' | 'submit' | null>(null);
    const [confirming, setConfirming] = useState(false);
    const [dirty, setDirty] = useState(false);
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
        setDirty(true);
    }, [useLines]);

    // Unsaved changes: closing the tab or leaving the page asks first (opening a Project specifications tab or a version doesn't).
    useEffect(() => {
        if (!dirty) return;
        const onUnload = (e: BeforeUnloadEvent) => {
            e.preventDefault();
        };
        window.addEventListener('beforeunload', onUnload);
        const stop = router.on('before', (event) => {
            const visit = event.detail.visit;
            if (visit.method !== 'get' || visit.only.length > 0) return;
            if (!window.confirm('You have unsaved changes to this version. Leave without saving?')) event.preventDefault();
        });
        return () => {
            window.removeEventListener('beforeunload', onUnload);
            stop();
        };
    }, [dirty]);

    const total = useMemo(() => lines.reduce((sum, l) => sum + lineTotal(l), 0), [lines]);
    const existing2d = draft?.design2d ?? null;
    const existing3d = remove3d ? null : (draft?.design3d ?? null);
    const filled = lines.filter((l) => !isBlank(l));
    const missing = filled.filter((l) => !l.name.trim() || needsPrice(l)).length;
    const has2d = !!(file2d || existing2d);
    const has3d = !!(file3d || existing3d || (showLink && link.trim()));

    const changed = () => setDirty(true);

    const setLine = (key: string, patch: Partial<Line>) => {
        setLines((ls) => ls.map((l) => (l.key === key ? { ...l, ...patch } : l)));
        setErrors((e) => ({ ...e, items: undefined }));
        changed();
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
        changed();
    };

    const copy = () => {
        if (!copyFrom) return;
        setLines(copyFrom.items.length ? copyFrom.items.map(toLine) : [blankLine()]);
        setErrors((e) => ({ ...e, items: undefined }));
        changed();
        toast.success(`Quotation filled in ${copyFrom.label.replace('Copy from ', 'from ')}.`);
    };

    /** Submit's own checks, so the confirmation only opens for a complete version. */
    const checkComplete = (): boolean => {
        const e: Errors = {};
        if (!has2d) e.design2d = 'Upload the 2D design proposal before submitting.';
        if (filled.length === 0) e.items = 'Add at least one line to the quotation before submitting.';
        else if (missing > 0) e.items = 'Every quotation line needs an item name, a quantity and a price before submitting.';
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
                designerNotes: notes.trim(),
                items: lines.map((l) => ({ name: l.name.trim(), quantity: l.quantity || '1', unit: l.unit.trim(), unitPrice: l.unitPrice || '0' })),
            },
            {
                forceFormData: true,
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => {
                    setErrors({});
                    setDirty(false);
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
                        designerNotes: server.designerNotes,
                        items: itemKey ? server[itemKey] : undefined,
                        proposal: server.proposal ?? server.action,
                    });
                },
                onFinish: () => setSaving(null),
            },
        );
    };

    const buttons = (
        <>
            <GoldButton onClick={() => checkComplete() && setConfirming(true)} disabled={saving !== null} className="w-full">
                {saving === 'submit' ? 'Submitting…' : 'Submit for PM review'}
            </GoldButton>
            <OutlineButton onClick={() => send('draft')} disabled={saving !== null} className="w-full">
                {saving === 'draft' ? 'Saving…' : 'Save draft'}
            </OutlineButton>
        </>
    );

    return (
        <div className="grid items-start gap-5 lg:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
            {/* ---------- Left: the work ---------- */}
            <div className="grid min-w-0 gap-4">
                {errors.proposal && <p className="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">{errors.proposal}</p>}

                {/* 1. Design files */}
                <Part number={1} title="Design files" aside={`${maxMb} MB per file`}>
                    <p className="mb-1.5 text-sm text-ink">
                        2D design proposal <span className="text-red-600">*</span>
                    </p>
                    {file2d || existing2d ? (
                        <FileCard
                            name={file2d?.name ?? existing2d!.name}
                            size={file2d ? sizeText(file2d.size) : null}
                            note={file2d ? 'Not saved yet' : null}
                            localFile={file2d}
                            saved={file2d ? null : existing2d}
                            actions={
                                <button type="button" onClick={() => input2d.current?.click()} className="inline-flex items-center gap-1 text-xs font-bold text-gold-dark hover:underline">
                                    <Replace className="size-3.5" /> Replace
                                </button>
                            }
                        />
                    ) : (
                        <DropZone onPick={(f) => pick('2d', f)} onBrowse={() => input2d.current?.click()}>
                            Drop the 2D design here, or <span className="font-bold text-gold-dark">choose a file</span>
                        </DropZone>
                    )}
                    <p className="mt-1 text-xs text-ink-soft">One file · PDF, JPG, PNG or DOCX</p>
                    <input ref={input2d} type="file" className="hidden" accept={types2d.map((t) => `.${t}`).join(',')} onChange={(e) => pick('2d', e.target.files?.[0])} />
                    {errors.design2d && <p className="mt-1 text-xs text-red-600">{errors.design2d}</p>}

                    <p className="mt-5 mb-1.5 text-sm text-ink">
                        3D visualization <span className="text-ink-soft">(optional)</span>
                    </p>
                    {file3d || existing3d ? (
                        <FileCard
                            name={file3d?.name ?? existing3d!.name}
                            size={file3d ? sizeText(file3d.size) : null}
                            note={file3d ? 'Not saved yet' : null}
                            localFile={file3d}
                            saved={file3d ? null : existing3d}
                            actions={
                                <button
                                    type="button"
                                    aria-label="Remove the 3D file"
                                    onClick={() => {
                                        if (file3d) {
                                            setFile3d(null);
                                            if (input3d.current) input3d.current.value = '';
                                        } else setRemove3d(true);
                                        changed();
                                    }}
                                    className="rounded p-1 text-ink-soft hover:bg-black/5"
                                >
                                    <X className="size-4" />
                                </button>
                            }
                        />
                    ) : (
                        <DropZone onPick={(f) => pick('3d', f)} onBrowse={() => input3d.current?.click()} small>
                            Drop a PDF, image or raw 3D file, or <span className="font-bold text-gold-dark">choose a file</span>
                        </DropZone>
                    )}
                    <input ref={input3d} type="file" className="hidden" accept={types3d.map((t) => `.${t}`).join(',')} onChange={(e) => pick('3d', e.target.files?.[0])} />
                    {errors.design3d && <p className="mt-1 text-xs text-red-600">{errors.design3d}</p>}

                    {showLink ? (
                        <div className="mt-2 grid gap-1">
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
                                        changed();
                                    }}
                                />
                                <button
                                    type="button"
                                    aria-label="Remove the link"
                                    onClick={() => {
                                        setShowLink(false);
                                        setLink('');
                                        changed();
                                    }}
                                    className="rounded-lg border border-black/15 px-2 text-ink-soft hover:bg-black/5"
                                >
                                    <X className="size-4" />
                                </button>
                            </div>
                            {errors.externalLink && <p className="text-xs text-red-600">{errors.externalLink}</p>}
                        </div>
                    ) : (
                        <button type="button" onClick={() => setShowLink(true)} className="mt-2 inline-flex items-center gap-1.5 text-xs font-bold text-gold-dark hover:underline">
                            <Link2 className="size-3.5" /> Bigger file? Add a Drive or OneDrive link
                        </button>
                    )}
                </Part>

                {/* 2. Quotation */}
                <Part
                    number={2}
                    title="Quotation"
                    aside={
                        copyFrom ? (
                            <button type="button" onClick={copy} className="inline-flex items-center gap-1.5 text-xs font-bold text-gold-dark hover:underline">
                                <Copy className="size-3.5" /> {copyFrom.label}
                            </button>
                        ) : null
                    }
                >
                    <datalist id="ds-units">
                        {units.map((u) => (
                            <option key={u} value={u} />
                        ))}
                    </datalist>

                    {/* Tablet and up: one row per line. Phones: each line stacks. */}
                    <div className="hidden grid-cols-[minmax(0,1fr)_4.5rem_5.5rem_7.5rem_7.5rem_2rem] gap-2 px-1 text-xs text-ink-soft md:grid">
                        <span>Item</span>
                        <span>Qty</span>
                        <span>Unit</span>
                        <span>Unit price (₱)</span>
                        <span className="text-right">Subtotal</span>
                        <span />
                    </div>
                    <ul className="mt-1 grid gap-2">
                        {lines.map((l, i) => {
                            const warn = needsPrice(l);
                            return (
                                <li
                                    key={l.key}
                                    className="grid grid-cols-2 gap-2 rounded-lg border border-black/10 p-2 md:grid-cols-[minmax(0,1fr)_4.5rem_5.5rem_7.5rem_7.5rem_2rem] md:items-center md:border-0 md:p-0"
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
                                        list="ds-units"
                                        value={l.unit}
                                        onChange={(e) => setLine(l.key, { unit: e.target.value })}
                                    />
                                    <input
                                        aria-label={`Unit price of item ${i + 1}`}
                                        className={cx(inputClass, 'col-span-2 md:col-span-1', warn && 'border-amber-400')}
                                        type="number"
                                        min={0}
                                        step="0.01"
                                        inputMode="decimal"
                                        placeholder="0.00"
                                        value={l.unitPrice}
                                        onChange={(e) => setLine(l.key, { unitPrice: e.target.value })}
                                    />
                                    <span className={cx('text-sm md:text-right', warn ? 'font-semibold text-amber-700' : 'font-semibold text-ink')}>
                                        {warn ? 'Needs a price' : peso(lineTotal(l))}
                                    </span>
                                    <button
                                        type="button"
                                        aria-label={`Remove item ${i + 1}`}
                                        onClick={() => {
                                            setLines((ls) => (ls.length > 1 ? ls.filter((x) => x.key !== l.key) : [blankLine()]));
                                            changed();
                                        }}
                                        className="justify-self-end rounded p-1.5 text-ink-soft hover:bg-black/5 hover:text-red-600"
                                    >
                                        <Trash2 className="size-4" />
                                    </button>
                                </li>
                            );
                        })}
                    </ul>
                    <button
                        type="button"
                        onClick={() => {
                            setLines((ls) => [...ls, blankLine()]);
                            changed();
                        }}
                        className="mt-2 inline-flex items-center gap-1.5 text-sm font-bold text-gold-dark hover:underline"
                    >
                        <Plus className="size-4" /> Add item
                    </button>
                    <p className="mt-1 text-xs text-ink-soft">The unit is only a label: each subtotal is the quantity × the unit price.</p>
                    {errors.items && <p className="mt-2 text-xs text-red-600">{errors.items}</p>}
                </Part>

                {/* 3. Note to the Project Manager */}
                <Part number={3} title="Note to the Project Manager" aside="Optional · staff only">
                    <textarea
                        aria-label="Note to the Project Manager"
                        className={textareaClass}
                        rows={3}
                        maxLength={notesMax}
                        placeholder="What changed in this version, e.g. Lowered the arch per the customer's request."
                        value={notes}
                        onChange={(e) => {
                            setNotes(e.target.value);
                            setErrors((x) => ({ ...x, designerNotes: undefined }));
                            changed();
                        }}
                    />
                    <p className="mt-1 text-right text-xs text-ink-soft">
                        {notes.length} / {notesMax}
                    </p>
                    {errors.designerNotes && <p className="text-xs text-red-600">{errors.designerNotes}</p>}
                </Part>
            </div>

            {/* ---------- Right: stays in view (under the form on phones) ---------- */}
            <div className="grid min-w-0 gap-4 lg:sticky lg:top-24">
                {proposal.returned && (
                    <section className="rounded-xl border border-amber-300 bg-amber-50 p-4">
                        <h3 className="flex items-center gap-2 font-bold text-amber-900">
                            <MessageSquareWarning className="size-5 shrink-0" /> What to change from version {proposal.returned.version}
                        </h3>
                        <p className="mt-0.5 text-xs text-amber-900/80">
                            {proposal.returned.by.charAt(0).toUpperCase() + proposal.returned.by.slice(1)}
                            {proposal.returned.at && ` · ${stamp(proposal.returned.at)}`}
                        </p>
                        <p className="mt-2 max-h-72 overflow-y-auto text-sm leading-relaxed break-words whitespace-pre-line text-amber-950">
                            {proposal.returned.remarks || 'No remarks were written.'}
                        </p>
                        <button type="button" onClick={onViewReturned} className="mt-2 text-sm font-bold text-gold-dark hover:underline">
                            View version {proposal.returned.version}
                        </button>
                    </section>
                )}

                <section className="rounded-xl border border-black/10 bg-white p-4">
                    <div className="flex items-center gap-2">
                        <h3 className="text-lg font-bold text-ink">Version {proposal.nextVersion}</h3>
                        <Pill tone="gray" className="ml-auto">
                            {draft ? 'Draft' : 'New'}
                        </Pill>
                    </div>

                    <ul className="mt-3 grid gap-1.5 text-sm">
                        <Check state={has2d ? 'done' : 'todo'}>{has2d ? '2D design uploaded' : 'Upload the 2D design'}</Check>
                        <Check state={filled.length === 0 ? 'todo' : missing > 0 ? 'warn' : 'done'}>
                            {filled.length === 0
                                ? 'Add the quotation lines'
                                : missing > 0
                                  ? `${missing} quotation ${missing === 1 ? 'line needs' : 'lines need'} a price or name`
                                  : `Quotation complete · ${filled.length} ${filled.length === 1 ? 'line' : 'lines'}`}
                        </Check>
                        <Check state={has3d ? 'done' : 'optional'}>{has3d ? '3D visualization added' : '3D visualization (optional)'}</Check>
                    </ul>

                    <div className="mt-3 border-t border-black/10 pt-3">
                        <div className="flex items-baseline justify-between gap-3">
                            <span className="text-sm text-ink-soft">Total</span>
                            <span className="text-2xl font-bold text-ink">{peso(total)}</span>
                        </div>
                        {previousTotal !== null && total > 0 && total !== previousTotal && (
                            <p className="mt-0.5 text-right text-xs text-ink-soft">
                                Version {proposal.nextVersion - 1} was {peso(previousTotal)}{' '}
                                <span className={total < previousTotal ? 'text-green-700' : 'text-amber-700'}>
                                    ({total < previousTotal ? '−' : '+'}
                                    {peso(Math.abs(total - previousTotal))})
                                </span>
                            </p>
                        )}
                    </div>

                    <div className="mt-4 hidden gap-2 lg:grid">{buttons}</div>

                    <p className={cx('mt-3 text-xs', dirty ? 'text-amber-700' : 'text-ink-soft')}>
                        {dirty ? '● Unsaved changes' : draft?.savedAt ? 'All changes saved' : 'Not saved yet'}
                        {draft?.savedAt && ` · last saved ${stamp(draft.savedAt)}`}
                    </p>
                    <p className="mt-1 text-xs text-ink-soft">Submit sends it to the Project Manager, then the Owner, then the customer.</p>
                </section>
            </div>

            {/* Phones and tablets: the buttons stay at the bottom of the screen. */}
            <div className="sticky bottom-0 z-20 -mx-4 grid grid-cols-2 gap-2 border-t border-black/10 bg-white p-3 sm:-mx-5 lg:hidden">{buttons}</div>

            <Dialog open={confirming} onOpenChange={setConfirming}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>Submit version {proposal.nextVersion}?</DialogTitle>
                        <DialogDescription>
                            The Project Manager will be emailed to review it. You can&apos;t change this version while it is being reviewed.
                        </DialogDescription>
                    </DialogHeader>
                    <dl className="grid min-w-0 gap-2 rounded-lg border border-black/10 p-3 text-sm">
                        <div className="flex min-w-0 justify-between gap-3">
                            <dt className="shrink-0 whitespace-nowrap text-ink-soft">2D design</dt>
                            <dd className="min-w-0 truncate text-right font-semibold text-ink" title={file2d?.name ?? existing2d?.name}>
                                {file2d?.name ?? existing2d?.name}
                            </dd>
                        </div>
                        <div className="flex min-w-0 justify-between gap-3">
                            <dt className="shrink-0 whitespace-nowrap text-ink-soft">3D visualization</dt>
                            <dd className="min-w-0 truncate text-right font-semibold text-ink" title={file3d?.name ?? existing3d?.name}>
                                {file3d?.name ?? existing3d?.name ?? (showLink && link.trim() ? 'Link' : 'None')}
                            </dd>
                        </div>
                        <div className="flex min-w-0 justify-between gap-3">
                            <dt className="shrink-0 whitespace-nowrap text-ink-soft">Note to the PM</dt>
                            <dd className="min-w-0 truncate text-right font-semibold text-ink">{notes.trim() ? 'Included' : 'None'}</dd>
                        </div>
                        <div className="flex min-w-0 justify-between gap-3 border-t border-black/10 pt-2">
                            <dt className="shrink-0 whitespace-nowrap text-ink-soft">Quotation total</dt>
                            <dd className="shrink-0 font-bold text-ink">{peso(total)}</dd>
                        </div>
                    </dl>
                    <DialogFooter>
                        <OutlineButton onClick={() => setConfirming(false)}>Cancel</OutlineButton>
                        <GoldButton onClick={() => send('submit')}>Submit</GoldButton>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </div>
    );
}

/* ---------------- Pieces ---------------- */

function Part({ number, title, aside, children }: { number: number; title: string; aside?: ReactNode; children: ReactNode }) {
    return (
        <section className="rounded-xl border border-black/10 bg-white p-4 sm:p-5">
            <div className="mb-3 flex flex-wrap items-center gap-2">
                <span className="inline-flex size-6 items-center justify-center rounded-full bg-gold text-xs font-bold text-white">{number}</span>
                <h3 className="font-bold text-ink">{title}</h3>
                {aside && <span className="ml-auto text-xs text-ink-soft">{aside}</span>}
            </div>
            {children}
        </section>
    );
}

function Check({ state, children }: { state: 'done' | 'warn' | 'todo' | 'optional'; children: string }) {
    const Icon = state === 'done' ? CheckCircle2 : state === 'warn' || state === 'todo' ? AlertCircle : CircleDashed;
    return (
        <li className="flex items-start gap-2">
            <Icon
                className={cx(
                    'mt-0.5 size-4 shrink-0',
                    state === 'done' && 'text-green-600',
                    state === 'warn' && 'text-amber-600',
                    state === 'todo' && 'text-ink-soft',
                    state === 'optional' && 'text-black/30',
                )}
            />
            <span className={state === 'optional' || state === 'todo' ? 'text-ink-soft' : 'text-ink'}>{children}</span>
        </li>
    );
}

function DropZone({ onPick, onBrowse, small = false, children }: { onPick: (f: File | undefined) => void; onBrowse: () => void; small?: boolean; children: ReactNode }) {
    const [over, setOver] = useState(false);
    const drop = (e: DragEvent<HTMLButtonElement>) => {
        e.preventDefault();
        setOver(false);
        onPick(e.dataTransfer.files?.[0]);
    };

    return (
        <button
            type="button"
            onClick={onBrowse}
            onDragOver={(e) => {
                e.preventDefault();
                setOver(true);
            }}
            onDragLeave={() => setOver(false)}
            onDrop={drop}
            className={cx(
                'flex w-full items-center justify-center gap-2 rounded-lg border border-dashed px-3 text-center text-sm text-ink transition',
                small ? 'py-3' : 'py-6',
                over ? 'border-gold bg-gold/10' : 'border-black/25 bg-black/[0.02] hover:border-gold hover:bg-gold/5',
            )}
        >
            <Upload className="size-4 shrink-0 text-gold-dark" /> <span>{children}</span>
        </button>
    );
}

/** A picked or saved file: a thumbnail (images), its name and size, Preview, and the given actions. */
function FileCard({
    name,
    size,
    note,
    localFile,
    saved,
    actions,
}: {
    name: string;
    size: string | null;
    note: string | null;
    localFile: File | null;
    saved: ProposalFile | null;
    actions: ReactNode;
}) {
    // A picked file previews from the browser; a saved one from its link.
    const [localUrl, setLocalUrl] = useState<string | null>(null);
    useEffect(() => {
        if (!localFile) return setLocalUrl(null);
        const url = URL.createObjectURL(localFile);
        setLocalUrl(url);
        return () => URL.revokeObjectURL(url);
    }, [localFile]);

    const url = localUrl ?? saved?.url ?? null;
    const viewable = !!url && (isImage(name) || ext(name) === 'pdf');

    return (
        <div className="grid grid-cols-[4.5rem_minmax(0,1fr)] items-center gap-3 rounded-lg border border-black/15 p-2">
            <div className="flex h-14 items-center justify-center overflow-hidden rounded-md bg-black/5">
                {url && isImage(name) ? (
                    <img src={url} alt="" className="size-full object-cover" />
                ) : (
                    <FileText className="size-6 text-gold-dark" />
                )}
            </div>
            <div className="min-w-0">
                <p className="truncate text-sm text-ink" title={name}>
                    {name}
                </p>
                <p className="text-xs text-ink-soft">{[size, note].filter(Boolean).join(' · ') || 'Saved'}</p>
                <div className="mt-1 flex flex-wrap items-center gap-3">
                    {viewable && (
                        <a href={url!} target="_blank" rel="noopener" className="inline-flex items-center gap-1 text-xs font-bold text-gold-dark hover:underline">
                            <Eye className="size-3.5" /> Preview
                        </a>
                    )}
                    {actions}
                </div>
            </div>
        </div>
    );
}
