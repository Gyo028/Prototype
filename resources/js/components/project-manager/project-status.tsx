import { Link, router } from '@inertiajs/react';
import { ArrowRight, Ban, CalendarClock, CheckCircle2, XCircle } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { toast } from 'sonner';
import { formatDate } from '@/components/customer/project-types';
import { DangerButton, Field, OutlineButton, Panel, cx, textareaClass } from '@/components/dashboard/ui';
import type { PillTone } from '@/components/dashboard/ui';
import { BILLING_URL, BillStatePill, billLine, peso } from '@/components/project-manager/billing/billing-parts';
import type { BillCardData } from '@/components/project-manager/billing/billing-parts';
import { PROJECTS_URL } from '@/components/project-manager/steps/step-ui';
import type { StepProps } from '@/components/project-manager/steps/step-ui';
import type { ExecutionStatus, SetUpHead, StatusUpdate } from '@/data/project-manager/execution';
import { executionStatus, isNotProceeding } from '@/data/project-manager/projects';
import type { Project, ProjectStatus } from '@/data/project-manager/projects';

/*
 * The project's status.
 *  - The status follows the steps (Consultation, Ocular Visit, ... Installation) by itself;
 *    marking installation done completes the project.
 *  - Cancel Project (top of the project page) is open from after the consultation until the
 *    end of the event day. Cancelling needs remarks and emails both Heads and the customer.
 *  - The Completed step is a read-only summary of how the project closed.
 */

/** Colour of each project status, used by the Projects list, the project page and the Owner. */
export const projectStatusTone: Record<ProjectStatus, PillTone> = {
    Consultation: 'gray',
    'Ocular Visit': 'blue',
    Proposal: 'purple',
    Contract: 'cream',
    Fabrication: 'yellow',
    Installation: 'yellow',
    Completed: 'green',
    Cancelled: 'red',
};

type StatusErrors = { status?: string; remarks?: string };

type SaveArgs = StepProps & {
    setUpHeads: SetUpHead[];
    status: ExecutionStatus;
    remarks: string;
    onDone: () => void;
    setSaving: (saving: boolean) => void;
    setErrors: (errors: StatusErrors) => void;
};

/** Saves the cancellation (the Cancel Project form). */
function saveStatus({ project, usingSample, managerName, onSaved, setUpHeads, status, remarks, onDone, setSaving, setErrors }: SaveArgs) {
    // A cancellation is emailed to both Heads.
    const heads = (['fabrication', 'installation'] as const)
        .map((k) => project.execution?.[k]?.headId)
        .map((id) => setUpHeads.find((h) => h.id === id))
        .filter((h): h is SetUpHead => h !== undefined);
    const reachable = heads.filter((h) => h.email);
    const unreachable = heads.filter((h) => !h.email);

    const finish = () => {
        if (status === 'Cancelled') {
            toast.success(
                reachable.length
                    ? `Project cancelled. A cancellation notice was emailed to ${reachable.map((h) => h.name).join(' and ')}, and the customer was notified.`
                    : 'Project cancelled. The customer was notified. No Team Leaders were assigned yet.',
            );
            if (unreachable.length)
                toast.warning(`The cancellation notice could not be sent to ${unreachable.map((h) => h.name).join(' and ')}: no email on record.`);
        } else toast.success('Project marked as Completed. The customer was notified of the completion.');
        onDone();
    };

    if (usingSample) {
        const update: StatusUpdate = { status, remarks: remarks || null, updatedBy: managerName, updatedAt: new Date().toISOString() };
        onSaved({ ...project, statusUpdates: [...project.statusUpdates, update] });
        finish();
        return;
    }

    router.patch(
        `${PROJECTS_URL}/${project.id}/status`,
        { status, remarks: remarks || null },
        {
            preserveScroll: true,
            onStart: () => setSaving(true),
            onFinish: () => setSaving(false),
            onSuccess: finish,
            onError: (err) => setErrors(err),
        },
    );
}

/* ---------- Cancel Project (any step) ---------- */

type CancelProps = StepProps & { setUpHeads: SetUpHead[]; onClose: () => void };

/** The form under the project header when the Project Manager clicks "Cancel Project". */
export function CancelProjectForm({ onClose, ...props }: CancelProps) {
    const [remarks, setRemarks] = useState('');
    const [errors, setErrors] = useState<StatusErrors>({});
    const [saving, setSaving] = useState(false);

    const submit = () => {
        const text = remarks.trim();
        if (!text) {
            setErrors({ remarks: 'Remarks are required when the project is cancelled.' });
            return;
        }
        saveStatus({ ...props, status: 'Cancelled', remarks: text, onDone: onClose, setSaving, setErrors });
    };

    return (
        <Panel className="mb-5 border border-red-300">
            <form
                noValidate
                className="grid gap-4"
                onSubmit={(e) => {
                    e.preventDefault();
                    submit();
                }}
            >
                <div>
                    <h2 className="text-lg font-bold text-ink">Cancel this project?</h2>
                    <p className="text-sm text-ink-soft">
                        The remaining steps will be closed. A cancellation notice is emailed to the Team Leaders and the customer is notified.
                    </p>
                    <p className="mt-1 text-sm text-ink-soft">Any refund follows the Cancellation clause of the contract the customer signed.</p>
                </div>
                <Field label="Remarks" htmlFor="cancel-remarks" required error={errors.remarks}>
                    <textarea
                        id="cancel-remarks"
                        autoFocus
                        value={remarks}
                        onChange={(e) => {
                            setRemarks(e.target.value);
                            if (errors.remarks) setErrors({});
                        }}
                        placeholder="e.g. The customer cancelled the event due to a family emergency."
                        className={cx(textareaClass, errors.remarks && 'border-red-500')}
                    />
                </Field>
                {errors.remarks && (
                    <p role="alert" className="text-sm font-semibold text-red-700">
                        The project was not cancelled.
                    </p>
                )}
                <div className="flex flex-wrap justify-end gap-2">
                    <OutlineButton onClick={onClose} disabled={saving}>
                        Keep Project
                    </OutlineButton>
                    <DangerButton type="submit" disabled={saving}>
                        <Ban className="size-4" /> {saving ? 'Cancelling...' : 'Confirm Cancellation'}
                    </DangerButton>
                </div>
            </form>
        </Panel>
    );
}

/* ---------- Step 7 · Completed ---------- */

/** The final bill once the project is completed, while it is still to be paid (for the header). */
export function unpaidFinalBill(project: Project): BillCardData | null {
    if (project.statusName !== 'Completed') return null;
    const bill = project.billCards?.find((b) => b.kind === 'final_bill');
    return bill && bill.state !== 'paid' ? bill : null;
}

/*
 * A read-only summary of how the project closed. The stages' dates, Heads and photos are on
 * the Fabrication and Installation steps, so they aren't repeated here.
 *  - Completed: when installation was marked done, by whom, and their note.
 *  - Cancelled: when, by whom, the remarks and the refund rule.
 *  - Payments: the contract price and every bill with where it stands.
 *  - The event's latest move, when it was moved.
 */
export default function CompletedStep({ project }: StepProps) {
    const notProceeding = isNotProceeding(project);
    const cancelled = !notProceeding && (project.statusName === 'Cancelled' || executionStatus(project) === 'Cancelled');
    const completed = !cancelled && !notProceeding && (project.statusName === 'Completed' || executionStatus(project) === 'Completed');
    const done = project.execution?.installation?.completion ?? null;
    const update = project.statusUpdates.at(-1);
    const bills = project.billCards ?? [];

    return (
        <div className="grid gap-5">
            {completed ? (
                <Closing tone="green" icon={<CheckCircle2 className="size-6 text-green-700" />} title={`Completed ${formatDate((done?.at ?? update?.updatedAt ?? '').slice(0, 10))}`}>
                    Installation marked done by {done?.by ?? update?.updatedBy ?? 'the Project Manager'}
                    {done?.note ? ` · “${done.note}”` : ''}
                </Closing>
            ) : cancelled ? (
                <Closing tone="red" icon={<XCircle className="size-6 text-red-600" />} title={`Cancelled ${update ? formatDate(update.updatedAt.slice(0, 10)) : ''}`}>
                    {update ? `By ${update.updatedBy}` : 'Cancelled'}
                    {update?.remarks ? ` · “${update.remarks}”` : ''}
                    <span className="mt-1 block">Any refund follows the Cancellation clause of the contract the customer signed.</span>
                </Closing>
            ) : notProceeding ? (
                <Closing tone="red" icon={<XCircle className="size-6 text-red-600" />} title="Did not proceed">
                    {project.consultation?.decisionReason ?? 'The customer did not proceed after the consultation.'}
                </Closing>
            ) : (
                <p className="rounded-xl border border-black/10 p-4 text-sm text-ink-soft">The project completes when installation is marked done.</p>
            )}

            {(project.contract || bills.length > 0) && (
                <section className="overflow-hidden rounded-xl border border-black/10">
                    <div className="flex items-center justify-between gap-3 bg-black/[0.03] px-4 py-2.5">
                        <h3 className="text-sm font-bold text-ink">Payments</h3>
                        <Link href={`${BILLING_URL}/projects/${project.id}`} className="inline-flex items-center gap-1 text-sm font-bold text-gold-dark hover:underline">
                            Billing &amp; Payments <ArrowRight className="size-4" />
                        </Link>
                    </div>
                    {project.contract && (
                        <div className="flex items-center justify-between gap-3 border-t border-black/10 px-4 py-2.5 text-sm">
                            <span className="text-ink">Contract price</span>
                            <span className="font-bold text-ink">{peso(project.contract.amount)}</span>
                        </div>
                    )}
                    {bills.map((b) => (
                        <Link
                            key={b.id}
                            href={b.url}
                            className={cx(
                                'flex flex-col gap-1 border-t border-black/10 px-4 py-2.5 text-sm transition sm:flex-row sm:items-center sm:justify-between sm:gap-3',
                                b.state === 'overdue' ? 'bg-red-50 hover:bg-red-100/70' : b.state === 'paid' ? 'hover:bg-black/[0.02]' : 'bg-gold/10 hover:bg-gold/15',
                            )}
                        >
                            <span className="min-w-0">
                                <span className="text-ink">{b.title}</span>
                                <span className="block text-xs text-ink-soft">{billLine(b)}</span>
                            </span>
                            <span className="flex items-center gap-2">
                                <span className="font-bold text-ink">{peso(b.amount)}</span>
                                <BillStatePill state={b.state} />
                            </span>
                        </Link>
                    ))}
                </section>
            )}

            {project.eventMove && (
                <p className="flex items-start gap-2 text-sm text-ink-soft">
                    <CalendarClock className="mt-0.5 size-4 shrink-0" />
                    <span>
                        Event moved from {project.eventMove.from} to {project.eventMove.to}: {project.eventMove.reason}
                    </span>
                </p>
            )}
        </div>
    );
}

function Closing({ tone, icon, title, children }: { tone: 'green' | 'red'; icon: ReactNode; title: string; children: ReactNode }) {
    return (
        <div className={cx('flex items-start gap-3 rounded-xl border p-4', tone === 'green' ? 'border-green-200 bg-green-50' : 'border-red-200 bg-red-50')}>
            {icon}
            <div className="min-w-0">
                <p className="font-bold text-ink">{title}</p>
                <p className="text-sm break-words text-ink-soft">{children}</p>
            </div>
        </div>
    );
}
