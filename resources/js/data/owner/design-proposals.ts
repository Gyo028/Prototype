/*
 * Owner review of the design proposal (leader, Nov 30: Project Manager → Owner → customer).
 * The shapes the Owner pages receive from Owner\DesignProposalController.
 */
import type { Quotation } from '@/data/project-manager/projects';

/** One row on the Design Proposals page: a version waiting for the Owner. */
export type OwnerProposalRow = {
    projectId: number;
    projectCode: string;
    title: string; // the event type (or a custom request's title)
    customer: string;
    version: number;
    total: number; // the PM's finalized quotation total, in pesos
    pmApprovedAt: string | null; // ISO date-time
};

export type OwnerProposalStatus = 'Waiting for your review' | 'Approved' | 'Returned for Revision' | 'Closed';

/** The review page of a project's newest version. */
export type OwnerProposal = {
    projectId: number;
    projectCode: string;
    title: string;
    customer: string;
    eventDate: string | null; // 'YYYY-MM-DD'
    venue: string;
    version: number;
    status: OwnerProposalStatus;
    submittedBy: string; // the Design Specialist
    submittedAt: string; // ISO date-time
    files: { name: string; url: string; category: string }[];
    externalLink: string | null;
    quotation: Quotation; // read-only: finalized by the Project Manager
    pmReview: { remarks: string | null; reviewedBy: string; reviewedAt: string };
    ownerReview: { decision: 'approve' | 'return'; remarks: string | null; reviewedAt: string } | null;
};