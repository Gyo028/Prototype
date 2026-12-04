import { Head, Link } from '@inertiajs/react';
import { PageHeader, Panel } from '@/components/dashboard/ui';
import { formatDateTime, peso } from '@/components/project-manager/request-details';
import type { OwnerProposalRow } from '@/data/owner/design-proposals';
import OwnerLayout from '@/layouts/owner-layout';

/*
 * Owner · Design Proposals (leader, Nov 30: Project Manager → Owner → customer).
 * Decided with the user: a sidebar page listing the versions the Project Manager approved
 * that are waiting for the Owner, first come, first served. Clicking a row opens the review.
 */
export default function DesignProposals({ proposals }: { proposals: OwnerProposalRow[] }) {
    return (
        <OwnerLayout>
            <Head title="Design Proposals" />
            <PageHeader
                title="Design Proposals"
                description="Design proposals approved by the Project Manager and waiting for your review before the customer sees them."
            />
            <Panel>
                {proposals.length === 0 ? (
                    <p className="text-sm text-ink-soft">No design proposals are waiting for your review.</p>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full min-w-[640px] text-sm">
                            <thead className="text-xs text-ink-soft uppercase">
                                <tr>
                                    <th className="pb-2 text-left font-medium">Number</th>
                                    <th className="pb-2 text-left font-medium">Project Title</th>
                                    <th className="pb-2 text-left font-medium">Customer</th>
                                    <th className="pb-2 text-left font-medium">Version</th>
                                    <th className="pb-2 text-right font-medium">Quotation</th>
                                    <th className="pb-2 text-left font-medium">Approved by the PM</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-black/10">
                                {proposals.map((p) => (
                                    <tr key={p.projectId} className="hover:bg-gold/5">
                                        <td className="py-3">
                                            <Link href={`/owner/design-proposals/${p.projectId}`} className="font-semibold text-gold-dark hover:underline">
                                                {p.projectCode}
                                            </Link>
                                        </td>
                                        <td className="py-3 text-ink">{p.title}</td>
                                        <td className="py-3 text-ink">{p.customer}</td>
                                        <td className="py-3 text-ink">Version {p.version}</td>
                                        <td className="py-3 text-right text-ink">{peso(p.total)}</td>
                                        <td className="py-3 text-ink-soft">{p.pmApprovedAt ? formatDateTime(p.pmApprovedAt) : '—'}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </Panel>
        </OwnerLayout>
    );
}