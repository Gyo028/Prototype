import { Link, router } from '@inertiajs/react';
import {
    ChevronDown,
    CircleAlert,
    Download,
    Eraser,
    ExternalLink,
    FileSignature,
    FileText,
    FileUp,
    History,
    Maximize2,
    MessageSquareWarning,
    PenLine,
    Upload,
    X,
    UserRound,
    XCircle,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { PointerEvent as ReactPointerEvent, ReactNode } from 'react';
import { toast } from 'sonner';
import { Notice } from '@/components/customer/appointment-parts';
import { BillStatePill } from '@/components/customer/bill-card';
import { formatDate, fromISO, peso } from '@/components/customer/project-types';
import type { BillCard, ContractInfo, ContractVersion } from '@/components/customer/project-types';
import { Field, GoldButton, OutlineButton, Pill, cx, textareaClass } from '@/components/dashboard/ui';

/*
 * The Contract step, as one card:
 *
 *  - top: the contract code and version, its status and dates, and the contract price
 *  - a signed copy that wasn't accepted, or a version that was corrected: why, above the card body
 *  - while it waits for the signature: the 3 steps (read, sign, we verify and start work)
 *  - left: the contract (the fully signed one once verified) and your signed copy,
 *    Report a problem before signing, then the payments: contract price, reservation
 *    fee paid, and the final bill with its status
 *  - right: signing (draw, or upload a copy signed on paper); then what happens next
 *  - earlier versions, folded
 *
 * The final bill (contract price minus the reservation fee) is issued with the
 * contract and paid in full any time before the project is completed (at the latest
 * on the event day); the project can't be completed until it is paid.
 *
 * A wrong detail is reported before signing: the customer's own name, contact number
 * and address are fixed in My Profile (the contract is reissued when they save); any
 * other detail is sent to the Project Manager, who issues a corrected version.
 */

type Props = {
    projectId: number;
    contract: ContractInfo;
};

const STATUS: Record<ContractVersion['status'], { label: string; tone: 'yellow' | 'blue' | 'green' | 'red' | 'gray' }> = {
    issued: { label: 'Waiting for your signature', tone: 'yellow' },
    signed: { label: 'Waiting for verification', tone: 'blue' },
    verified: { label: 'Verified', tone: 'green' },
    rejected: { label: 'Not accepted', tone: 'red' },
    replaced: { label: 'Corrected', tone: 'gray' },
};

/** "Jan 16, 2027" */
const day = (iso: string) => fromISO(iso).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });

export default function ContractPanel({ projectId, contract }: Props) {
    const { current, history, summary } = contract;
    const [serverError, setServerError] = useState<string | null>(null);

    if (!current) {
        return <Notice>Your contract is being prepared. It will appear here once your proposal is approved.</Notice>;
    }

    const previous = history[0] ?? null;
    const toSign = current.status === 'issued';
    const status = STATUS[current.status];

    return (
        <section className="overflow-hidden rounded-xl border border-black/10 bg-white">
            {/* Code, version, status and dates; the contract price. */}
            <div className="flex flex-col gap-3 border-b border-black/10 p-4 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                <div className="min-w-0">
                    <p className="flex flex-wrap items-center gap-2 text-base font-bold text-ink">
                        {current.code} · Version {current.version} <Pill tone={status.tone}>{status.label}</Pill>
                    </p>
                    <p className="text-xs text-ink-soft">{dateLine(current)}</p>
                </div>
                {summary && (
                    <div className="sm:text-right">
                        <p className="text-[11px] text-ink-soft">Contract price</p>
                        <p className="text-lg leading-tight font-bold text-ink">{peso(summary.quotationTotal)}</p>
                    </div>
                )}
            </div>

            {serverError && (
                <div className="border-b border-black/10 px-4 py-3 sm:px-5">
                    <Notice tone="error">{serverError}</Notice>
                </div>
            )}

            {toSign && previous?.status === 'rejected' && (
                <div role="alert" className="flex items-start gap-3 border-b border-black/10 bg-red-50 px-4 py-3 text-sm sm:px-5">
                    <XCircle className="mt-0.5 size-5 shrink-0 text-red-700" />
                    <div>
                        <p className="font-bold text-ink">Your signed copy of version {previous.version} was not accepted</p>
                        {previous.rejectionReason && <p className="text-ink">Reason: {previous.rejectionReason}</p>}
                        <p className="text-ink-soft">Please sign this version again.</p>
                    </div>
                </div>
            )}

            {toSign && previous?.status === 'replaced' && !current.correction && (
                <div className="flex items-start gap-3 border-b border-black/10 bg-sky-50 px-4 py-3 text-sm sm:px-5">
                    <CircleAlert className="mt-0.5 size-5 shrink-0 text-sky-700" />
                    <div>
                        <p className="font-bold text-ink">This is a corrected contract</p>
                        <p className="text-ink-soft">{previous.replacedReason ?? `It replaces version ${previous.version}.`} Please review it, then sign.</p>
                    </div>
                </div>
            )}

            {toSign && current.correction && (
                <div role="status" className="flex items-start gap-3 border-b border-black/10 bg-amber-50 px-4 py-3 text-sm sm:px-5">
                    <MessageSquareWarning className="mt-0.5 size-5 shrink-0 text-amber-700" />
                    <div className="min-w-0">
                        <p className="font-bold text-ink">You reported a problem · {day(current.correction.requestedAt)}</p>
                        <p className="break-words whitespace-pre-line text-ink">“{current.correction.note}”</p>
                        <p className="text-ink-soft">Our Project Manager will send a corrected contract. If the contract turns out to be right, you can still sign it.</p>
                    </div>
                </div>
            )}

            {toSign && contract.canSign && (
                <Guide
                    steps={[
                        { title: 'Read the contract', hint: 'Open the PDF and check the terms' },
                        { title: 'Sign it', hint: 'Draw your signature, or upload a copy signed on paper' },
                        { title: 'We verify and start work', hint: 'Then pay your final bill any time before completion' },
                    ]}
                />
            )}

            <div className="grid grid-cols-1 divide-y divide-black/10 md:grid-cols-2 md:divide-x md:divide-y-0">
                {/* Left: the files and the payments. */}
                <div className="flex flex-col gap-4 p-4 sm:p-5">
                    <div className="grid gap-3">
                        {current.executedFile ? (
                            <FileTile kind="Fully signed contract · PDF" name={current.executedFile.name} url={current.executedFile.url} />
                        ) : (
                            <FileTile kind="Contract · PDF" name={current.fileName} url={current.url} />
                        )}
                        {current.signedFile && !current.executedFile && (
                            <FileTile
                                kind="Your signed copy"
                                name={
                                    current.signMethod === 'electronic'
                                        ? `Signed electronically${current.signedAt ? ` · ${formatDate(current.signedAt)}` : ''}`
                                        : current.signedFile.name
                                }
                                url={current.signedFile.url}
                                icon={<PenLine className="size-5" />}
                            />
                        )}
                    </div>
                    {toSign && contract.canSign && !current.correction && <ReportProblem projectId={projectId} max={contract.noteMax} />}
                    {/* Once verified the payments move to the right, where the signing was. */}
                    {summary && current.status !== 'verified' && <Payments summary={summary} bill={contract.finalBill} />}
                </div>

                {/* Right: what to do now, or what happens next. */}
                <div className="p-4 sm:p-5">
                    {toSign && contract.canSign && <SignPanel projectId={projectId} contract={contract} onServerError={setServerError} />}
                    {toSign && !contract.canSign && contract.signBlockedReason && <Notice>{contract.signBlockedReason}</Notice>}

                    {current.status === 'signed' && (
                        <div className="grid gap-3 text-sm">
                            <h3 className="font-bold text-ink">Next</h3>
                            <p className="text-ink-soft">
                                Our Project Manager checks your signed copy. Once it is verified, work on your project starts. Your final bill can be
                                paid any time before the project is completed.
                            </p>
                        </div>
                    )}

                    {current.status === 'verified' && summary && <Payments summary={summary} bill={contract.finalBill} />}
                </div>
            </div>

            {history.length > 0 && <EarlierVersions versions={history} />}
        </section>
    );
}

/** "Issued Nov 30, 2026 · signed Nov 30 · verified Dec 1" */
function dateLine(c: ContractVersion): string {
    return [
        `Issued ${formatDate(c.issuedAt)}`,
        c.signedAt && (c.status === 'signed' || c.status === 'verified') ? `you signed it ${formatDate(c.signedAt)}` : null,
        c.verifiedAt ? `verified ${formatDate(c.verifiedAt)}` : null,
    ]
        .filter(Boolean)
        .join(' · ');
}

/* ---------------- Signing ---------------- */

type Strokes = [number, number][][];

/** Sign: draw a signature here, or upload a copy signed on paper. */
function SignPanel({
    projectId,
    contract,
    onServerError,
}: {
    projectId: number;
    contract: ContractInfo;
    onServerError: (message: string | null) => void;
}) {
    const [mode, setMode] = useState<'electronic' | 'upload'>('electronic');

    return (
        <div>
            <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                <h3 className="font-bold text-ink">Sign your contract</h3>
                <div role="tablist" className="flex rounded-lg border border-black/10 p-0.5">
                    {(
                        [
                            ['electronic', 'Draw', <PenLine key="i" className="size-4" />],
                            ['upload', 'Upload signed copy', <Upload key="i" className="size-4" />],
                        ] as const
                    ).map(([value, label, icon]) => (
                        <button
                            key={value}
                            type="button"
                            role="tab"
                            aria-selected={mode === value}
                            onClick={() => setMode(value)}
                            className={cx(
                                'inline-flex items-center justify-center gap-1.5 rounded-md px-2.5 py-1 text-xs font-bold transition',
                                mode === value ? 'bg-gold/20 text-ink' : 'text-ink-soft hover:text-ink',
                            )}
                        >
                            {icon} {label}
                        </button>
                    ))}
                </div>
            </div>

            {mode === 'electronic' ? (
                <ESignForm projectId={projectId} contract={contract} onServerError={onServerError} />
            ) : (
                <UploadForm projectId={projectId} contract={contract} onServerError={onServerError} />
            )}
        </div>
    );
}

function ESignForm({ projectId, contract, onServerError }: { projectId: number; contract: ContractInfo; onServerError: (m: string | null) => void }) {
    const [strokes, setStrokes] = useState<Strokes>([]);
    const [agree, setAgree] = useState(false);
    const [errors, setErrors] = useState<Partial<Record<'signature' | 'agree', string>>>({});
    const [saving, setSaving] = useState(false);
    const [fullScreen, setFullScreen] = useState(false);

    const changeStrokes = (next: Strokes) => {
        setStrokes(next);
        setErrors((x) => ({ ...x, signature: undefined }));
    };

    const points = strokes.reduce((n, s) => n + s.length, 0);

    const submit = () => {
        const e: typeof errors = {};
        if (points < 8) e.signature = 'Draw your signature in the box.';
        if (!agree) e.agree = 'Please confirm that you have read and agree to the contract.';
        setErrors(e);
        if (Object.keys(e).length > 0) return;

        setSaving(true);
        onServerError(null);
        router.post(
            `/customer/projects/${projectId}/contract/sign`,
            { signature: JSON.stringify(strokes), agree: true },
            {
                preserveScroll: true,
                onSuccess: () => toast.success('Contract signed. We will let you know once it is verified.'),
                onError: (server) => {
                    setErrors(server as typeof errors);
                    if (server.contract) onServerError(server.contract);
                },
                onFinish: () => setSaving(false),
            },
        );
    };

    return (
        <div className="grid gap-4">
            <Field label="Your signature" required error={errors.signature}>
                <SignaturePad
                    width={contract.pad.width}
                    height={contract.pad.height}
                    strokes={strokes}
                    onChange={changeStrokes}
                    invalid={!!errors.signature}
                />
                {/* Phones: the pad in the page is small, so offer a full-screen one (more room when turned sideways). */}
                <button
                    type="button"
                    onClick={() => setFullScreen(true)}
                    className="inline-flex items-center justify-center gap-1.5 rounded-lg border border-gold bg-white px-3 py-2 text-sm font-bold text-ink hover:bg-gold/10 md:hidden"
                >
                    <Maximize2 className="size-4" /> Sign in full screen
                </button>
            </Field>

            {fullScreen && (
                <div role="dialog" aria-modal="true" aria-label="Sign your contract" className="fixed inset-0 z-50 flex flex-col bg-white p-3">
                    <div className="mb-2 flex items-center justify-between gap-3">
                        <p className="text-sm font-bold text-ink">Your signature</p>
                        <GoldButton onClick={() => setFullScreen(false)} className="px-3 py-1.5">
                            Done
                        </GoldButton>
                    </div>
                    <div className="flex flex-1 flex-col justify-center">
                        {/* As wide as the screen allows while the whole pad stays visible. */}
                        <div className="mx-auto w-full" style={{ maxWidth: `calc((100svh - 9rem) * ${contract.pad.width / contract.pad.height})` }}>
                            <SignaturePad
                                width={contract.pad.width}
                                height={contract.pad.height}
                                strokes={strokes}
                                onChange={changeStrokes}
                                invalid={false}
                            />
                        </div>
                        <p className="mt-2 text-center text-xs text-ink-soft">Turn your phone sideways for more room.</p>
                    </div>
                </div>
            )}

            <p className="-mt-2 text-sm text-ink-soft">
                Signing as <span className="font-semibold text-ink">{contract.signerName}</span>. Your name and today's date are printed under your
                signature.
            </p>

            <div>
                <label className="flex items-start gap-2 text-sm text-ink">
                    <input
                        type="checkbox"
                        className="mt-0.5 size-4 accent-[#C99A2E]"
                        checked={agree}
                        onChange={(e) => {
                            setAgree(e.target.checked);
                            setErrors((x) => ({ ...x, agree: undefined }));
                        }}
                    />
                    <span>I have read the contract and agree to its terms. My drawn signature counts as my signature on this contract.</span>
                </label>
                {errors.agree && <p className="mt-1 text-xs text-red-600">{errors.agree}</p>}
            </div>

            <div className="flex justify-end">
                <GoldButton onClick={submit} disabled={saving} className="w-full sm:w-auto">
                    {saving ? 'Signing…' : 'Sign Contract'}
                </GoldButton>
            </div>
        </div>
    );
}

/**
 * A drawing pad. Points are kept in the pad's own coordinates (e.g. 600×200)
 * whatever size it is shown at; the server builds the signature from them.
 */
function SignaturePad({
    width,
    height,
    strokes,
    onChange,
    invalid,
}: {
    width: number;
    height: number;
    strokes: Strokes;
    onChange: (s: Strokes) => void;
    invalid: boolean;
}) {
    const canvasRef = useRef<HTMLCanvasElement>(null);
    const drawing = useRef(false);
    // The latest strokes, so fast pointer moves between renders aren't lost.
    const latest = useRef(strokes);
    latest.current = strokes;
    const update = (next: Strokes) => {
        latest.current = next;
        onChange(next);
    };

    // Redraw everything whenever the strokes change.
    useEffect(() => {
        const canvas = canvasRef.current;
        const ctx = canvas?.getContext('2d');
        if (!canvas || !ctx) return;

        const ratio = window.devicePixelRatio || 1;
        canvas.width = width * ratio;
        canvas.height = height * ratio;
        ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
        ctx.clearRect(0, 0, width, height);
        ctx.lineWidth = 3;
        ctx.lineCap = 'round';
        ctx.lineJoin = 'round';
        ctx.strokeStyle = '#111111';

        for (const stroke of strokes) {
            ctx.beginPath();
            stroke.forEach(([x, y], i) => (i === 0 ? ctx.moveTo(x, y) : ctx.lineTo(x, y)));
            if (stroke.length === 1) ctx.lineTo(stroke[0][0] + 0.5, stroke[0][1]);
            ctx.stroke();
        }
    }, [strokes, width, height]);

    const point = (e: ReactPointerEvent<HTMLCanvasElement>): [number, number] => {
        const rect = e.currentTarget.getBoundingClientRect();
        const x = ((e.clientX - rect.left) / rect.width) * width;
        const y = ((e.clientY - rect.top) / rect.height) * height;
        const clamp = (v: number, max: number) => Math.round(Math.min(Math.max(v, 0), max) * 10) / 10;
        return [clamp(x, width), clamp(y, height)];
    };

    return (
        <div>
            <div
                className={cx('relative overflow-hidden rounded-lg border-2 border-dashed bg-white', invalid ? 'border-red-400' : 'border-black/20')}
            >
                <canvas
                    ref={canvasRef}
                    aria-label="Signature pad: draw your signature"
                    className="block w-full cursor-crosshair touch-none"
                    style={{ aspectRatio: `${width} / ${height}` }}
                    onPointerDown={(e) => {
                        e.currentTarget.setPointerCapture(e.pointerId);
                        drawing.current = true;
                        update([...latest.current, [point(e)]]);
                    }}
                    onPointerMove={(e) => {
                        const all = latest.current;
                        if (!drawing.current || all.length === 0) return;
                        const last = all[all.length - 1];
                        const p = point(e);
                        const [px, py] = last[last.length - 1];
                        if (Math.abs(p[0] - px) + Math.abs(p[1] - py) < 1.5) return; // skip tiny moves
                        update([...all.slice(0, -1), [...last, p]]);
                    }}
                    onPointerUp={() => (drawing.current = false)}
                    onPointerCancel={() => (drawing.current = false)}
                />
                {strokes.length === 0 && (
                    <span className="pointer-events-none absolute inset-0 flex items-center justify-center text-sm text-ink-soft">Sign here</span>
                )}
                <span aria-hidden className="pointer-events-none absolute right-6 bottom-[22%] left-6 border-b border-black/15" />
            </div>
            <div className="mt-1 flex justify-end">
                <button
                    type="button"
                    onClick={() => update([])}
                    disabled={strokes.length === 0}
                    className="inline-flex items-center gap-1 text-xs font-bold text-gold-dark hover:underline disabled:opacity-40"
                >
                    <Eraser className="size-3.5" /> Clear
                </button>
            </div>
        </div>
    );
}

function UploadForm({
    projectId,
    contract,
    onServerError,
}: {
    projectId: number;
    contract: ContractInfo;
    onServerError: (m: string | null) => void;
}) {
    const [file, setFile] = useState<File | null>(null);
    const [error, setError] = useState<string | undefined>();
    const [saving, setSaving] = useState(false);
    const fileRef = useRef<HTMLInputElement>(null);
    const { maxMb, types } = contract.upload;

    const pick = (f: File | undefined) => {
        if (!f) return;
        const ext = f.name.split('.').pop()?.toLowerCase() ?? '';
        if (!types.includes(ext)) return setError('The signed contract must be a PDF, JPG or PNG file.');
        if (f.size > maxMb * 1024 * 1024) return setError(`The signed contract must be ${maxMb} MB or smaller.`);
        setError(undefined);
        setFile(f);
    };

    const clear = () => {
        setFile(null);
        if (fileRef.current) fileRef.current.value = '';
    };

    const submit = () => {
        if (!file) return setError('Choose your signed contract.');

        setSaving(true);
        onServerError(null);
        router.post(
            `/customer/projects/${projectId}/contract/upload`,
            { file },
            {
                forceFormData: true,
                preserveScroll: true,
                onSuccess: () => {
                    toast.success('Signed contract uploaded. We will let you know once it is verified.');
                    clear();
                },
                onError: (server) => {
                    setError(server.file);
                    if (server.contract) onServerError(server.contract);
                },
                onFinish: () => setSaving(false),
            },
        );
    };

    return (
        <div className="grid gap-4">
            <ol className="grid list-decimal gap-1 pl-5 text-sm text-ink-soft">
                <li>Download the contract and print it.</li>
                <li>Sign every signature line and write the date.</li>
                <li>Scan it or take a clear photo of each page, then upload it here. A multi-page contract is best as one PDF.</li>
            </ol>

            <Field label="Signed contract" required error={error}>
                {file ? (
                    <div className="flex items-center justify-between gap-3 rounded-lg border border-black/15 px-3 py-2 text-sm">
                        <span className="flex min-w-0 items-center gap-2">
                            <FileText className="size-4 shrink-0 text-gold-dark" />
                            <span className="truncate text-ink">{file.name}</span>
                        </span>
                        <button type="button" aria-label="Remove file" onClick={clear} className="rounded p-1 text-ink-soft hover:bg-black/5">
                            <X className="size-4" />
                        </button>
                    </div>
                ) : (
                    <button
                        type="button"
                        onClick={() => fileRef.current?.click()}
                        className={cx(
                            'flex w-full flex-col items-center gap-1 rounded-lg border border-dashed p-4 text-center text-sm transition hover:border-gold hover:bg-gold/5',
                            error ? 'border-red-400' : 'border-black/20',
                        )}
                    >
                        <FileUp className="size-5 text-ink-soft" />
                        <span className="font-semibold text-ink">Choose file</span>
                        <span className="text-xs text-ink-soft">PDF, JPG or PNG · up to {maxMb} MB</span>
                    </button>
                )}
                <input ref={fileRef} type="file" accept=".pdf,.jpg,.jpeg,.png" className="hidden" onChange={(e) => pick(e.target.files?.[0])} />
            </Field>

            <div className="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                {file && (
                    <OutlineButton onClick={clear} disabled={saving}>
                        Cancel
                    </OutlineButton>
                )}
                <GoldButton onClick={submit} disabled={saving}>
                    {saving ? 'Uploading…' : 'Upload Signed Contract'}
                </GoldButton>
            </div>
        </div>
    );
}

/* ---------------- Report a problem ---------------- */

/**
 * Before signing: what is wrong? The customer's own details are fixed in My Profile
 * (the contract is reissued when they save); anything else goes to the Project Manager.
 */
function ReportProblem({ projectId, max }: { projectId: number; max: number }) {
    const [open, setOpen] = useState(false);
    const [kind, setKind] = useState<'mine' | 'event' | null>(null);
    const [note, setNote] = useState('');
    const [error, setError] = useState('');
    const [saving, setSaving] = useState(false);

    const close = () => {
        setOpen(false);
        setKind(null);
        setNote('');
        setError('');
    };

    const send = () => {
        if (!note.trim()) {
            setError('Tell us what is wrong in the contract.');
            return;
        }
        router.post(
            `/customer/projects/${projectId}/contract/report`,
            { note: note.trim() },
            {
                preserveScroll: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
                onSuccess: () => {
                    close();
                    toast.success('Sent to our Project Manager. We will email you the corrected contract.');
                },
                onError: (e) => setError(e.note ?? 'Your report could not be sent. Please try again.'),
            },
        );
    };

    if (!open) {
        return (
            <p className="text-sm text-ink-soft">
                Something wrong in the contract?{' '}
                <button type="button" onClick={() => setOpen(true)} className="font-bold text-gold-dark hover:underline">
                    Report a problem
                </button>
            </p>
        );
    }

    const choice = (value: 'mine' | 'event', label: string) => (
        <label
            className={cx(
                'flex cursor-pointer items-start gap-2 rounded-lg border px-3 py-2 text-sm transition',
                kind === value ? 'border-gold bg-gold/10 text-ink' : 'border-black/10 text-ink hover:bg-black/[0.02]',
            )}
        >
            <input type="radio" name="contract-problem" checked={kind === value} onChange={() => setKind(value)} className="mt-0.5 accent-[#C9A013]" />
            {label}
        </label>
    );

    return (
        <div className="grid gap-3 rounded-xl bg-neutral-50 p-3">
            <p className="text-sm font-bold text-ink">What is wrong in the contract?</p>
            <div className="grid gap-2">
                {choice('mine', 'My name, contact number or address')}
                {choice('event', 'The event details or something else')}
            </div>

            {kind === 'mine' && (
                <div className="grid gap-2 text-sm">
                    <p className="text-ink-soft">These come from My Profile. Fix them there, and your contract is updated as soon as you save.</p>
                    <div className="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                        <OutlineButton onClick={close}>Cancel</OutlineButton>
                        <Link
                            href="/customer/profile"
                            className="inline-flex items-center justify-center gap-1.5 rounded-lg bg-gold px-4 py-2 text-sm font-bold text-white hover:bg-gold-dark"
                        >
                            <UserRound className="size-4" /> Go to My Profile
                        </Link>
                    </div>
                </div>
            )}

            {kind === 'event' && (
                <div className="grid gap-2">
                    <Field label="Tell us what should change" htmlFor="contract-problem-note" required error={error}>
                        <textarea
                            id="contract-problem-note"
                            maxLength={max}
                            value={note}
                            onChange={(e) => {
                                setNote(e.target.value);
                                if (error) setError('');
                            }}
                            placeholder="The venue should be the Grand Ballroom, not Function Room B."
                            className={cx(textareaClass, 'min-h-20', error && 'border-red-500')}
                        />
                    </Field>
                    <div className="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                        <OutlineButton onClick={close} disabled={saving}>
                            Cancel
                        </OutlineButton>
                        <GoldButton onClick={send} disabled={saving}>
                            {saving ? 'Sending...' : 'Send to Project Manager'}
                        </GoldButton>
                    </div>
                </div>
            )}

            {kind === null && (
                <div className="flex justify-end">
                    <OutlineButton onClick={close}>Cancel</OutlineButton>
                </div>
            )}
        </div>
    );
}

/* ---------------- Pieces ---------------- */

/** The 3 signing steps across the card. */
function Guide({ steps }: { steps: { title: string; hint: string }[] }) {
    return (
        // gap-px over a grey background draws the dividers between steps on every layout.
        <ol className="grid grid-cols-1 gap-px border-b border-black/10 bg-black/10 sm:grid-cols-3" aria-label="How to sign your contract">
            {steps.map((s, i) => (
                <li key={s.title} aria-current={i === 0 ? 'step' : undefined} className="flex items-start gap-3 bg-neutral-50 px-4 py-3 sm:px-5">
                    <span
                        className={cx(
                            'flex size-6 shrink-0 items-center justify-center rounded-full text-xs font-bold',
                            i === 0 ? 'bg-gold text-white' : 'bg-black/10 text-ink-soft',
                        )}
                    >
                        {i + 1}
                    </span>
                    <span className="min-w-0">
                        <span className={cx('block text-sm font-bold', i === 0 ? 'text-ink' : 'text-ink-soft')}>{s.title}</span>
                        <span className="block text-xs text-ink-soft">{s.hint}</span>
                    </span>
                </li>
            ))}
        </ol>
    );
}

/**
 * Contract price, reservation fee paid, and the final bill with when to pay it. Once the
 * bill exists, its status shows beside it (it is paid from the bar under the page header).
 */
function Payments({ summary: s, bill }: { summary: NonNullable<ContractInfo['summary']>; bill?: BillCard | null }) {
    return (
        <div className="text-sm">
            <h3 className="mb-1 font-bold text-ink">Payments</h3>
            <dl className="divide-y divide-black/5">
                <div className="flex justify-between gap-3 py-1.5">
                    <dt className="text-ink-soft">Contract price</dt>
                    <dd className="text-ink">{peso(s.quotationTotal)}</dd>
                </div>
                <div className="flex justify-between gap-3 py-1.5">
                    <dt className="text-ink-soft">Reservation fee paid</dt>
                    <dd className="text-ink">− {peso(s.reservationFeePaid)}</dd>
                </div>
                <div className="flex justify-between gap-3 py-1.5">
                    <dt>
                        <span className="flex flex-wrap items-center gap-2 font-semibold text-ink">
                            Final bill {bill && <BillStatePill bill={bill} />}
                        </span>
                        <span className="block text-xs text-ink-soft">
                            {bill?.state === 'paid'
                                ? `Paid${bill.paidOn ? ` ${formatDate(bill.paidOn)}` : ''}`
                                : `Pay any time before completion · by ${day(s.dueBy)}`}
                        </span>
                    </dt>
                    <dd className="font-bold text-ink">{peso(s.finalBilling)}</dd>
                </div>
            </dl>
        </div>
    );
}

/** Earlier versions, folded at the bottom of the card: status, the Project Manager's remarks, the signed copy. */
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
                    {versions.map((c) => {
                        const s = STATUS[c.status];
                        return (
                            <li key={c.id} className="rounded-lg border border-black/10 bg-white p-3">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <span className="text-sm">
                                        <span className="font-bold text-ink">Version {c.version}</span>
                                        <span className="text-ink-soft">
                                            {c.signedAt ? ` · signed ${formatDate(c.signedAt)}` : ` · issued ${formatDate(c.issuedAt)}`}
                                        </span>
                                    </span>
                                    <Pill tone={s.tone}>{s.label}</Pill>
                                </div>
                                {c.replacedReason && <p className="mt-2 text-sm text-ink-soft">{c.replacedReason}</p>}
                                {c.rejectionReason && (
                                    <p className="mt-2 text-sm">
                                        <span className="block text-xs font-semibold text-ink-soft">
                                            Project Manager&apos;s remarks{c.reviewedAt && ` · ${formatDate(c.reviewedAt)}`}
                                        </span>
                                        <span className="whitespace-pre-line text-ink">{c.rejectionReason}</span>
                                    </p>
                                )}
                                {c.signedFile && (
                                    <div className="mt-2 flex gap-3 text-xs font-bold text-gold-dark">
                                        <a
                                            href={c.signedFile.url}
                                            target="_blank"
                                            rel="noreferrer"
                                            className="inline-flex items-center gap-1 hover:underline"
                                        >
                                            <ExternalLink className="size-3.5" /> View signed copy
                                        </a>
                                        <a href={`${c.signedFile.url}&download=1`} className="inline-flex items-center gap-1 hover:underline">
                                            <Download className="size-3.5" /> Download
                                        </a>
                                    </div>
                                )}
                            </li>
                        );
                    })}
                </ul>
            )}
        </div>
    );
}

/** A file as a tile: what it is, its name, View and Download. */
function FileTile({ kind, name, url, icon }: { kind: string; name: string; url: string; icon?: ReactNode }) {
    const join = url.includes('?') ? '&' : '?';

    return (
        <div className="flex items-center gap-3 rounded-lg border border-black/10 p-3">
            <span className="flex size-10 shrink-0 items-center justify-center rounded-lg bg-gold/10 text-gold-dark">
                {icon ?? <FileSignature className="size-5" />}
            </span>
            <div className="min-w-0 flex-1">
                <p className="text-[11px] text-ink-soft">{kind}</p>
                <p className="truncate text-sm font-semibold text-ink" title={name}>
                    {name}
                </p>
                <div className="mt-0.5 flex flex-wrap gap-x-3 text-xs font-bold text-gold-dark">
                    <a href={url} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1 hover:underline">
                        <ExternalLink className="size-3.5" /> View
                    </a>
                    <a href={`${url}${join}download=1`} className="inline-flex items-center gap-1 hover:underline">
                        <Download className="size-3.5" /> Download
                    </a>
                </div>
            </div>
        </div>
    );
}
