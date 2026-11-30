import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Check, ExternalLink, FileText, Undo2 } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { DangerButton, Field, GoldButton, Panel, Pill, cx, textareaClass } from '@/components/dashboard/ui';
import type { PillTone } from '@/components/dashboard/ui';
import { QuotationSummary } from '@/components/project-manager/quotation-editor';
import { Detail, Section, formatDate, formatDateTime } from '@/components/project-manager/request-details';
import type { OwnerProposal, OwnerProposalStatus } from '@/data/owner/design-proposals';
import OwnerLayout from '@/layouts/owner-layout';

/*
 * Owner · review one design proposal (leader, Nov 30: Project Manager → Owner → customer).
 * Decided with the user: the files and the PM's finalized quotation are read-only; the Owner
 * approves (remarks optional) or returns it for revision (remarks required). Returning sends it
 * back to the Design Specialist, who is emailed.
 */
const statusTone: Record<OwnerProposalStatus, PillTone> = {
    'Waiting for your review': 'yellow',
    Approved: 'green',
    'Returned for Revision': 'red',
    Closed: 'gray',
};

export default function DesignProposalShow({ proposal }: { proposal: OwnerProposal }) {
    const [remarks, setRemarks] = useState('');
    const [error, setError] = useState('');
    const [saving, setSaving] = useState(false);
    const url = `/owner/design-proposals/${proposal.projectId}`;

    const decide = (decision: 'approve' | 'return') => {
        if (decision === 'return' && !remarks.trim()) {
            setError('Revision remarks are required. Tell the Design Specialist what to change.');
            return;
        }
        setError('');
        router.patch(
            `${url}/${decision}`,
            { remarks: remarks.trim() || null },
            {
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
                onSuccess: () =>
                    toast.success(
                        decision === 'approve'
                            ? `${proposal.projectCode} approved. The customer can now review the design proposal.`
                            : `${proposal.projectCode} returned for revision. The Design Specialist was notified.`,
                    ),
                onError: (err) => setError(String(Object.values(err)[0] ?? 'The decision was not saved.')),
            },
        );
    };

        return (
        <OwnerLayout>
            <Head title={`${proposal.projectCode} · Design Proposal`} />
            <Link href="/owner/design-proposals" className="mb-4 inline-flex items-center gap-1 text-sm font-semibold text-gold-dark hover:underline">
                <ArrowLeft className="size-4" /> Back to Design Proposals
            </Link>

            <Panel className="grid gap-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-bold text-ink">
                            {proposal.projectCode} · {proposal.title}
                        </h1>
                        <p className="text-sm text-ink-soft">
                            Version {proposal.version} by {proposal.submittedBy}, submitted {formatDateTime(proposal.submittedAt)}
                        </p>
                    </div>
                    <Pill tone={statusTone[proposal.status]}>{proposal.status}</Pill>
                </div>

                <Section title="Project">
                    <div className="grid gap-3 sm:grid-cols-3">
                        <Detail label="Customer">{proposal.customer}</Detail>
                        <Detail label="Event date">{proposal.eventDate ? formatDate(proposal.eventDate) : '—'}</Detail>
                        <Detail label="Venue">{proposal.venue}</Detail>
                    </div>
                </Section>

                <Section title="Design Files">
                    {proposal.files.length === 0 && !proposal.externalLink ? (
                        <p className="text-sm text-ink-soft">No files were uploaded with this version.</p>
                    ) : (
                        <div className="grid gap-2">
                            {proposal.files.map((f) => (
                                <a
                                    key={f.url}
                                    href={f.url}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="flex items-center gap-3 rounded-lg border border-black/15 p-3 transition hover:border-gold hover:bg-gold/10"
                                >
                                    <FileText className="size-6 shrink-0 text-red-600" />
                                    <span className="min-w-0 flex-1 truncate text-sm font-semibold text-ink">{f.name}</span>
                                    <span className="text-xs text-ink-soft">{f.category}</span>
                                    <span className="flex items-center gap-1 text-xs font-semibold text-gold-dark">
                                        Open <ExternalLink className="size-3.5" />
                                    </span>
                                </a>
                            ))}
                            {proposal.externalLink && (
                                <a href={proposal.externalLink} target="_blank" rel="noreferrer" className="flex items-center gap-1 text-sm font-semibold text-gold-dark hover:underline">
                                    Open the shared files link <ExternalLink className="size-3.5" />
                                </a>
                            )}
                        </div>
                    )}
                </Section>

                <Section title="Finalized Quotation (by the Project Manager)">
                    <QuotationSummary quotation={proposal.quotation} />
                </Section>

                <div className="rounded-xl border border-green-300 bg-green-50 p-4 text-sm">
                    <p className="font-bold text-ink">
                        Approved by {proposal.pmReview.reviewedBy} on {formatDateTime(proposal.pmReview.reviewedAt)}
                    </p>
                    <p className="mt-1 text-ink-soft">{proposal.pmReview.remarks ? `Remarks: ${proposal.pmReview.remarks}` : 'No remarks.'}</p>
                </div>

                {proposal.ownerReview && (
                    <div className={cx('rounded-xl border p-4 text-sm', proposal.ownerReview.decision === 'approve' ? 'border-green-300 bg-green-50' : 'border-red-300 bg-red-50')}>
                        <p className="font-bold text-ink">
                            {proposal.ownerReview.decision === 'approve' ? 'You approved this version' : 'You returned this version for revision'} on{' '}
                            {formatDateTime(proposal.ownerReview.reviewedAt)}
                        </p>
                        <p className="mt-1 text-ink-soft">{proposal.ownerReview.remarks ? `Remarks: ${proposal.ownerReview.remarks}` : 'No remarks.'}</p>
                    </div>
                )}

                {proposal.status === 'Waiting for your review' && (
                    <Section title="Your Decision">
                        <Field label="Remarks (required when returning for revision)" htmlFor="owner-remarks" error={error}>
                            <textarea
                                id="owner-remarks"
                                maxLength={1000}
                                value={remarks}
                                onChange={(e) => {
                                    setRemarks(e.target.value);
                                    setError('');
                                }}
                                placeholder="e.g. Please use warmer lighting on the stage."
                                className={cx(textareaClass, error && 'border-red-500')}
                            />
                        </Field>
                        <div className="mt-3 flex flex-wrap justify-end gap-2">
                            <DangerButton onClick={() => decide('return')} disabled={saving}>
                                <Undo2 className="size-4" /> Return for Revision
                            </DangerButton>
                            <GoldButton onClick={() => decide('approve')} disabled={saving}>
                                <Check className="size-4" /> {saving ? 'Saving...' : 'Approve'}
                            </GoldButton>
                        </div>
                    </Section>
                )}
            </Panel>
        </OwnerLayout>
    );
}