/*
 * Projects: types, wizard step rules and sample data.
 *
 * An approved service request becomes a project. Its planning follows the
 * "Plan Project" use case, one step at a time:
 *
 *   1. Consultation
 *   2. Reservation Fee  needs: the customer's reservation fee payment
 *   3. Site Assessment  needs: ocular visit booked by the customer
 *   4. Design Assignment
 *   5. Design Proposal
 *   6. Contract  needs: the customer's signed contract
 *   7. Payments  the final bill (issued when the customer signs the contract) and any additional charges
 *
 * A step stays locked until the step before it is complete.
 * The SAMPLE_PROJECTS list is only used while the backend is not ready yet.
 */

import type { VersionRow } from '@/components/design-specialist/types';
import type { BillCardData } from '@/components/project-manager/billing/billing-parts';
import { billingStatus, samplePayment, verified } from '@/data/project-manager/payments';
import type { Billing, BillingDispute, Payment } from '@/data/project-manager/payments';
import type { ExecutionSchedule, ExecutionStatus, StatusUpdate } from '@/data/project-manager/execution';
import type { ProjectRequest } from '@/data/project-manager/project-requests';

/* ---------- site assessment ---------- */

export const REPORT_EXTENSIONS = ['pdf', 'docx'] as const;
export const REPORT_MAX_MB = 10;
export const PHOTO_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp'] as const;
export const PHOTO_MAX_MB = 5;

export type StoredFile = {
    name: string;
    url: string; // served through the app (private Supabase Storage); '' in the sample data
};

export type SitePhoto = StoredFile & { id: number };

export type SiteAssessment = {
    assessedOn: string; // 'YYYY-MM-DD', the visit's date
    startTime?: string; // backend only: 'HH:mm'
    endTime?: string; // backend only
    ownership?: 'own_property' | 'third_party' | null; // backend only
    findings: string | null;
    report: StoredFile & { type: 'pdf' | 'docx' };
    photos: SitePhoto[];
    recordedBy: string;
    recordedAt: string; // ISO date-time
};

/** One site access document slot of the booked visit; file is null until the customer uploads it. */
export type BookingDocument = {
    type: 'authorization_letter' | 'venue_permit';
    label: string;
    /** Asked for by our team and not sent yet: the reason (else null). */
    requested: string | null;
    file: {
        id: number;
        name: string;
        url: string;
        isImage: boolean;
        status: 'submitted' | 'approved' | 'rejected';
        remarks: string | null;
        uploadedAt: string | null;
    } | null;
};

/** The booked ocular visit that is not held yet (backend only). */
export type OcularBooking = {
    date: string; // 'YYYY-MM-DD'
    startTime: string; // 'HH:mm'
    endTime: string;
    ownership: 'own_property' | 'third_party' | null;
    status: 'pending' | 'tentative' | 'confirmed';
    venue: string;
    recordFrom: string; // ISO date-time: the outcome can be recorded from the end time
    recordEarly: boolean; // demo mode: recording is open before the start time
    documents: BookingDocument[]; // third-party venues only
};

/** A file the customer uploaded so the team may visit a third-party venue (backend only). */
export type SiteAccessDocument = {
    id: number;
    type: string; // 'Authorization letter' | 'Venue permit'
    name: string;
    url: string;
    status: 'Submitted' | 'Approved' | 'Rejected';
    remarks: string | null; // the reason, when rejected
    uploadedAt: string | null; // ISO date-time
};
/* ---------- design assignment ---------- */

export type DesignSpecialist = {
    id: number;
    name: string;
    activeProjects: number; // how many projects they are currently designing
    nextDeadline?: string | null; // backend only: their soonest proposal deadline, 'YYYY-MM-DD'
    overdue?: number; // backend only: how many of their deadlines have passed
};

/** Where the proposal deadline stands while the designer owes a version (backend only). */
export type DeadlineState = {
    date: string | null; // 'YYYY-MM-DD'
    daysLeft: number | null;
    overdue: boolean;
    tight: boolean; // fewer than 10 days between the deadline and the event
    missing: boolean; // no time was left for an automatic one: the Project Manager sets it
};

export type Assignment = {
    specialistId: number;
    specialistName: string;
    notes?: string | null; // sample data only
    assignedBy: string;
    assignedAt: string; // ISO date-time
    deadline?: DeadlineState | null; // backend only; null when nobody owes a version
};

/** The deadline calendar of one designer (optional prop deadlineCalendar). */
export type DeadlineCalendar = {
    busy: Record<string, string[]>; // their other deadlines: date → project codes
    holidays: Record<string, string>;
    earliest: string;
    revisionEarliest: string;
    latest: string; // the day before the event
};

/* ---------- design proposal and quotation ---------- */

/**
 * The two parts of the quotation: the Design Specialist's design and decor lines, and the
 * logistics and venue costs the Project Manager adds when finalizing (ingress/egress fee,
 * setup crew, trucking, overtime). A line without a section is design and decor.
 */
export type QuotationSection = 'decor' | 'logistics';

export const QUOTATION_SECTIONS: { key: QuotationSection; label: string }[] = [
    { key: 'decor', label: 'Design and decor' },
    { key: 'logistics', label: 'Logistics and venue' },
];

/** One line of the project quotation. */
export type QuotationItem = {
    id: string;
    section?: QuotationSection; // missing = 'decor'
    description: string;
    quantity: number;
    unit?: string | null; // e.g. pc, set, lot, hour, pax, trip
    unitPrice: number; // pesos
};

export const sectionOf = (item: { section?: string | null }): QuotationSection => (item.section === 'logistics' ? 'logistics' : 'decor');

/** The lines of one section, in order. */
export const sectionItems = <T extends { section?: string | null }>(items: T[], section: QuotationSection) => items.filter((i) => sectionOf(i) === section);

export type Quotation = {
    items: QuotationItem[];
    discount: number; // pesos taken off the subtotal
};

export const quotationSubtotal = (q: Quotation) => q.items.reduce((sum, item) => sum + item.quantity * item.unitPrice, 0);
export const quotationTotal = (q: Quotation) => Math.max(0, quotationSubtotal(q) - q.discount);

/**
 * Submitted             = waiting for the Project Manager's review
 * Returned for Revision = sent back to the Design Specialist with remarks
 * Awaiting Customer     = approved by the Project Manager, quotation finalized, waiting for the customer
 * Approved              = approved by the customer too (the contract comes next)
 */
export type ProposalStatus = 'Submitted' | 'Returned for Revision' | 'Awaiting Owner' | 'Awaiting Customer' | 'Approved';

export type DesignProposal = {
    version: number; // 2 or more = re-submitted after a revision
    status: ProposalStatus;
    submittedBy: string; // the Design Specialist
    submittedAt: string; // ISO date-time
    notes: string; // the designer's explanation of the proposal
    layoutSnapshotUrl?: string | null; // sample data only
    file?: StoredFile | null; // sample data only
    quotation: Quotation | null; // finalized by the Project Manager when approving
    files?: (StoredFile & { category: string })[]; // backend only: the designer's files (2D design, 3D visualization, other)
    externalLink?: string | null; // backend only: e.g. a shared folder with large 3D files
    quotationPdfUrl?: string | null; // backend only: the finalized quotation PDF, once the PM approved
    history?: VersionRow[]; // backend only: every submitted version, newest first; one opens in a pop-up
    estimate?: { kind: 'initial' | 'budget'; amount: number | null; min: number | null; max: number | null }; // backend only
    previousReturn?: { version: number; by: string; remarks: string | null; at: string } | null; // backend only
    suggestedDeadline?: string | null; // backend only: the next version's deadline the Return pop-up starts with
    review: {
        decision: 'approve' | 'return';
        remarks: string | null; // required when returned for revision
        reviewedBy: string;
        reviewedAt: string; // ISO date-time
    } | null;
};

/* ---------- contract ---------- */

export type ContractStatus = 'issued' | 'signed' | 'verified' | 'rejected' | 'replaced';

/** One version of the contract. */
export type ContractVersion = {
    id: number;
    code: string; // e.g. "CON-S-26-0012"
    version: number;
    status: ContractStatus; // replaced = an unsigned version superseded by a corrected one
    issuedAt: string; // ISO date-time
    file: StoredFile; // the generated, unsigned contract
    signedFile: (StoredFile & { extension: string | null }) | null; // the customer's signed copy
    executedFile: StoredFile | null; // fully signed (customer and Owner), once verified
    signedAt: string | null;
    signMethod: 'electronic' | 'upload' | null;
    signerName: string | null;
    reviewedBy: string | null;
    reviewedAt: string | null;
    rejectionReason: string | null;
    replacedReason: string | null;
    correction: { note: string; requestedAt: string } | null; // what the customer reported as wrong before signing
};

/** The newest version, with what the Project Manager needs around it. */
export type ContractSubmission = ContractVersion & {
    amount: number; // the contract price (the approved quotation)
    finalBill: { amount: number; dueDate: string } | null; // issued when the customer signs
    canEdit: boolean; // the event details can be corrected until the customer signs
    details: { venue: string; guests: number | null; startTime: string | null; endTime: string | null };
    history: ContractVersion[]; // earlier versions, newest first
};

/* ---------- the project ---------- */

/** How the booked consultation is held (sent by the backend only). */
export type ConsultationMeeting = {
    mode: 'Online' | 'Face to face';
    place: string | null; // face to face: where it is held
    link: string | null; // online: the meeting link the Project Manager sent
    sentAt: string | null; // ISO date-time: when the link was last emailed
};

/** The booked consultation (sent by the backend only). */
export type ConsultationBooking = {
    date: string; // 'YYYY-MM-DD'
    startTime: string; // 'HH:mm'
    endTime: string; // 'HH:mm'
    mode: 'online' | 'face_to_face' | null;
    place: string | null;
    link: string | null;
    linkSentAt: string | null; // ISO date-time: when the meeting link was last emailed
    recordFrom: string; // ISO date-time: the outcome can be recorded from the end time
    recordEarly: boolean; // demo mode: recording is open before the start time
};

/** An earlier consultation booking that was closed (sent by the backend only). */
/** The event moved to a later date (for causes beyond either party's control), with the reason. */
export type EventMove = { from: string; to: string; reason: string; at: string };

/**
 * Other events per day, for the Move event date picker (EventDates::calendar): standard events
 * (`days`, which fill a day), custom projects' target days (`customDays`, shown only), and
 * whether full days block this project (`blocks`: false for a custom project).
 */
export type EventCalendar = {
    perDay: number;
    earliest: string;
    latest: string;
    days: Record<string, number>;
    customDays?: Record<string, number>;
    blocks?: boolean;
};

export type ClosedBooking = { id: number; date: string; startTime: string; remarks: string | null };

/** An approved service request plus everything recorded while planning it. */
/** What the team does at the venue: custom projects choose it with the installation; standard events set up and pull out. */
export type SiteScope = 'setup_pullout' | 'setup_only' | 'delivery';

export type Project = ProjectRequest & {
    siteScope?: SiteScope; // sent by the backend
    reservationFee: { amount: number; paid: boolean }; // billed after the consultation, verified in step 2
    ocularVisitAt: string | null; // 'YYYY-MM-DDTHH:mm', booked by the customer
    siteAssessment: SiteAssessment | null;
    assignment: Assignment | null;
    designProposal: DesignProposal | null;
    contract: ContractSubmission | null;
    billings: Billing[]; // issued to the customer after the contract (down payment, final payment, additional charges)
    payments: Payment[]; // every payment the customer submitted, for the reservation fee and the billings
    disputes: BillingDispute[]; // billing disputes raised by the customer
    execution: ExecutionSchedule | null; // fabrication and installation schedule
    statusUpdates: StatusUpdate[]; // project status history, oldest first
    
    /* Sent by the backend only (left out in the sample data). */
    requestCode?: string; // the service request's number, e.g. "REQ-S-26-0011" (the project's own is `code`, e.g. "PRJ-S-26-0004")
    statusName?: ProjectStatus; // the status saved in the database
    stage?: StepKey | null; // the step the database says the project is on; null when completed or cancelled
    onHold?: boolean; // the customer is still deciding after the consultation
    eventMove?: EventMove | null; // the latest move of the event to a later date
    canChangeEvent?: boolean; // Move event date and Cancel Project: after the consultation until the end of the event day
    consultationAt?: string | null; // 'YYYY-MM-DDTHH:mm', the consultation the customer booked; null when none is booked
    consultationNote?: string | null; // why the last booking was closed (rescheduled / did not attend)
    consultationMeeting?: ConsultationMeeting | null; // how the booked consultation is held
    consultationBooking?: ConsultationBooking | null;
    consultationHistory?: ClosedBooking[]; // newest first
    requestId?: number; // the service request's id, for its page
    billCards?: BillCardData[]; // every bill, linking to its page in Billing & Payments
    ocularBooking?: OcularBooking | null;
    ocularHistory?: ClosedBooking[]; // earlier ocular visit bookings that were closed, newest first
    ocularVisitStatus?: 'pending' | 'tentative' | 'confirmed' | 'completed' | null; // pending = waiting for the site access documents
    siteAccessDocuments?: SiteAccessDocument[]; // third-party venues only: authorization letter + venue permit
};

/* ---------- wizard steps ---------- */

/**
 * The pieces of planning work. Each wizard step groups one or more of them:
 *   Ocular Visit = Reservation Fee + Site Assessment
 *   Proposal     = Design Specialist + Proposal
 *   Contract     = Contract + Payments
 */
export type PartKey =
    | 'consultation'
    | 'reservationFee'
    | 'siteAssessment'
    | 'designAssignment'
    | 'designProposal'
    | 'contract'
    | 'payments'
    | 'fabrication'
    | 'installation'
    | 'completed';

export const STEPS = [
    { key: 'consultation', title: 'Consultation', parts: ['consultation'] },
    { key: 'ocularVisit', title: 'Ocular Visit', parts: ['reservationFee', 'siteAssessment'] },
    { key: 'design', title: 'Proposal', parts: ['designAssignment', 'designProposal'] },
    { key: 'contract', title: 'Contract', parts: ['contract', 'payments'] },
    { key: 'fabrication', title: 'Fabrication', parts: ['fabrication'] },
    { key: 'installation', title: 'Installation', parts: ['installation'] },
    { key: 'completed', title: 'Completed', parts: ['completed'] },
] as const satisfies readonly { key: string; title: string; parts: readonly PartKey[] }[];

export type StepKey = (typeof STEPS)[number]['key'];

/**
 * done     = completed
 * skipped  = not needed for this project and counts as completed
 * current  = the Project Manager can work on it now
 * waiting  = open, but waiting for the customer or the Design Specialist first
 * locked   = the step before it is not complete yet
 * closed   = the project is cancelled or will not proceed
 */
export type StepState = 'done' | 'skipped' | 'current' | 'waiting' | 'locked' | 'closed';

const peso = (n: number) => `₱${n.toLocaleString('en-PH')}`;

export const isNotProceeding = (p: Project) => p.consultation?.decision === 'Do not proceed';

/** The last status the Project Manager set (Completed or Cancelled), or null. */
export const executionStatus = (p: Project): ExecutionStatus | null => p.statusUpdates.at(-1)?.status ?? null;

export const isCancelled = (p: Project) => executionStatus(p) === 'Cancelled' || (p.statusName === 'Cancelled' && !isNotProceeding(p));

const ocularRequired = (p: Project) => p.consultation?.ocularVisit.required ?? true;

/** Whether one piece of the planning work is finished. */
export function isStepComplete(p: Project, key: PartKey): boolean {
    switch (key) {
        case 'consultation':
            return p.consultation !== null && p.consultation.decision !== 'On hold'; // On hold: the customer is still deciding
        case 'reservationFee':
            return p.reservationFee.paid;
        case 'siteAssessment':
            return !ocularRequired(p) || p.siteAssessment !== null;
        case 'designAssignment':
            return p.assignment !== null;
        case 'designProposal':
            return p.designProposal?.status === 'Approved';
        case 'contract':
            return p.contract?.status === 'verified';
        case 'payments':
            return p.billings.length > 0 && p.billings.every((b) => billingStatus(b, p.payments) === 'Paid');
        case 'fabrication':
            return Boolean(p.execution?.fabrication?.completion);
        case 'installation':
            return Boolean(p.execution?.installation?.completion);
        case 'completed':
            return executionStatus(p) === 'Completed';
    }
}

/** The browser's current date and time as 'YYYY-MM-DDTHH:mm' (to compare with booked times). */
const localNow = () => {
    const d = new Date();
    return new Date(d.getTime() - d.getTimezoneOffset() * 60000).toISOString().slice(0, 16);
};
/** Why an open piece of work cannot be done yet, or null when the Project Manager can act. */
export function waitingReason(p: Project, key: PartKey): string | null {
    switch (key) {
        case 'consultation':
            if (p.consultation?.decision === 'On hold') return 'The customer is still deciding whether to proceed (on hold).';
            // consultationAt is only sent by the backend; the sample data leaves it out.
            if (!p.consultation && p.consultationAt === null) return 'Waiting for the customer to book the consultation.';
            return null;
        case 'reservationFee': {
            const pending = p.payments.some((x) => x.type === 'Reservation Fee' && x.status === 'For Verification');
                        // A reservation fee dispute needs the Project Manager.
            if (p.disputes.some((d) => d.billingType === 'Reservation Fee' && d.status !== 'Resolved')) return null;
            if (!pending) return `Waiting for the customer to pay the reservation fee (${peso(p.reservationFee.amount)}) and upload the receipt.`;
            return null;
        }
        case 'siteAssessment':
            if (!p.ocularVisitAt) return 'Waiting for the customer to book the ocular visit.';
            // Backend only: a third-party venue's visit waits for its site access documents.
            if (p.ocularVisitStatus === 'pending' && !p.siteAccessDocuments?.some((d) => d.status === 'Submitted'))
                return 'Waiting for the customer to upload the site access documents (authorization letter and venue permit).';
            if (p.ocularVisitStatus && p.ocularVisitStatus !== 'pending' && p.ocularVisitStatus !== 'completed' && p.ocularVisitAt > localNow())
                return 'Waiting for the ocular visit. Record the site assessment after the visit.';
            return null;
        case 'designProposal': {
            const designer = p.assignment?.specialistName ?? 'the Design Specialist';
            if (!p.designProposal) return `Waiting for ${designer} to submit the design proposal.`;
            if (p.designProposal.status === 'Returned for Revision') return `Waiting for ${designer} to revise and re-submit the design proposal.`;
            if (p.designProposal.status === 'Awaiting Owner') return 'Waiting for the Owner to review the design proposal.';
            if (p.designProposal.status === 'Awaiting Customer') return 'Waiting for the customer to approve the design proposal and quotation.';
            return null;
        }
        case 'contract':
            if (!p.contract) return 'Waiting for the contract to be issued.';
            if (p.contract.status !== 'issued' || p.contract.correction) return null; // signed, or a correction to make
            return p.contract.history[0]?.status === 'rejected'
                ? 'Waiting for the customer to sign the contract again.'
                : 'Waiting for the customer to sign the contract.';
        case 'payments': {
            if (p.billings.length === 0) return 'Waiting for the billing to be issued to the customer.';
            if (p.payments.some((x) => x.billingId !== null && x.status === 'For Verification')) return null;
            if (p.disputes.some((d) => d.billingType !== 'Reservation Fee' && d.status !== 'Resolved')) return null; // a billing dispute needs the Project Manager
            const unpaid = p.billings.filter((b) => billingStatus(b, p.payments) === 'Unpaid');
            if (unpaid.length === 0) return null;
            return `Waiting for the customer to pay: ${unpaid.map((b) => `${b.type} (${peso(b.amount)})`).join(', ')}.`;
        }
        default:
            return null;
    }
}

const partsOf = (key: StepKey): readonly PartKey[] => STEPS.find((s) => s.key === key)?.parts ?? [];

/**
 * Whether a whole wizard step is finished. The Contract step is finished once the
 * contract is verified; the final bill is due by the event day.
 */
export function isWizardStepComplete(p: Project, key: StepKey): boolean {
    // Real data: the steps before the one the database says the project is on are done,
    // even when their details are not connected to the page yet.
    if (p.statusName === 'Completed') return true;
    if (p.stage) {
        const index = STEPS.findIndex((s) => s.key === key);
        const stageIndex = STEPS.findIndex((s) => s.key === p.stage);
        if (index < stageIndex) return true;
        if (index > stageIndex) return false;
    }
    // Fabrication starts once the contract is verified; the final bill is tracked separately.
    if (key === 'contract') return isStepComplete(p, 'contract');
    return partsOf(key).every((part) => isStepComplete(p, part));
}

/** The waiting reason of the first unfinished piece of a step. */
function stepWaitingReason(p: Project, key: StepKey): string | null {
    const part = partsOf(key).find((x) => !isStepComplete(p, x));
    return part ? waitingReason(p, part) : null;
}

/** The state of every step, in order. A step unlocks only when the one before it is complete. */
export function stepStates(p: Project): Record<StepKey, StepState> {
    const states = {} as Record<StepKey, StepState>;
    let previousComplete = true;

    STEPS.forEach(({ key }, index) => {
        const complete = isWizardStepComplete(p, key);

        if (isNotProceeding(p) && index > 0) states[key] = 'closed';
        else if (isCancelled(p) && !complete) states[key] = 'closed'; // a cancelled project stops here
        // Installation can be scheduled as soon as fabrication has a due date.
        else if (!previousComplete && !(key === 'installation' && p.execution?.fabrication)) states[key] = 'locked';
        else if (complete) states[key] = 'done';
        else states[key] = stepWaitingReason(p, key) ? 'waiting' : 'current';

        previousComplete = complete;
    });

    return states;
}

/** The first step that is not finished yet, or null when the project is completed, cancelled or not proceeding. */
export function activeStep(p: Project): StepKey | null {
    if (isNotProceeding(p) || isCancelled(p)) return null;
    return STEPS.find(({ key }) => !isWizardStepComplete(p, key))?.key ?? null;
}

/**
 * The project status shown on the lists = the step the project is in,
 * plus Completed and Cancelled. "Do not proceed" after the consultation counts as Cancelled.
 */
export type ProjectStatus = (typeof STEPS)[number]['title'] | 'Cancelled';

export const PROJECT_STATUSES: ProjectStatus[] = [...STEPS.map((s) => s.title), 'Cancelled'];

export function projectStatus(p: Project): ProjectStatus {
    if (p.statusName) return p.statusName; // real data: the status saved in the database
    if (isNotProceeding(p) || isCancelled(p)) return 'Cancelled';
    const key = activeStep(p);
    if (key === null) return 'Completed';
    // Installation is done but the Project Manager has not marked the project as Completed yet.
    if (key === 'completed') return 'Installation';
    return STEPS.find((s) => s.key === key)?.title ?? 'Consultation';
}
/* ---------- sample data ---------- */

export const SAMPLE_SPECIALISTS: DesignSpecialist[] = [
    { id: 21, name: 'Camille Ocampo', activeProjects: 1 },
    { id: 22, name: 'Miguel Santiago', activeProjects: 3 },
    { id: 23, name: 'Trisha Valdez', activeProjects: 0 },
];

type SampleInput = Pick<Project, 'id' | 'code' | 'customer' | 'eventType' | 'eventDate' | 'venue'> & Partial<Project>;

/**
 * Sample date submitted, worked out from the request number so the numbers follow the
 * queue (first come, first served): REQ-0001 → Sep 1, REQ-0002 → Sep 3, REQ-0004 → Sep 7 ...
 * Matches the dates on the Service Requests sample data.
 */
function sampleSubmittedAt(code: string) {
    const n = Number(code.replace(/\D/g, ''));
    const date = new Date(2026, 8, 2 * n - 1); // month 8 = September
    const yyyy = date.getFullYear();
    const mm = String(date.getMonth() + 1).padStart(2, '0');
    const dd = String(date.getDate()).padStart(2, '0');
    return `${yyyy}-${mm}-${dd}T09:00:00+08:00`;
}

/** A sample contract version (the files open with the real data only). */
function sampleVersion(code: string, version: number, status: ContractStatus, issuedAt: string, extra: Partial<ContractVersion> = {}): ContractVersion {
    const signed = status !== 'issued' && status !== 'replaced';
    return {
        id: Number(code.replace(/\D/g, '')) * 10 + version,
        code,
        version,
        status,
        issuedAt,
        file: { name: `${code}_v${version}_Contract.pdf`, url: '' },
        signedFile: signed ? { name: `${code}_v${version}_Signed-Contract.pdf`, url: '', extension: 'pdf' } : null,
        executedFile: status === 'verified' ? { name: `${code}_v${version}_Fully-Signed-Contract.pdf`, url: '' } : null,
        signedAt: signed ? issuedAt : null,
        signMethod: signed ? 'electronic' : null,
        signerName: null,
        reviewedBy: status === 'verified' || status === 'rejected' ? 'Project Manager' : null,
        reviewedAt: null,
        rejectionReason: null,
        replacedReason: null,
        correction: null,
        ...extra,
    };
}

/** A sample contract: the newest version plus its price, final bill and the event details. */
function sampleContract(current: ContractVersion, amount: number, reservationFee: number, venue: string, history: ContractVersion[] = []): ContractSubmission {
    return {
        ...current,
        amount,
        finalBill: { amount: amount - reservationFee, dueDate: '2027-01-29' },
        canEdit: current.status === 'issued',
        details: { venue, guests: 150, startTime: '15:00', endTime: '22:00' },
        history,
    };
}

/** Fills in the fields every sample shares, so each sample only lists what is different. */
function sample(p: SampleInput): Project {
    return {
        startTime: '15:00',
        endTime: '22:00',
        venueSetting: 'Indoor',
        guests: 150,
        budget: '₱100,000 – ₱250,000',
        description: 'Please see the selected services and theme.',
        services: [
            { id: 3, name: 'Photography Package', category: 'Photo & Video', price: 20000, unit: '' },
            { id: 5, name: 'Buffet Catering', category: 'Catering', price: 650, unit: 'pax' },
        ],
        theme: 'Rustic Garden',
        assets: [{ id: 'entrance-arch', name: 'Entrance Arch', category: 'Structures' }],
        files: [],
        layoutSnapshotUrl: null,
        submittedAt: sampleSubmittedAt(p.code),
        status: 'Approved',
        decision: { remarks: 'Approved. Please book a consultation.', decidedBy: 'Project Manager', decidedAt: '2026-10-16T09:00:00+08:00' },
        consultation: null,
        reservationFee: { amount: 10000, paid: false },
        ocularVisitAt: null,
        siteAssessment: null,
        assignment: null,
        designProposal: null,
        contract: null,
        billings: [],
        payments: [],
        disputes: [],
        execution: null,
        statusUpdates: [],
        ...p,
    };
}

const consultation = (overrides: Partial<NonNullable<Project['consultation']>> = {}): Project['consultation'] => ({
    outcome: 'Completed',
    summary: 'Client confirmed the theme and the venue setup.',
    additionalNotes: null,
    ocularVisit: { required: true },
    decision: 'Proceed',
    decisionReason: null,
    recordedBy: 'Project Manager',
    recordedAt: '2026-10-25T15:00:00+08:00',
    ...overrides,
});

const siteAssessment = (assessedOn: string): SiteAssessment => ({
    assessedOn,
    findings: 'Ceiling height about 3.5 m. Power outlets on the east wall only.',
    report: { name: 'site-assessment-report.pdf', url: '', type: 'pdf' },
    photos: [
        { id: 1, name: 'venue-entrance.jpg', url: '' },
        { id: 2, name: 'stage-area.jpg', url: '' },
    ],
    recordedBy: 'Project Manager',
    recordedAt: `${assessedOn}T16:00:00+08:00`,
});

const assignment = (specialistId: number, specialistName: string): Assignment => ({
    specialistId,
    specialistName,
    notes: 'Follow the theme the client confirmed in the consultation.',
    assignedBy: 'Project Manager',
    assignedAt: '2026-11-05T10:00:00+08:00',
});

const proposal = (overrides: Partial<DesignProposal> = {}): DesignProposal => ({
    version: 1,
    status: 'Submitted',
    submittedBy: 'Camille Ocampo',
    submittedAt: '2026-11-10T15:30:00+08:00',
    notes: 'Pastel floral arch at the entrance, a backdrop for the 18 roses, and round tables with chiavari chairs.',
    layoutSnapshotUrl: null,
    file: { name: 'design-proposal.pdf', url: '' },
    quotation: null,
    review: null,
    ...overrides,
});

const approvedProposal = (total: number): DesignProposal =>
    proposal({
        status: 'Approved',
        submittedAt: '2026-11-06T10:00:00+08:00',
        quotation: {
            items: [
                { id: 'styling', description: 'Event styling and design package', quantity: 1, unitPrice: total - 15000 },
                { id: 'setup', description: 'Setup, logistics and teardown', quantity: 1, unitPrice: 15000 },
            ],
            discount: 0,
        },
        review: { decision: 'approve', remarks: null, reviewedBy: 'Project Manager', reviewedAt: '2026-11-07T10:00:00+08:00' },
    });

const SAMPLE_PROJECTS: Project[] = [
    // Step 1: consultation not recorded yet
    sample({
        id: 4,
        code: 'REQ-0004',
        customer: { name: 'Carmela Reyes', email: 'carmela.reyes@example.com', phone: '0920 555 1212' },
        eventType: 'Debut',
        eventDate: '2027-02-14',
        venue: 'Private residence, Antipolo City',
        venueSetting: 'Outdoor',
        guests: 120,
        theme: 'Pastel Garden',
    }),
    // Step 2: reservation fee paid, receipt ready to verify
    sample({
        id: 11,
        code: 'REQ-0011',
        customer: { name: 'Lara Gomez', email: 'lara.gomez@example.com', phone: '0917 222 8080' },
        eventType: 'Wedding',
        eventDate: '2027-04-10',
        venue: 'Hacienda Isabella, Indang, Cavite',
        venueSetting: 'Outdoor',
        guests: 200,
        consultation: consultation(),
        payments: [
            samplePayment({ id: 1, type: 'Reservation Fee', amount: 10000, submittedAt: '2026-11-12T19:40:00+08:00', referenceNo: '1009 482 337 1' }),
        ],
    }),
    // Step 2: reservation fee receipt is not a valid file (an earlier payment was rejected)
    sample({
        id: 16,
        code: 'REQ-0016',
        customer: { name: 'Paolo Cruz', email: 'paolo.cruz@example.com', phone: '0915 404 2020' },
        eventType: 'Birthday',
        eventDate: '2027-03-20',
        venue: 'Events Place, Makati City',
        guests: 80,
        consultation: consultation(),
        payments: [
            samplePayment({
                id: 2,
                type: 'Reservation Fee',
                amount: 10000,
                submittedAt: '2026-11-09T09:00:00+08:00',
                status: 'Rejected',
                review: {
                    remarks: 'The receipt shows ₱1,000, not ₱10,000. Please upload the correct receipt.',
                    reviewedBy: 'Project Manager',
                    reviewedAt: '2026-11-09T13:00:00+08:00',
                },
            }),
            samplePayment({
                id: 3,
                type: 'Reservation Fee',
                amount: 10000,
                method: 'Bank Transfer',
                referenceNo: 'BPI-55002871',
                submittedAt: '2026-11-13T16:22:00+08:00',
                receipt: { name: 'payment-details.docx', url: '' },
            }),
        ],
    }),
    // Step 3: fee paid and ocular visit booked, ready for the site assessment
    sample({
        id: 7,
        code: 'REQ-0007',
        customer: { name: 'Rafael Domingo', email: 'rafael.domingo@example.com', phone: '0998 111 2233' },
        eventType: 'Corporate',
        eventDate: '2027-01-22',
        venue: 'Okada Manila Grand Ballroom, Parañaque City',
        guests: 250,
        theme: 'Black and Gold Gala',
        consultation: consultation(),
        reservationFee: { amount: 15000, paid: true },
        ocularVisitAt: '2026-11-18T14:00',
    }),
    // Step 4: ready to assign a Design Specialist
    sample({
        id: 8,
        code: 'REQ-0008',
        customer: { name: 'Bea Navarro', email: 'bea.navarro@example.com', phone: '0918 444 5566' },
        eventType: 'Birthday',
        eventDate: '2026-12-12',
        venue: 'Function Room B, Ortigas Center, Pasig City',
        guests: 60,
        theme: 'Pastel Garden',
        consultation: consultation(),
        reservationFee: { amount: 5000, paid: true },
        ocularVisitAt: '2026-11-08T09:30',
        siteAssessment: siteAssessment('2026-11-08'),
    }),
    // Step 4: no ocular visit needed, so Site Assessment is skipped
    sample({
        id: 6,
        code: 'REQ-0006',
        customer: { name: 'Jessa Mendoza', email: 'jessa.mendoza@example.com', phone: '0927 888 0101' },
        eventType: 'Wedding',
        eventDate: '2027-03-06',
        venue: 'Tagaytay Highlands Garden, Tagaytay City',
        venueSetting: 'Outdoor',
        guests: 180,
        consultation: consultation({ ocularVisit: { required: false }, summary: 'Client has used this venue before; layout plans were provided.' }),
        reservationFee: { amount: 10000, paid: true },
    }),
    // Step 5: design proposal submitted, ready for review
    sample({
        id: 10,
        code: 'REQ-0010',
        customer: { name: 'Nina Aquino', email: 'nina.aquino@example.com', phone: '0905 333 9090' },
        eventType: 'Debut',
        eventDate: '2026-12-19',
        venue: 'Marco Polo Ortigas, Pasig City',
        theme: 'Pastel Garden',
        consultation: consultation(),
        reservationFee: { amount: 10000, paid: true },
        ocularVisitAt: '2026-11-02T10:00',
        siteAssessment: siteAssessment('2026-11-02'),
        assignment: assignment(21, 'Camille Ocampo'),
        designProposal: proposal(),
    }),
    // Step 6: signed contract submitted, for review
    sample({
        id: 12,
        code: 'REQ-0012',
        customer: { name: 'Rico Bautista', email: 'rico.bautista@example.com', phone: '0919 777 1212' },
        eventType: 'Corporate',
        eventDate: '2027-01-29',
        venue: 'SMX Convention Center, Pasay City',
        guests: 300,
        theme: 'Black and Gold Gala',
        consultation: consultation(),
        reservationFee: { amount: 15000, paid: true },
        ocularVisitAt: '2026-10-28T13:00',
        siteAssessment: siteAssessment('2026-10-28'),
        assignment: assignment(22, 'Miguel Santiago'),
        designProposal: approvedProposal(185000),
        contract: sampleContract(sampleVersion('CON-0012', 1, 'signed', '2026-11-11T09:30:00+08:00'), 185000, 15000, 'SMX Convention Center, Pasay City'),
    }),
    // Step 6: contract rejected, waiting for the customer to re-submit
    sample({
        id: 9,
        code: 'REQ-0009',
        customer: { name: 'Kevin Tan', email: 'kevin.tan@example.com', phone: '0916 222 3434' },
        eventType: 'Debut',
        eventDate: '2027-02-27',
        venue: 'The Blue Leaf Pavilion, Taguig City',
        consultation: consultation(),
        reservationFee: { amount: 10000, paid: true },
        ocularVisitAt: '2026-10-20T10:00',
        siteAssessment: siteAssessment('2026-10-20'),
        assignment: assignment(21, 'Camille Ocampo'),
        designProposal: approvedProposal(142000),
        contract: sampleContract(
            sampleVersion('CON-0009', 2, 'issued', '2026-11-08T08:50:00+08:00'),
            142000,
            10000,
            'The Blue Leaf Pavilion, Taguig City',
            [
                sampleVersion('CON-0009', 1, 'rejected', '2026-11-07T11:20:00+08:00', {
                    rejectionReason: 'Page 3 is missing the customer signature. Please sign every page and upload the contract again.',
                    reviewedAt: '2026-11-08T08:50:00+08:00',
                }),
            ],
        ),
    }),
    // Planning completed: contract verified and every billing paid
    sample({
        id: 13,
        code: 'REQ-0013',
        customer: { name: 'Grace Lim', email: 'grace.lim@example.com', phone: '0917 909 1010' },
        eventType: 'Wedding',
        eventDate: '2026-12-28',
        venue: 'Manila Cathedral and Bayleaf Intramuros, Manila',
        consultation: consultation(),
        reservationFee: { amount: 15000, paid: true },
        ocularVisitAt: '2026-10-10T09:00',
        siteAssessment: siteAssessment('2026-10-10'),
        assignment: assignment(23, 'Trisha Valdez'),
        designProposal: approvedProposal(298000),
        contract: sampleContract(sampleVersion('CON-0013', 1, 'verified', '2026-11-03T15:00:00+08:00', { reviewedAt: '2026-11-04T10:00:00+08:00' }), 298000, 15000, 'Manila Cathedral and Bayleaf Intramuros, Manila'),
        billings: [
            { id: 1, type: 'Final Bill', amount: 149000, issuedAt: '2026-11-04T10:05:00+08:00' },
            { id: 2, type: 'Additional Charge', amount: 149000, issuedAt: '2026-11-04T10:05:00+08:00' },
        ],
        payments: [
            samplePayment({ id: 4, type: 'Reservation Fee', amount: 15000, submittedAt: '2026-10-05T09:10:00+08:00', status: 'Verified', review: verified('2026-10-05T13:00:00+08:00') }),
            samplePayment({
                id: 5,
                billingId: 1,
                type: 'Final Bill',
                amount: 149000,
                method: 'Bank Transfer',
                referenceNo: 'BPI-44120933',
                submittedAt: '2026-11-05T11:00:00+08:00',
                receipt: { name: 'bpi-downpayment.pdf', url: '' },
                status: 'Verified',
                review: verified('2026-11-05T15:30:00+08:00'),
            }),
            samplePayment({
                id: 6,
                billingId: 2,
                type: 'Additional Charge',
                amount: 149000,
                method: 'Bank Transfer',
                referenceNo: 'BPI-46001288',
                submittedAt: '2026-11-12T10:00:00+08:00',
                receipt: { name: 'bpi-finalpayment.pdf', url: '' },
                status: 'Verified',
                review: verified('2026-11-12T14:00:00+08:00'),
            }),
        ],
                disputes: [
            {
                id: 1,
                code: 'DSP-0001',
                billingId: 1,
                reason: 'The down payment should only be 40% of the contract.',
                submittedAt: '2026-11-04T15:00:00+08:00',
                status: 'Resolved',
                reviewedAt: '2026-11-04T16:00:00+08:00',
                resolution: {
                    decision: 'Rejected',
                    remarks: 'The signed contract states a 50% down payment. The bill stays at ₱149,000.',
                    previousAmount: 149000,
                    newAmount: 149000,
                    resolvedBy: 'Project Manager',
                    resolvedAt: '2026-11-04T16:30:00+08:00',
                },
            },
        ],
        execution: {
            fabrication: {
                id: 1301,
                startDate: '2026-12-14',
                targetDate: '2026-12-22',
                state: 'done',
                headId: 31,
                headName: 'Mark Reyes',
                headEmail: 'mark.reyes@gr3ats.com',
                workOrder: { code: 'WO-0013-F', sentAt: '2026-11-06T10:05:00+08:00', pdfUrl: null, instructions: { name: 'Fabrication-brief.docx', url: '' } },
                completion: { by: 'Project Manager', at: '2026-12-22T17:00:00+08:00', note: 'All pieces delivered to the warehouse.', photos: [] },
                changes: [],
            },
            installation: {
                id: 1302,
                startDate: '2026-12-27',
                targetDate: '2026-12-28',
                state: 'done',
                headId: 41,
                headName: 'Jun Cruz',
                headEmail: 'jun.cruz@gr3ats.com',
                workOrder: { code: 'WO-0013-I', sentAt: '2026-11-06T10:06:00+08:00', pdfUrl: null, instructions: { name: 'Installation-brief.pdf', url: '' } },
                completion: { by: 'Project Manager', at: '2026-12-28T12:00:00+08:00', note: null, photos: [] },
                changes: [],
            },
        },
        statusUpdates: [
            {
                status: 'Completed',
                remarks: 'Event styling delivered. Teardown finished on Dec 28.',
                updatedBy: 'Project Manager',
                updatedAt: '2026-12-28T18:00:00+08:00',
            },
        ],
    }),
    // Step 7: contract approved; down payment submitted without a receipt, final payment not paid yet
    sample({
        id: 15,
        code: 'REQ-0015',
        customer: { name: 'Mika Santos', email: 'mika.santos@example.com', phone: '0917 515 1515' },
        eventType: 'Wedding',
        eventDate: '2027-01-16',
        venue: 'Shangri-La The Fort, Taguig City',
        consultation: consultation(),
        reservationFee: { amount: 10000, paid: true },
        ocularVisitAt: '2026-10-14T10:00',
        siteAssessment: siteAssessment('2026-10-14'),
        assignment: assignment(22, 'Miguel Santiago'),
        designProposal: approvedProposal(220000),
        contract: sampleContract(sampleVersion('CON-0015', 1, 'verified', '2026-11-08T09:00:00+08:00', { reviewedAt: '2026-11-09T10:00:00+08:00' }), 220000, 10000, 'Shangri-La The Fort, Taguig City'),
        billings: [
            { id: 3, type: 'Final Bill', amount: 110000, issuedAt: '2026-11-09T10:05:00+08:00' },
            { id: 4, type: 'Additional Charge', amount: 110000, issuedAt: '2026-11-09T10:05:00+08:00' },
        ],
        payments: [
            samplePayment({ id: 7, type: 'Reservation Fee', amount: 10000, submittedAt: '2026-10-08T09:00:00+08:00', status: 'Verified', review: verified('2026-10-08T12:00:00+08:00') }),
            samplePayment({
                id: 8,
                billingId: 3,
                type: 'Final Bill',
                amount: 110000,
                method: 'Bank Transfer',
                referenceNo: 'BDO-88213409',
                submittedAt: '2026-11-13T10:05:00+08:00',
                receipt: null,
            }),
        ],
                disputes: [
            {
                id: 2,
                code: 'DSP-0002',
                billingId: 4,
                reason: 'The final payment should be ₱100,000. We removed the photo booth during the consultation, but it is still included.',
                submittedAt: '2026-11-13T18:30:00+08:00',
                status: 'Submitted',
                reviewedAt: null,
                resolution: null,
            },
        ],
    }),
    // Not proceeding: closed at the consultation
    sample({
        id: 14,
        code: 'REQ-0014',
        customer: { name: 'Ana Villareal', email: 'ana.villareal@example.com', phone: '0921 555 6767' },
        eventType: 'Birthday',
        eventDate: '2026-12-20',
        venue: 'Clubhouse, Quezon City',
        consultation: consultation({
            outcome: 'Completed',
            decision: 'Do not proceed',
            decisionReason: 'The client decided to postpone the event to next year.',
        }),
    }),
];

/*
 * A small in-memory store for the sample data, so changes made in the wizard still
 * show on the Projects list while you move between pages (until the browser refreshes).
 */
let sampleStore = SAMPLE_PROJECTS;

export const getSampleProjects = () => sampleStore;

export const getSampleProject = (id: number) => sampleStore.find((p) => p.id === id) ?? null;

export function saveSampleProject(project: Project) {
    sampleStore = sampleStore.map((p) => (p.id === project.id ? project : p));
}