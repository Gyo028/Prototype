import type { RequestDetail, RequestLayout } from '@/components/customer/project-types';
import type { AssignedProject } from '@/components/design-specialist/assigned-projects';

/* Design Specialist > one project (backlog #22 and #23). Shapes sent by DesignSpecialist\ProjectController. */

export type DesignState = AssignedProject['design'];

export type ProjectHeader = {
    id: number;
    code: string;
    title: string;
    customer: string;
    requestType: 'standard' | 'custom';
    startDate: string;
    endDate: string;
    startTime: string | null;
    endTime: string | null;
    venue: string;
    /** YYYY-MM-DD, or null until the Project Manager sets it. */
    deadline: string | null;
    statusName: string | null;
    design: DesignState;
};

export type ProposalFile = { id: number; name: string; category: '2d' | '3d' | 'other'; url: string; viewable: boolean };

/** section: 'logistics' for the costs the Project Manager added when finalizing; missing or 'decor' for design and decor. */
export type QuoteLine = { name: string; quantity: number; unit: string | null; unitPrice: number; section?: 'decor' | 'logistics' };

export type VersionStateKey = 'pm_review' | 'owner_review' | 'customer_review' | 'revision' | 'approved';

/** One row of the version history table. */
export type VersionRow = {
    id: number;
    version: number;
    submittedAt: string | null;
    total: number;
    state: { key: VersionStateKey; label: string };
};

/** One version in its pop-up (the optional prop versionDetail, asked for with ?version=N). */
export type VersionDetail = VersionRow & {
    submittedBy: string;
    reviews: { role: 'Project Manager' | 'Owner' | 'Customer'; name: string | null; approved: boolean; remarks: string | null; at: string | null }[];
    files: ProposalFile[];
    externalLink: string | null;
    /** The Design Specialist's note to the Project Manager (staff only). */
    notes: string | null;
    items: QuoteLine[];
    finalizedByPm: boolean;
};

/** "Copy from version N" / "Copy from the initial quotation" (a deferred prop: arrives right after the page). */
export type CopyFrom = { label: string; items: QuoteLine[] } | null;

export type ProposalPage = {
    /** True while it is the Design Specialist's turn (nothing submitted yet, or the newest version was returned). */
    canEdit: boolean;
    nextVersion: number;
    returned: { version: number; by: string; remarks: string | null; at: string | null } | null;
    draft: {
        id: number;
        savedAt: string | null;
        design2d: ProposalFile | null;
        design3d: ProposalFile | null;
        externalLink: string | null;
        notes: string | null;
        items: QuoteLine[];
    } | null;
    /** Submitted versions, newest first (the table; details load per version). */
    history: VersionRow[];
    upload: { maxMb: number; types2d: string[]; types3d: string[]; notesMax: number; units: string[] };
};

export type RequestDetailsData = { request: RequestDetail; layout: RequestLayout | null };

export type ConsultationData = {
    date: string;
    startTime: string;
    endTime: string;
    mode: 'online' | 'face_to_face' | null;
    place: string | null;
    summary: string | null;
    additionalNotes: string | null;
    decision: 'Proceed' | 'On hold' | 'Do not proceed' | null;
    ocularVisitRequired: boolean | null;
    recordedBy: string;
    recordedAt: string;
    notesFile: OutcomeFile | null;
} | null;

export type OutcomeFile = { id: number; name: string; url: string; viewable: boolean };

export type OcularVisitData = {
    required: boolean;
    /** Null until the Project Manager records the site assessment. */
    visit: {
        date: string;
        findings: string | null;
        report: OutcomeFile | null;
        photos: OutcomeFile[];
        attachments: OutcomeFile[];
        recordedBy: string;
        recordedAt: string | null;
    } | null;
    /** The booked visit's date, while it isn't recorded yet. */
    bookedFor?: string | null;
};
