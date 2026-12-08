import { FileText, ImageIcon, Loader2, Plus, Upload, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { Field, cx, textareaClass } from '@/components/dashboard/ui';
import { PHOTO_EXTENSIONS, PHOTO_MAX_MB, REPORT_EXTENSIONS, REPORT_MAX_MB } from '@/data/project-manager/projects';
import type { Project, SitePhoto } from '@/data/project-manager/projects';

/*
 * Recording an ocular visit's outcome.
 *  - "Did the visit happen?" first. No: what happened (the customer didn't attend, asked
 *    to move it, or the venue didn't allow access) and a short note; the booking is
 *    closed and the customer books again.
 *  - Yes: the site assessment report (PDF or DOCX, required), up to 20 venue photos and
 *    notes for the designer. When updating, the saved report can be kept and photos
 *    removed or added.
 * The same checks run on the server (SiteAssessmentController).
 */

export const MAX_PHOTOS = 20;

export const NOT_HELD_REASONS = [
    { value: 'Customer did not attend', label: "Customer didn't attend" },
    { value: 'Rescheduled', label: 'Customer asked to move it' },
    { value: 'No access', label: "Venue didn't allow access" },
] as const;

type NotHeldReason = (typeof NOT_HELD_REASONS)[number]['value'];

/** A photo picked in this form but not saved yet; `preview` is a temporary browser URL. */
export type NewPhoto = { key: string; file: File; preview: string };

export type SiteAssessmentValues =
    | { held: 'no'; reason: NotHeldReason; note: string }
    | { held: 'yes'; findings: string; reportFile: File | null; keptPhotos: SitePhoto[]; newPhotos: NewPhoto[] };

export type SiteAssessmentErrors = Partial<Record<'held' | 'reason' | 'note' | 'report' | 'photos' | 'visit', string>>;

const extensionOf = (name: string) => name.split('.').pop()?.toLowerCase() ?? '';
const tooBig = (file: File, maxMb: number) => file.size > maxMb * 1024 * 1024;

function Part({ title, children, id }: { title: ReactNode; children: ReactNode; id?: string }) {
    return (
        <div id={id} className="scroll-mt-24 border-t border-black/10 px-4 py-4 sm:px-5">
            <h3 className="mb-2.5 text-xs font-bold tracking-wide text-ink-soft uppercase">{title}</h3>
            {children}
        </div>
    );
}

function Choice({ active, onClick, children, error }: { active: boolean; onClick: () => void; children: ReactNode; error?: boolean }) {
    return (
        <button
            type="button"
            role="radio"
            aria-checked={active}
            onClick={onClick}
            className={cx(
                'min-h-9 rounded-lg border px-3.5 py-1.5 text-sm font-semibold transition',
                active ? 'border-gold bg-gold text-white' : cx('bg-white text-ink hover:bg-gold/10', error ? 'border-red-500' : 'border-black/15'),
            )}
        >
            {children}
        </button>
    );
}

type Props = {
    project: Project;
    /** "Dec 18, 9:00 AM · Blue Leaf Cosmopolitan", shown under the title. */
    heading: string;
    /** Updating a recorded assessment: no "Did it happen?" question. */
    updating: boolean;
    saving: boolean;
    serverErrors: SiteAssessmentErrors;
    onCancel: () => void;
    onSave: (values: SiteAssessmentValues) => void;
};

export default function SiteAssessmentForm({ project, heading, updating, saving, serverErrors, onCancel, onSave }: Props) {
    const saved = project.siteAssessment;

    const [held, setHeld] = useState<'' | 'yes' | 'no'>(updating ? 'yes' : '');
    const [reason, setReason] = useState<NotHeldReason | ''>('');
    const [note, setNote] = useState('');
    const [findings, setFindings] = useState(saved?.findings ?? '');
    const [reportFile, setReportFile] = useState<File | null>(null);
    const [keptPhotos, setKeptPhotos] = useState<SitePhoto[]>(saved?.photos ?? []);
    const [newPhotos, setNewPhotos] = useState<NewPhoto[]>([]);
    const [clientErrors, setClientErrors] = useState<SiteAssessmentErrors>({});

    const reportInput = useRef<HTMLInputElement>(null);
    const photoInput = useRef<HTMLInputElement>(null);
    const errors: SiteAssessmentErrors = Object.keys(clientErrors).length ? clientErrors : serverErrors;
    const photoCount = keptPhotos.length + newPhotos.length;

    // Free the temporary previews when the form closes without saving.
    const newPhotosRef = useRef(newPhotos);
    newPhotosRef.current = newPhotos;
    const savedRef = useRef(false);
    useEffect(
        () => () => {
            if (!savedRef.current) newPhotosRef.current.forEach((p) => URL.revokeObjectURL(p.preview));
        },
        [],
    );

    const setError = (key: keyof SiteAssessmentErrors, message?: string) =>
        setClientErrors((e) => {
            const next = { ...e };
            if (message) next[key] = message;
            else delete next[key];
            return next;
        });

    const pickReport = (file: File | undefined) => {
        if (!file) return;
        if (!(REPORT_EXTENSIONS as readonly string[]).includes(extensionOf(file.name))) setError('report', 'The report must be a PDF or DOCX file.');
        else if (tooBig(file, REPORT_MAX_MB)) setError('report', `The report must be ${REPORT_MAX_MB} MB or smaller.`);
        else {
            setReportFile(file);
            setError('report');
        }
        if (reportInput.current) reportInput.current.value = '';
    };

    const pickPhotos = (files: FileList | null) => {
        if (!files) return;
        const accepted: NewPhoto[] = [];
        const skipped: string[] = [];
        let room = MAX_PHOTOS - photoCount;

        Array.from(files).forEach((file) => {
            const ok = (PHOTO_EXTENSIONS as readonly string[]).includes(extensionOf(file.name)) && !tooBig(file, PHOTO_MAX_MB);
            if (!ok || room <= 0) {
                skipped.push(file.name);
                return;
            }
            room -= 1;
            accepted.push({ key: `${file.name}-${file.lastModified}-${Math.random()}`, file, preview: URL.createObjectURL(file) });
        });

        setNewPhotos((list) => [...list, ...accepted]);
        setError(
            'photos',
            skipped.length ? `Skipped ${skipped.join(', ')}. Up to ${MAX_PHOTOS} photos, JPG, PNG or WEBP, ${PHOTO_MAX_MB} MB or smaller each.` : undefined,
        );
        if (photoInput.current) photoInput.current.value = '';
    };

    const removeNewPhoto = (key: string) =>
        setNewPhotos((list) => {
            const photo = list.find((p) => p.key === key);
            if (photo) URL.revokeObjectURL(photo.preview);
            return list.filter((p) => p.key !== key);
        });

    const submit = () => {
        const e: SiteAssessmentErrors = {};
        if (!held) e.held = 'Select whether the visit happened.';
        if (held === 'no') {
            if (!reason) e.reason = 'Select what happened.';
            if (!note.trim()) e.note = 'Write a short note for the record.';
        }
        if (held === 'yes' && !reportFile && !saved) e.report = 'Upload the site assessment report (PDF or DOCX) before saving.';
        setClientErrors(e);

        const first = Object.keys(e)[0];
        if (first) {
            document.getElementById(`sa-${first}`)?.scrollIntoView({ behavior: 'smooth', block: 'center' });
            return;
        }

        savedRef.current = true;
        onSave(held === 'no' ? { held: 'no', reason: reason as NotHeldReason, note: note.trim() } : { held: 'yes', findings, reportFile, keptPhotos, newPhotos });
    };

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
                <h3 className="text-base font-bold text-ink">{updating ? 'Update site assessment' : 'Record site assessment'}</h3>
                <p className="text-sm break-words text-ink-soft">{heading}</p>
            </div>

            {errors.visit && (
                <p role="alert" className="border-t border-red-200 bg-red-50 px-4 py-2.5 text-sm text-red-700 sm:px-5">
                    {errors.visit}
                </p>
            )}

            {!updating && (
                <Part title="Did the visit happen?" id="sa-held">
                    <div role="radiogroup" aria-label="Did the visit happen?" className="flex flex-wrap gap-2">
                        <Choice active={held === 'yes'} onClick={() => setHeld('yes')} error={!!errors.held}>
                            Yes, it was held
                        </Choice>
                        <Choice active={held === 'no'} onClick={() => setHeld('no')} error={!!errors.held}>
                            No
                        </Choice>
                    </div>
                    {errors.held && <p className="mt-1.5 text-xs text-red-600">{errors.held}</p>}
                </Part>
            )}

            {held === 'no' && (
                <Part title="What happened?" id="sa-reason">
                    <div className="grid gap-3">
                        <div>
                            <div role="radiogroup" aria-label="What happened?" className="flex flex-wrap gap-2">
                                {NOT_HELD_REASONS.map((r) => (
                                    <Choice key={r.value} active={reason === r.value} onClick={() => setReason(r.value)} error={!!errors.reason}>
                                        {r.label}
                                    </Choice>
                                ))}
                            </div>
                            {errors.reason && <p className="mt-1.5 text-xs text-red-600">{errors.reason}</p>}
                        </div>
                        <Field label="Note for the record" htmlFor="sa-note" required error={errors.note}>
                            <textarea
                                id="sa-note"
                                maxLength={200}
                                value={note}
                                onChange={(e) => setNote(e.target.value)}
                                placeholder="e.g. The venue's security did not have our team on their list."
                                className={cx(textareaClass, 'min-h-20', errors.note && 'border-red-500')}
                            />
                        </Field>
                    </div>
                </Part>
            )}

            {held === 'yes' && (
                <>
                    <Part title={<>Site assessment report *</>} id="sa-report">
                        {(reportFile || saved) && (
                            <div className="mb-2 flex min-w-0 items-center gap-3 rounded-lg border border-gold/40 bg-gold/5 px-3 py-2">
                                <FileText className="size-4 shrink-0 text-gold-dark" />
                                <span className="min-w-0 flex-1 truncate text-sm font-semibold text-ink">{reportFile ? reportFile.name : saved?.report.name}</span>
                                {reportFile && (
                                    <button type="button" onClick={() => setReportFile(null)} aria-label="Remove the selected report" className="rounded p-0.5 text-ink-soft hover:bg-black/5">
                                        <X className="size-4" />
                                    </button>
                                )}
                            </div>
                        )}
                        <input
                            ref={reportInput}
                            type="file"
                            accept=".pdf,.docx,application/pdf,application/vnd.openxmlformats-officedocument.wordprocessingml.document"
                            className="sr-only"
                            onChange={(e) => pickReport(e.target.files?.[0])}
                        />
                        <button
                            type="button"
                            onClick={() => reportInput.current?.click()}
                            className={cx(
                                'inline-flex w-full items-center justify-center gap-1.5 rounded-lg border border-dashed px-3 py-2.5 text-sm font-semibold text-ink hover:border-gold hover:bg-gold/5 sm:w-auto',
                                errors.report ? 'border-red-500' : 'border-black/20',
                            )}
                        >
                            <Upload className="size-4 text-gold-dark" />
                            {reportFile || saved ? 'Replace the report' : 'Attach the report'}
                        </button>
                        <p className={cx('mt-1.5 text-xs', errors.report ? 'text-red-600' : 'text-ink-soft')}>
                            {errors.report ?? `PDF or DOCX, up to ${REPORT_MAX_MB} MB.${saved && !reportFile ? ' The saved report is kept unless you replace it.' : ''}`}
                        </p>
                    </Part>

                    <Part title={`Venue photos (optional) · ${photoCount} of ${MAX_PHOTOS}`} id="sa-photos">
                        <div className="grid grid-cols-3 gap-2 sm:grid-cols-5 lg:grid-cols-6">
                            {keptPhotos.map((p) => (
                                <PhotoTile key={`saved-${p.id}`} name={p.name} src={p.url} onRemove={() => setKeptPhotos((list) => list.filter((x) => x.id !== p.id))} />
                            ))}
                            {newPhotos.map((p) => (
                                <PhotoTile key={p.key} name={p.file.name} src={p.preview} isNew onRemove={() => removeNewPhoto(p.key)} />
                            ))}
                            {photoCount < MAX_PHOTOS && (
                                <button
                                    type="button"
                                    onClick={() => photoInput.current?.click()}
                                    aria-label="Add photos"
                                    className="flex aspect-square flex-col items-center justify-center gap-1 rounded-lg border border-dashed border-black/20 text-xs font-semibold text-gold-dark hover:border-gold hover:bg-gold/5"
                                >
                                    <Plus className="size-5" /> Add
                                </button>
                            )}
                        </div>
                        <input
                            ref={photoInput}
                            type="file"
                            multiple
                            accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                            className="sr-only"
                            onChange={(e) => pickPhotos(e.target.files)}
                        />
                        <p className={cx('mt-1.5 text-xs', errors.photos ? 'text-red-600' : 'text-ink-soft')}>
                            {errors.photos ?? `JPG, PNG or WEBP, up to ${PHOTO_MAX_MB} MB each.`}
                        </p>
                    </Part>

                    <Part title="Notes for the designer (optional)">
                        <textarea
                            aria-label="Notes for the designer"
                            maxLength={2000}
                            value={findings}
                            onChange={(e) => setFindings(e.target.value)}
                            placeholder="e.g. Ceiling height 4 m; loading bay at the back; power outlets on the east wall only."
                            className={cx(textareaClass, 'min-h-20')}
                        />
                    </Part>
                </>
            )}

            {/* Stays in view while the form scrolls. */}
            <div className="sticky bottom-0 z-10 flex flex-col gap-3 border-t border-black/10 bg-[#fcfcfc]/95 px-4 py-3 backdrop-blur sm:flex-row sm:items-center sm:px-5">
                <p className="flex-1 text-sm text-ink-soft">
                    {held === 'no'
                        ? 'Closes this booking. The customer is emailed and books a new visit.'
                        : held === 'yes'
                          ? updating
                              ? 'Saves the changes for the customer and the Design Specialist.'
                              : 'Marks the visit as held and shows the report to the customer and the Design Specialist.'
                          : 'Answer the question above.'}
                </p>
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
                        {saving ? 'Saving…' : held === 'no' ? 'Close booking' : 'Save assessment'}
                    </button>
                </div>
            </div>
        </form>
    );
}

/** A square photo thumbnail with a remove button. */
export function PhotoTile({ name, src, isNew, onRemove }: { name: string; src: string; isNew?: boolean; onRemove: () => void }) {
    return (
        <div className="relative aspect-square overflow-hidden rounded-lg border border-black/10 bg-neutral-100" title={name}>
            {src ? (
                <img src={src} alt={name} loading="lazy" className="size-full object-cover" />
            ) : (
                <div className="flex size-full flex-col items-center justify-center gap-1 p-2 text-center">
                    <ImageIcon className="size-6 text-ink-soft" />
                    <span className="line-clamp-2 text-[10px] break-all text-ink-soft">{name}</span>
                </div>
            )}
            {isNew && <span className="absolute bottom-1 left-1 rounded bg-gold px-1.5 text-[10px] font-bold text-white">NEW</span>}
            <button type="button" onClick={onRemove} aria-label={`Remove ${name}`} className="absolute top-1 right-1 rounded-full bg-white/90 p-1 text-ink shadow hover:text-red-600">
                <X className="size-3.5" />
            </button>
        </div>
    );
}
