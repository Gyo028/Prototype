import { FileText, Loader2, Paperclip, Pencil, Receipt, Undo2, X } from 'lucide-react';
import { useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { formatDate, formatTime } from '@/components/customer/project-types';
import { Field, cx, inputClass, selectClass, textareaClass } from '@/components/dashboard/ui';
import { BUDGET_RANGES } from '@/data/project-manager/project-requests';
import type { ProjectDecision } from '@/data/project-manager/project-requests';
import type { Project } from '@/data/project-manager/projects';
import { eventTimeProblem } from '@/lib/event-times';

/*
 * Recording the outcome of a consultation.
 *
 * The form asks only what each path needs:
 *  - Not held: why (the customer didn't attend or asked to move it) and a short note.
 *    The booking is closed and the customer books again.
 *  - Held: the customer's decision and a summary first. Do not proceed then needs only
 *    the reason. Proceed and On hold also need the ocular visit (always required for
 *    standard events, chosen for custom projects).
 *  - The event details show as requested. "Change" opens them for editing when the
 *    customer agreed to something different; the requested values are kept on record.
 *  - An optional PDF or DOCX file holds the full consultation notes.
 *
 * The same checks run on the server (ConsultationController).
 */

export const NOT_HELD_REASONS = ['Customer did not attend', 'Rescheduled'] as const;
type NotHeldReason = (typeof NOT_HELD_REASONS)[number];

const NOT_HELD_LABELS: Record<NotHeldReason, string> = {
    'Customer did not attend': "Customer didn't attend",
    Rescheduled: 'Customer asked to move it',
};

const DECISION_LABELS: Record<ProjectDecision, string> = { Proceed: 'Proceed', 'On hold': 'On hold', 'Do not proceed': "Don't proceed" };

/** Agreed dates are at least 1 month after the consultation, custom projects 2 weeks (same as the server). */
export const MIN_MONTHS_AFTER_CONSULTATION = 1;
export const MIN_DAYS_AFTER_CONSULTATION_CUSTOM = 14;
export const NOTES_FILE_MAX_MB = 10;
const NOTES_FILE_TYPES = ['pdf', 'docx'];
const RESERVATION_FEE_RATE = 0.1;
const MIN_EXACT_BUDGET = { standard: 10000, custom: 50000 };

/** The amounts behind each budget range (same as ServiceRequest::BUDGET_RANGES). */
const BUDGET_BOUNDS: Record<string, [number, number | null]> = {
    'Below ₱50,000': [0, 50000],
    '₱50,000 – ₱100,000': [50000, 100000],
    '₱100,000 – ₱250,000': [100000, 250000],
    '₱250,000 – ₱500,000': [250000, 500000],
    'Above ₱500,000': [500000, null],
};

export type ConsultationValues = {
    held: '' | 'yes' | 'no';
    notHeldReason: NotHeldReason | '';
    summary: string;
    decision: ProjectDecision | '';
    decisionReason: string;
    ocularVisitRequired: '' | 'yes' | 'no';
    additionalNotes: string;
    detailsChanged: boolean;
    eventDate: string; // 'YYYY-MM-DD'
    endDate: string; // custom projects only
    startTime: string; // 'HH:mm'
    endTime: string;
    venue: string;
    guests: string; // text while typing
    budget: string; // a range label, or 'exact'
    budgetExact: string;
};

export type ConsultationErrors = Partial<Record<keyof ConsultationValues | 'outcome' | 'notesFile', string>>;

export type NotesFileChange = { file: File | null; remove: boolean };

const peso = (n: number) => `₱${n.toLocaleString('en-PH', { maximumFractionDigits: 2 })}`;

/** 'YYYY-MM-DD' plus n days. */
function addDays(iso: string, days: number) {
    const [y, m, d] = iso.split('-').map(Number);
    const date = new Date(Date.UTC(y, m - 1, d + days));
    return date.toISOString().slice(0, 10);
}

/** Today in the Philippines as 'YYYY-MM-DD'. */
const todayISO = () => new Date().toLocaleDateString('en-CA', { timeZone: 'Asia/Manila' });

/** 'YYYY-MM-DD' plus n months, or that month's last day when it is shorter (Jan 31 + 1 month = Feb 28), like the server. */
function addMonths(iso: string, months: number) {
    const [y, m, d] = iso.split('-').map(Number);
    const last = new Date(Date.UTC(y, m - 1 + months + 1, 0)).getUTCDate();
    return new Date(Date.UTC(y, m - 1 + months, Math.min(d, last))).toISOString().slice(0, 10);
}

/** The earliest agreed date: 1 month after the consultation (custom: 2 weeks), and not in the past. */
export function earliestEventDate(consultationDate: string | undefined, custom = false) {
    const today = todayISO();
    const after = !consultationDate
        ? today
        : custom
          ? addDays(consultationDate, MIN_DAYS_AFTER_CONSULTATION_CUSTOM)
          : addMonths(consultationDate, MIN_MONTHS_AFTER_CONSULTATION);
    return after > today ? after : today;
}

function initialValues(p: Project): ConsultationValues {
    const exact = p.budgetMin !== undefined && p.budgetMax !== undefined && p.budgetMax !== null && p.budgetMin === p.budgetMax;
    return {
        held: '',
        notHeldReason: '',
        summary: '',
        decision: '',
        decisionReason: '',
        ocularVisitRequired: '',
        additionalNotes: '',
        detailsChanged: false,
        eventDate: p.eventDate,
        endDate: p.endDate ?? p.eventDate,
        startTime: p.startTime,
        endTime: p.endTime,
        venue: p.venue,
        guests: p.guests === null ? '' : String(p.guests),
        budget: exact ? 'exact' : BUDGET_RANGES.includes(p.budget) ? p.budget : '',
        budgetExact: exact ? String(p.budgetMin) : '',
    };
}

/** The reservation fee a custom project would get with this budget (10% of the exact amount or the range's maximum). */
function customFee(v: ConsultationValues): number | null {
    if (v.budget === 'exact') {
        const amount = Number(v.budgetExact);
        return amount > 0 ? Math.round(amount * RESERVATION_FEE_RATE * 100) / 100 : null;
    }
    const bounds = BUDGET_BOUNDS[v.budget];
    return bounds ? (bounds[1] ?? bounds[0]) * RESERVATION_FEE_RATE : null;
}

function validate(v: ConsultationValues, p: Project, earliest: string, file: File | null): ConsultationErrors {
    const e: ConsultationErrors = {};
    const custom = p.requestType === 'custom';

    if (!v.held) e.held = 'Select whether the consultation was held.';
    if (v.held === 'no') {
        if (!v.notHeldReason) e.notHeldReason = 'Select what happened.';
        if (!v.summary.trim()) e.summary = 'Write a short note for the record.';
        return e;
    }
    if (v.held !== 'yes') return e;

    if (!v.decision) e.decision = "Select the customer's decision.";
    if (!v.summary.trim()) e.summary = 'Summarize what was discussed and agreed.';
    if (v.decision === 'Do not proceed') {
        if (!v.decisionReason.trim()) e.decisionReason = 'Give the reason the project will not proceed.';
        return e;
    }
    if (custom && !v.ocularVisitRequired) e.ocularVisitRequired = 'Specify whether an ocular visit is required.';

    if (file) {
        const ext = file.name.split('.').pop()?.toLowerCase() ?? '';
        if (!NOTES_FILE_TYPES.includes(ext)) e.notesFile = 'The notes file must be a PDF or DOCX file.';
        else if (file.size > NOTES_FILE_MAX_MB * 1024 * 1024) e.notesFile = `The notes file must be ${NOTES_FILE_MAX_MB} MB or smaller.`;
    }

    if (!v.detailsChanged) return e;

    if (!v.eventDate) e.eventDate = custom ? 'Enter the start date.' : 'Enter the event date.';
    else if (v.eventDate < earliest) e.eventDate = `Pick ${formatDate(earliest)} or later (at least ${custom ? '2 weeks' : '1 month'} after the consultation).`;
    if (custom) {
        if (!v.endDate) e.endDate = 'Enter the end date.';
        else if (v.eventDate && v.endDate < v.eventDate) e.endDate = 'The end date cannot be before the start date.';
    } else {
        if (!v.startTime) e.startTime = 'Enter the start time.';
        if (!v.endTime) e.endTime = 'Enter the end time.';
        else if (v.startTime && eventTimeProblem(v.startTime, v.endTime)) e.endTime = eventTimeProblem(v.startTime, v.endTime) ?? undefined;
    }
    if (!v.venue.trim()) e.venue = 'Enter the venue.';
    if (p.guests !== null && (!v.guests || Number(v.guests) < 1)) e.guests = 'Enter the expected number of guests.';
    if (!v.budget) e.budget = 'Choose the budget.';
    if (v.budget === 'exact') {
        const min = MIN_EXACT_BUDGET[custom ? 'custom' : 'standard'];
        if (!v.budgetExact) e.budgetExact = 'Enter the exact budget.';
        else if (Number(v.budgetExact) < min) e.budgetExact = `The exact budget must be at least ${peso(min)}.`;
    }

    return e;
}

/* ---------- small pieces ---------- */

function Part({ title, aside, children, id }: { title: ReactNode; aside?: ReactNode; children: ReactNode; id?: string }) {
    return (
        <div id={id} className="scroll-mt-24 border-t border-black/10 px-4 py-4 sm:px-5">
            <div className="mb-2.5 flex items-baseline justify-between gap-3">
                <h3 className="text-xs font-bold tracking-wide text-ink-soft uppercase">{title}</h3>
                {aside}
            </div>
            {children}
        </div>
    );
}

/** Buttons that work like radio buttons. */
function Choices<T extends string>({
    id,
    label,
    options,
    value,
    onChange,
    error,
}: {
    id: string;
    label: string;
    options: { value: T; label: string }[];
    value: T | '';
    onChange: (value: T) => void;
    error?: string;
}) {
    return (
        <div id={id} className="scroll-mt-24">
            <div role="radiogroup" aria-label={label} className="flex flex-wrap gap-2">
                {options.map((o) => (
                    <button
                        key={o.value}
                        type="button"
                        role="radio"
                        aria-checked={value === o.value}
                        onClick={() => onChange(o.value)}
                        className={cx(
                            'min-h-9 rounded-lg border px-3.5 py-1.5 text-sm font-semibold transition',
                            value === o.value
                                ? 'border-gold bg-gold text-white'
                                : cx('bg-white text-ink hover:bg-gold/10', error ? 'border-red-500' : 'border-black/15'),
                        )}
                    >
                        {o.label}
                    </button>
                ))}
            </div>
            {error && <p className="mt-1.5 text-xs text-red-600">{error}</p>}
        </div>
    );
}

function Fact({ label, value, wide = false }: { label: string; value: string; wide?: boolean }) {
    return (
        <div className={cx('min-w-0', wide && 'sm:col-span-2')}>
            <p className="text-xs text-ink-soft">{label}</p>
            <p className="text-sm font-semibold break-words text-ink">{value}</p>
        </div>
    );
}

/* ---------- the form ---------- */

type Props = {
    project: Project;
    /** When the booked consultation was ('YYYY-MM-DD'), for the earliest agreed date. */
    consultationDate?: string;
    /** "Dec 12, 10:00 AM · Online", shown in the form's title. */
    heading: string;
    saving: boolean;
    serverErrors: ConsultationErrors;
    onCancel: () => void;
    onSave: (values: ConsultationValues, file: NotesFileChange) => void;
};

export default function ConsultationForm({ project: p, consultationDate, heading, saving, serverErrors, onCancel, onSave }: Props) {
    const custom = p.requestType === 'custom';
    const budgets = custom ? BUDGET_RANGES.slice(1) : BUDGET_RANGES; // custom projects start at ₱50,000
    const earliest = earliestEventDate(consultationDate, custom);
    const existingFile = p.consultation?.notesFile ?? null;

    const [values, setValues] = useState<ConsultationValues>(() => initialValues(p));
    const [clientErrors, setClientErrors] = useState<ConsultationErrors>({});
    const [file, setFile] = useState<File | null>(null);
    const [removeFile, setRemoveFile] = useState(false);
    const fileInput = useRef<HTMLInputElement>(null);

    // Browser checks first; the server's errors show when the browser found nothing.
    const errors: ConsultationErrors = Object.keys(clientErrors).length ? clientErrors : serverErrors;

    const set = <K extends keyof ConsultationValues>(key: K, value: ConsultationValues[K]) => {
        setValues((v) => ({ ...v, [key]: value }));
        if (clientErrors[key]) {
            setClientErrors((e) => {
                const next = { ...e };
                delete next[key];
                return next;
            });
        }
    };

    const held = values.held === 'yes';
    const closing = values.decision === 'Do not proceed';
    const goingOn = held && values.decision !== '' && !closing;

    const submit = () => {
        const e = validate(values, p, earliest, file);
        setClientErrors(e);
        const first = Object.keys(e)[0];
        if (first) {
            // Scroll the first missing answer into view.
            document.getElementById(`c-${first}`)?.scrollIntoView({ behavior: 'smooth', block: 'center' });
            return;
        }
        onSave(values, { file, remove: removeFile && !file });
    };

    const fee = custom && values.detailsChanged ? customFee(values) : null;
    const feeNow = p.reservationFee.amount;
    const feeAfter = fee ?? feeNow;

    const footer = !held
        ? values.held === 'no'
            ? 'Closes this booking. The customer is asked to book again.'
            : 'Answer the questions above.'
        : values.decision === 'Proceed'
          ? `Issues the ${peso(feeAfter)} reservation fee bill and emails the customer.`
          : values.decision === 'On hold'
            ? 'Puts the project on hold while the customer decides.'
            : closing
              ? 'Closes the project and emails the customer the reason.'
              : "Select the customer's decision.";

    const when = (from: string, to: string) => `${formatTime(from)} – ${formatTime(to)}`;

    return (
        <form
            noValidate
            className="overflow-clip rounded-xl border border-black/10 bg-white"
            onSubmit={(e) => {
                e.preventDefault();
                submit();
            }}
        >
            <div className="px-4 py-3 sm:px-5">
                <h3 className="text-base font-bold text-ink">Record outcome</h3>
                <p className="text-sm text-ink-soft">{heading}</p>
            </div>

            {errors.outcome && (
                <p role="alert" className="border-t border-red-200 bg-red-50 px-4 py-2.5 text-sm text-red-700 sm:px-5">
                    {errors.outcome}
                </p>
            )}

            <Part title="Did the consultation happen?">
                <Choices
                    id="c-held"
                    label="Did the consultation happen?"
                    options={[
                        { value: 'yes', label: 'Yes, it was held' },
                        { value: 'no', label: 'No' },
                    ]}
                    value={values.held}
                    onChange={(v) => set('held', v)}
                    error={errors.held}
                />
            </Part>

            {values.held === 'no' && (
                <Part title="What happened?">
                    <div className="grid gap-3">
                        <Choices
                            id="c-notHeldReason"
                            label="What happened?"
                            options={NOT_HELD_REASONS.map((r) => ({ value: r, label: NOT_HELD_LABELS[r] }))}
                            value={values.notHeldReason}
                            onChange={(v) => set('notHeldReason', v)}
                            error={errors.notHeldReason}
                        />
                        <Field label="Note for the record" htmlFor="c-summary" required error={errors.summary}>
                            <textarea
                                id="c-summary"
                                maxLength={2000}
                                value={values.summary}
                                onChange={(e) => set('summary', e.target.value)}
                                placeholder="e.g. Customer asked to move it to next week because of a family matter."
                                className={cx(textareaClass, 'min-h-20', errors.summary && 'border-red-500')}
                            />
                        </Field>
                    </div>
                </Part>
            )}

            {held && (
                <>
                    <Part title="Customer's decision">
                        <Choices
                            id="c-decision"
                            label="Customer's decision"
                            options={(['Proceed', 'On hold', 'Do not proceed'] as const).map((d) => ({ value: d, label: DECISION_LABELS[d] }))}
                            value={values.decision}
                            onChange={(v) => set('decision', v)}
                            error={errors.decision}
                        />
                        {values.decision === 'On hold' && (
                            <p className="mt-2 text-xs text-ink-soft">The project waits while the customer decides. Record their decision when they get back to you.</p>
                        )}
                    </Part>

                    <Part title="Summary">
                        <div className="grid gap-3">
                            <Field label="What was discussed and agreed" htmlFor="c-summary" required error={errors.summary}>
                                <textarea
                                    id="c-summary"
                                    maxLength={2000}
                                    value={values.summary}
                                    onChange={(e) => set('summary', e.target.value)}
                                    placeholder="e.g. Customer confirmed the pastel garden theme and wants a kids' corner near the stage."
                                    className={cx(textareaClass, 'min-h-24', errors.summary && 'border-red-500')}
                                />
                            </Field>
                            {closing && (
                                <Field label="Reason for not proceeding" htmlFor="c-decisionReason" required error={errors.decisionReason}>
                                    <textarea
                                        id="c-decisionReason"
                                        maxLength={1000}
                                        value={values.decisionReason}
                                        onChange={(e) => set('decisionReason', e.target.value)}
                                        placeholder="e.g. The venue cannot accommodate the required setup."
                                        className={cx(textareaClass, 'min-h-20', errors.decisionReason && 'border-red-500')}
                                    />
                                </Field>
                            )}
                        </div>
                    </Part>
                </>
            )}

            {goingOn && (
                <>
                    <Part title="Ocular visit">
                        {custom ? (
                            <Choices
                                id="c-ocularVisitRequired"
                                label="Ocular visit"
                                options={[
                                    { value: 'yes', label: 'Required' },
                                    { value: 'no', label: 'Not required' },
                                ]}
                                value={values.ocularVisitRequired}
                                onChange={(v) => set('ocularVisitRequired', v)}
                                error={errors.ocularVisitRequired}
                            />
                        ) : (
                            <p className="text-sm text-ink">
                                <span className="font-semibold">Required</span>
                                <span className="text-ink-soft"> · always for standard events, so the designer can check the venue first.</span>
                            </p>
                        )}
                        <p className="mt-2 text-xs text-ink-soft">The customer books the visit after paying the reservation fee.</p>
                    </Part>

                    <Part
                        id="c-details"
                        title="Event details"
                        aside={
                            <button
                                type="button"
                                onClick={() => set('detailsChanged', !values.detailsChanged)}
                                className="inline-flex items-center gap-1 text-xs font-bold text-gold-dark hover:underline"
                            >
                                {values.detailsChanged ? (
                                    <>
                                        <Undo2 className="size-3.5" /> Keep as requested
                                    </>
                                ) : (
                                    <>
                                        <Pencil className="size-3.5" /> Change
                                    </>
                                )}
                            </button>
                        }
                    >
                        {values.detailsChanged ? (
                            <EditDetails
                                project={p}
                                values={values}
                                set={set}
                                errors={errors}
                                earliest={earliest}
                                budgets={budgets}
                            />
                        ) : (
                            <div className="grid grid-cols-2 gap-x-4 gap-y-3 sm:grid-cols-4">
                                <Fact
                                    label={custom ? 'Dates' : 'Date and time'}
                                    value={
                                        custom
                                            ? p.endDate && p.endDate !== p.eventDate
                                                ? `${formatDate(p.eventDate)} – ${formatDate(p.endDate)}`
                                                : formatDate(p.eventDate)
                                            : `${formatDate(p.eventDate)} · ${when(p.startTime, p.endTime)}`
                                    }
                                    wide
                                />
                                <Fact label="Venue" value={p.venue} />
                                {p.guests !== null && <Fact label="Guests" value={String(p.guests)} />}
                                <Fact label="Budget" value={p.budget} />
                            </div>
                        )}
                        <p className="mt-2.5 text-xs text-ink-soft">
                            {values.detailsChanged
                                ? 'Saving updates the request. What the customer first requested stays on record and shows as "Requested".'
                                : 'As the customer requested. Change them only if the customer agreed to something different.'}
                        </p>
                        {values.detailsChanged && (
                            <p className="mt-2 flex items-start gap-1.5 rounded-lg bg-black/[0.03] px-3 py-2 text-xs text-ink">
                                <Receipt className="mt-px size-3.5 shrink-0 text-gold-dark" />
                                {custom
                                    ? fee !== null && fee !== feeNow
                                        ? `Reservation fee: ${peso(feeNow)} → ${peso(fee)} (10% of the budget).`
                                        : `Reservation fee: ${peso(feeNow)} (10% of the budget).`
                                    : `The budget doesn't change the reservation fee: it stays ${peso(feeNow)}, 10% of the initial quotation.`}
                            </p>
                        )}
                    </Part>

                    <Part title="Special requests or changes (optional)">
                        <textarea
                            id="c-additionalNotes"
                            aria-label="Special requests or changes"
                            maxLength={2000}
                            value={values.additionalNotes}
                            onChange={(e) => set('additionalNotes', e.target.value)}
                            placeholder="e.g. Add a tent as a backup in case of rain."
                            className={cx(textareaClass, 'min-h-16')}
                        />
                    </Part>

                    <Part title="Consultation notes file (optional)">
                        <div id="c-notesFile" className="scroll-mt-24 grid gap-2">
                            {existingFile && !removeFile && !file && (
                                <div className="flex min-w-0 items-center gap-2 rounded-lg border border-black/10 px-3 py-2 text-sm">
                                    <FileText className="size-4 shrink-0 text-gold-dark" />
                                    <span className="min-w-0 flex-1 truncate">{existingFile.name}</span>
                                    <button type="button" onClick={() => setRemoveFile(true)} className="text-xs font-bold text-red-700 hover:underline">
                                        Remove
                                    </button>
                                </div>
                            )}
                            {file ? (
                                <div className="flex min-w-0 items-center gap-2 rounded-lg border border-gold/50 bg-gold/5 px-3 py-2 text-sm">
                                    <FileText className="size-4 shrink-0 text-gold-dark" />
                                    <span className="min-w-0 flex-1 truncate">{file.name}</span>
                                    <button
                                        type="button"
                                        aria-label="Remove the selected file"
                                        onClick={() => {
                                            setFile(null);
                                            if (fileInput.current) fileInput.current.value = '';
                                        }}
                                        className="rounded p-0.5 text-ink-soft hover:bg-black/5"
                                    >
                                        <X className="size-4" />
                                    </button>
                                </div>
                            ) : (
                                <label className="inline-flex w-full cursor-pointer items-center justify-center gap-1.5 rounded-lg border border-dashed border-black/20 px-3 py-2.5 text-sm font-semibold text-ink hover:border-gold hover:bg-gold/5 sm:w-auto sm:justify-start">
                                    <Paperclip className="size-4 text-gold-dark" />
                                    {existingFile && !removeFile ? 'Replace the file' : 'Attach a PDF or DOCX'}
                                    <input
                                        ref={fileInput}
                                        type="file"
                                        accept=".pdf,.docx"
                                        className="sr-only"
                                        onChange={(e) => {
                                            setFile(e.target.files?.[0] ?? null);
                                            setClientErrors((current) => {
                                                const next = { ...current };
                                                delete next.notesFile;
                                                return next;
                                            });
                                        }}
                                    />
                                </label>
                            )}
                            {errors.notesFile && <p className="text-xs text-red-600">{errors.notesFile}</p>}
                            <p className="text-xs text-ink-soft">
                                Up to {NOTES_FILE_MAX_MB} MB. The customer and the Design Specialist can open it. The summary above stays the short version.
                            </p>
                        </div>
                    </Part>
                </>
            )}

            {/* Stays in view while the form scrolls. */}
            <div className="sticky bottom-0 z-10 flex flex-col gap-3 border-t border-black/10 bg-[#fcfcfc]/95 px-4 py-3 backdrop-blur sm:flex-row sm:items-center sm:px-5">
                <p className="flex-1 text-sm text-ink-soft">{footer}</p>
                <div className="grid grid-cols-2 gap-2 sm:flex">
                    <button
                        type="button"
                        onClick={onCancel}
                        disabled={saving}
                        className="inline-flex items-center justify-center rounded-lg border border-black/15 bg-white px-4 py-2 text-sm font-bold text-ink hover:bg-black/[0.03] disabled:opacity-50"
                    >
                        Cancel
                    </button>
                    <button
                        type="submit"
                        disabled={saving}
                        className="inline-flex items-center justify-center gap-1.5 rounded-lg bg-gold px-4 py-2 text-sm font-bold text-white hover:bg-gold-dark disabled:opacity-60"
                    >
                        {saving && <Loader2 className="size-4 animate-spin" />}
                        {saving ? 'Saving…' : values.held === 'no' ? 'Close booking' : 'Save outcome'}
                    </button>
                </div>
            </div>
        </form>
    );
}

/** The event details, open for editing. */
function EditDetails({
    project: p,
    values: v,
    set,
    errors,
    earliest,
    budgets,
}: {
    project: Project;
    values: ConsultationValues;
    set: <K extends keyof ConsultationValues>(key: K, value: ConsultationValues[K]) => void;
    errors: ConsultationErrors;
    earliest: string;
    budgets: string[];
}) {
    const custom = p.requestType === 'custom';

    return (
        <div className="grid gap-3">
            <div className="grid gap-3 sm:grid-cols-3">
                <Field label={custom ? 'Start date' : 'Event date'} htmlFor="c-eventDate" required error={errors.eventDate}>
                    <input
                        id="c-eventDate"
                        type="date"
                        min={earliest}
                        value={v.eventDate}
                        onChange={(e) => set('eventDate', e.target.value)}
                        className={cx(inputClass, errors.eventDate && 'border-red-500')}
                    />
                </Field>
                {custom ? (
                    <Field label="End date" htmlFor="c-endDate" required error={errors.endDate}>
                        <input
                            id="c-endDate"
                            type="date"
                            min={v.eventDate || earliest}
                            value={v.endDate}
                            onChange={(e) => set('endDate', e.target.value)}
                            className={cx(inputClass, errors.endDate && 'border-red-500')}
                        />
                    </Field>
                ) : (
                    <>
                        <Field label="Start time" htmlFor="c-startTime" required error={errors.startTime}>
                            <input
                                id="c-startTime"
                                type="time"
                                value={v.startTime}
                                onChange={(e) => set('startTime', e.target.value)}
                                className={cx(inputClass, errors.startTime && 'border-red-500')}
                            />
                        </Field>
                        <Field label="End time" htmlFor="c-endTime" required error={errors.endTime}>
                            <input
                                id="c-endTime"
                                type="time"
                                value={v.endTime}
                                onChange={(e) => set('endTime', e.target.value)}
                                className={cx(inputClass, errors.endTime && 'border-red-500')}
                            />
                        </Field>
                    </>
                )}
            </div>
            <p className="-mt-1 text-xs text-ink-soft">Earliest date: {formatDate(earliest)}, {custom ? '2 weeks' : '1 month'} after the consultation.</p>

            <div className="grid gap-3 sm:grid-cols-3">
                <Field label={custom ? 'Venue or mall location' : 'Venue'} htmlFor="c-venue" required error={errors.venue} className={p.guests === null ? 'sm:col-span-3' : 'sm:col-span-2'}>
                    <input
                        id="c-venue"
                        maxLength={255}
                        value={v.venue}
                        onChange={(e) => set('venue', e.target.value)}
                        className={cx(inputClass, errors.venue && 'border-red-500')}
                    />
                </Field>
                {p.guests !== null && (
                    <Field label="Guests" htmlFor="c-guests" required error={errors.guests}>
                        <input
                            id="c-guests"
                            type="number"
                            inputMode="numeric"
                            min={1}
                            value={v.guests}
                            onChange={(e) => set('guests', e.target.value)}
                            className={cx(inputClass, errors.guests && 'border-red-500')}
                        />
                    </Field>
                )}
            </div>

            <div className="grid gap-3 sm:grid-cols-3">
                <Field label="Budget" htmlFor="c-budget" required error={errors.budget} className="sm:col-span-2">
                    <select
                        id="c-budget"
                        value={v.budget}
                        onChange={(e) => set('budget', e.target.value)}
                        className={cx(selectClass, errors.budget && 'border-red-500')}
                    >
                        <option value="" disabled>
                            Choose…
                        </option>
                        {budgets.map((b) => (
                            <option key={b} value={b}>
                                {b}
                            </option>
                        ))}
                        <option value="exact">An exact amount</option>
                    </select>
                </Field>
                {v.budget === 'exact' && (
                    <Field label="Exact budget (₱)" htmlFor="c-budgetExact" required error={errors.budgetExact}>
                        <input
                            id="c-budgetExact"
                            type="number"
                            inputMode="decimal"
                            min={0}
                            step="0.01"
                            value={v.budgetExact}
                            onChange={(e) => set('budgetExact', e.target.value)}
                            className={cx(inputClass, errors.budgetExact && 'border-red-500')}
                        />
                    </Field>
                )}
            </div>
        </div>
    );
}
