/**
 * Types and helpers for the customer's My Projects pages.
 * The shapes match what Customer\ProjectController sends.
 */

import type { PillTone } from '@/components/dashboard/ui';

export type RequestType = 'standard' | 'custom';

export type ProjectStatusInfo = {
    name: string; // sub-status, e.g. "Designing"
    phase: string; // "Planning" | "Execution" | "Closed"
    onHold: boolean;
    terminal: boolean;
};

/** One row of My Projects: a submitted request, with its project once approved. */
export type ProjectListItem = {
    requestId: number;
    requestCode: string;
    projectId: number | null;
    projectCode: string | null;
    title: string;
    requestType: RequestType;
    startDate: string;
    endDate: string;
    startTime: string | null;
    endTime: string | null;
    venue: string;
    venueMap?: string | null; // Google Maps link
    requestStatus: 'pending' | 'approved' | 'rejected';
    requestDate: string;
    status: ProjectStatusInfo | null;
    nextAction: NextAction | null;
    /** Completed projects only: the balance of the issued bills still unpaid, or null when fully paid. */
    unpaid?: number | null;
};

/** The "What to do now" line. actionNeeded = the customer has something to do. */
export type NextAction = {
    title: string;
    detail: string;
    actionNeeded: boolean;
    /** Label of the button that does the action ("Pay now", "Review design"…), when one is needed. */
    button?: string | null;
    /** The bill to pay, for a payment action. */
    billId?: number | null;
};

export type StepKey = 'consultation' | 'ocular_visit' | 'design' | 'contract' | 'fabrication' | 'installation' | 'completed';
export type StepState = 'done' | 'current' | 'locked' | 'skipped' | 'cancelled';

/** One step of the project timeline, worked out on the server (ProjectProgress). */
export type Step = {
    key: StepKey;
    label: string;
    phase: 'planning' | 'execution' | 'closed';
    description: string;
    state: StepState;
    note: string | null; // e.g. "Held Nov 23", "₱25,000", "Not needed" (under the step in the timeline)
    summary: string | null; // the folded card's line, e.g. "Held Oct 2 · You decided to proceed"
    details: { label: string; value: string }[]; // rows on the open card
};

export const PHASE_LABELS: Record<Step['phase'], string> = {
    planning: 'Planning',
    execution: 'Execution',
    closed: 'Closed',
};

export type MeetingMode = 'online' | 'face_to_face';

/** Whose venue it is: asked on older ocular visit bookings only (null on new ones). */
export type VenueOwnership = 'own_property' | 'third_party';

/** A booked, held or earlier consultation or ocular visit. */
export type AppointmentSchedule = {
    id: number;
    date: string;
    startTime: string;
    endTime: string;
    meetingMode: MeetingMode | null;
    meetingPlace: string | null; // face-to-face consultations only
    venueOwnership: VenueOwnership | null; // ocular visits only
    status: 'pending' | 'tentative' | 'confirmed' | 'completed' | 'cancelled';
    remarks: string | null;
    changedBy: string | null; // "You", "Project Manager", ...
    meetingLink?: string | null; // online consultation: the link our team sent (until the meeting ends)
    meetingLinkSentAt?: string | null; // ISO date-time
};

export type ConsultationSchedule = AppointmentSchedule;

export type ConsultationInfo = {
    current: ConsultationSchedule | null;
    history: ConsultationSchedule[];
    canBook: boolean;
    bookingBlockedReason: string | null;
    canChange: boolean;
    changeBlockedReason: string | null;
    /** Filled in by "Use GR3AT A's office" on the meeting place field. */
    officeAddress: string;
    placeMax: number;
    /** The consultation notes file the Project Manager attached once it was held. */
    notesFile?: { name: string; url: string; viewable: boolean } | null;
};

/** Booking rules for an appointment (AppointmentScheduler::rules on the server). */
export type AppointmentRules = {
    earliestDate: string;
    latestDate: string;
    leadDays: number;
    changeCutoffDays: number;
    slotTimes: string[]; // start times, e.g. ['09:00', '10:00', …] or ['09:00', '11:00', …]
    slotMinutes: number;
    reasonMax: number;
    /** Closed general holidays in the window: { '2026-12-25': 'Christmas Day' }. */
    holidays?: Record<string, string>;
    /** The last day to book, when the appointment has a booking window (consultation, ocular visit). */
    bookBy?: string | null;
    /** How the window reads after "Book by …", e.g. "within a week of approval". */
    bookByText?: string | null;
    /** Face to face: Google place suggestions for where to meet. */
    placeSearch?: boolean;
};

export type ConsultationRules = AppointmentRules;

/* ---------- ocular visit (Plan Project step 3) ---------- */

export type OutcomeFile = {
    id: number;
    name: string;
    extension: string;
    viewable: boolean; // PDF and images open in the browser; DOCX/XLSX download
    url: string;
};

/** The site assessment the Project Manager recorded after the visit. */
export type SiteAssessment = {
    visitDate: string;
    notes: string | null;
    recordedAt: string;
    recordedBy: string;
    report: OutcomeFile | null;
    photos: OutcomeFile[];
    attachments: OutcomeFile[];
};

export type SiteAccessFile = {
    id: number;
    name: string;
    viewable: boolean;
    url: string;
    status: 'submitted' | 'approved' | 'rejected';
    remarks: string | null; // the reason, when rejected
    uploadedAt: string; // 'YYYY-MM-DD HH:mm'
    reviewedAt: string | null;
    replacedAt: string | null;
};

/** The authorization letter or the venue permit: the current file and the ones it replaced. */
export type SiteAccessDocument = {
    type: 'authorization_letter' | 'venue_permit';
    label: string;
    /** Asked for by our team and not sent yet: the reason (else null). */
    requested: string | null;
    current: SiteAccessFile | null;
    history: SiteAccessFile[];
};

export type OcularVisitInfo = {
    required: boolean | null; // from the consultation outcome
    current: AppointmentSchedule | null;
    history: AppointmentSchedule[];
    canBook: boolean;
    bookingBlockedReason: string | null;
    canChange: boolean;
    changeBlockedReason: string | null;
    assessment: SiteAssessment | null;
    documents: SiteAccessDocument[];
    canUploadDocuments: boolean;
    documentRules: { maxMb: number; types: string[] };
    availableSlots: Record<string, string[]>;
    rules: AppointmentRules;
};

export type ProjectDetail = {
    id: number;
    requestId: number;
    code: string;
    requestCode: string;
    title: string;
    requestType: RequestType;
    startDate: string;
    endDate: string;
    startTime: string | null;
    endTime: string | null;
    venue: string;
    venueMap?: string | null; // Google Maps link
    guests: number | null;
    budgetMin: number;
    budgetMax: number | null;
    status: ProjectStatusInfo;
    decision: 'proceed' | 'hold' | 'cancelled' | null;
    /** The event moved to a later date, with the reason (the latest move). */
    eventMove?: { from: string; to: string; reason: string; at: string } | null;
};

/* ---------- design proposal (Plan Project step 4) ---------- */

export type DesignDecision = 'pending' | 'approved' | 'revision_requested';

export type DesignFile = {
    id: number;
    name: string;
    extension: string;
    viewable: boolean; // PDF and images open in the browser; others download
    url: string;
};

export type DesignProposalVersion = {
    id: number;
    version: number;
    submittedAt: string | null;
    quotationAmount: number;
    items: { id: number; section?: 'decor' | 'logistics'; name: string; description: string | null; quantity: number; unit: string | null; unitPrice: number; subtotal: number }[];
    designFiles: DesignFile[]; // 2D design proposal
    visualizationFiles: DesignFile[]; // optional 3D output
    otherFiles: DesignFile[];
    externalLink: string | null; // 3D files over 50 MB
    decision: DesignDecision; // the customer's
    comments: string | null; // the customer's revision comments
    decidedAt: string | null;
};

export type DesignInfo = {
    latest: DesignProposalVersion | null; // newest version approved by the PM and the Owner
    history: DesignProposalVersion[]; // earlier versions, newest first
    canDecide: boolean;
    revisionInProgress: boolean;
    designerAssigned: boolean;
    reservationFeePaid: number | null;
    remarksMax: number;
};

/* ---------- reservation fee (Plan Project step 2) ---------- */

export type ReservationPayment = {
    id: number;
    amount: number;
    reference: string;
    paymentDate: string;
    submittedAt: string; // 'YYYY-MM-DD HH:mm'
    method: 'qr_ph' | 'cash' | 'cheque';
    status: 'submitted' | 'verified' | 'rejected';
    remarks: string | null; // the reason, when rejected
    verifiedAt: string | null;
    receiptName: string | null;
    receiptUrl: string | null;
};

/* ---------------- Fabrication and installation (steps 5–6) ---------------- */

export type ExecutionStage = {
    state: 'not_scheduled' | 'scheduled' | 'in_progress' | 'done';
    schedule: { start: string; end: string; completedAt: string | null } | null;
    changes: { start: string; end: string; reason: string | null }[]; // earlier dates, newest first
    completion: { note: string | null; recordedAt: string; photos: { id: number; name: string; url: string }[] } | null;
};

export type ExecutionInfo = {
    fabrication: ExecutionStage;
    installation: ExecutionStage & { delivery?: boolean; event: { date: string; endDate: string; venue: string } };
};

/* ---------------- Billing & Payments ---------------- */

export type BillKind = 'reservation_fee' | 'final_bill' | 'additional_charge';
export type BillState = 'unpaid' | 'under_review' | 'disputed' | 'paid' | 'overdue';

/** A bill as a small card (project steps, Billing & Payments list). */
export type BillCard = {
    id: number;
    kind: BillKind;
    title: string;
    amount: number;
    dueDate: string;
    state: BillState;
    pastDue: boolean;
    paidOn: string | null;
    lastPaymentRejected: boolean;
    canPay: boolean;
    url: string; // the bill's own page
};

/** The reservation fee on the step after the consultation, until it is verified. */
/** basis: what the fee is 10% of, "your initial quotation" (standard) or "your budget" (custom). */
export type ReservationFeeCard = { bill: BillCard | null; expectedAmount: number; basis: string } | null;

/** The final bill, from the contract's verification: the bar under the project header (verifiedAt: once paid). */
export type FinalBillBar = (BillCard & { verifiedAt: string | null }) | null;

/** The verified reservation fee, while the ocular visit is still to be booked ("Reservation fee paid" line). */
export type PaidReservationFee = { amount: number; verifiedAt: string | null; url: string } | null;

/** A bill's payment form and history (the bill's own page). */
export type ReservationFeeInfo = {
    billing: {
        id: number;
        amount: number;
        issuedAt: string;
        dueDate: string;
        status: 'issued' | 'paid' | 'overdue';
        pastDue: boolean;
    } | null;
    payments: ReservationPayment[]; // newest first
    canPay: boolean;
    payBlockedReason: string | null;
    expectedAmount: number; // 10% of the initial quotation or budget, shown before the bill is issued
    dueDays: number;
    /** The business's QR Ph code (any bank or e-wallet app); is_sample while it is the placeholder. */
    qrPh: { account_name: string; qr_image: string; is_sample: boolean };
    receipt: { maxMb: number; types: string[] };
};

/** Everything the customer submitted (Request Details / Project Details page). */
/* ---------------- Contract (step 5) ---------------- */

export type ContractStatus = 'issued' | 'signed' | 'verified' | 'rejected' | 'replaced'; // replaced: superseded by a corrected version before signing

export type ContractVersion = {
    id: number;
    code: string; // e.g. "CON-S-26-0006"
    version: number;
    status: ContractStatus;
    issuedAt: string;
    fileName: string;
    url: string; // the generated contract PDF (add ?download=1 to download)
    signedAt: string | null;
    signMethod: 'electronic' | 'upload' | null;
    signerName: string | null;
    signedFile: { name: string; extension: string | null; url: string } | null;
    executedFile: { name: string; url: string } | null; // fully signed (customer + Owner), once verified
    reviewedAt: string | null;
    verifiedAt: string | null;
    rejectionReason: string | null;
    replacedReason: string | null;
    correction: { note: string; requestedAt: string } | null; // what the customer reported, while it waits for the correction
};

export type ContractInfo = {
    current: ContractVersion | null;
    history: ContractVersion[]; // earlier versions, newest first
    canSign: boolean;
    signBlockedReason: string | null;
    signerName: string; // the account's full name, printed under the e-signature
    summary: {
        quotationTotal: number;
        reservationFeePaid: number;
        finalBilling: number; // the contract price minus the reservation fee
        dueBy: string; // the final bill's latest date: the event day (the last day for multi-day projects)
    } | null;
    upload: { maxMb: number; types: string[] };
    pad: { width: number; height: number };
    noteMax: number; // the longest problem report
    finalBill: BillCard | null; // issued when the contract is signed; paid on Billing & Payments
};

export type RequestDetail = {
    id: number;
    code: string;
    title: string;
    requestType: RequestType;
    requestDate: string;
    requestStatus: 'pending' | 'approved' | 'rejected';
    pmRemarks: string | null;
    eventType: string | null;
    projectTitle: string | null;
    startDate: string;
    endDate: string;
    startTime: string | null;
    endTime: string | null;
    venue: string;
    venueMap?: string | null; // Google Maps link
    guests: number | null;
    budgetMin: number;
    budgetMax: number | null;
    reservationFee: number;
    /** What the fee is 10% of: "your initial quotation" (standard) or "your budget" (custom). */
    reservationFeeBasis: string;
    /** The customer typed one amount instead of picking a range. */
    exactBudget: boolean;
    description: string | null;
    services: { name: string; category: string | null; quantity: number; unit: string | null; unitPrice: number; subtotal: number }[];
    servicesTotal: number;
    files: { id: number; name: string; isImage: boolean; url: string }[];
    /** Event details changed at the consultation: requested → agreed (null when none changed). */
    changes?: Partial<Record<'date' | 'time' | 'venue' | 'guests' | 'budget', { from: string; to: string }>> | null;
};

/** "Requested: 80" for a detail the Project Manager changed at the consultation, or null. */
export function requestedNote(r: Pick<RequestDetail, 'changes'>, ...keys: ('date' | 'time' | 'venue' | 'guests' | 'budget')[]): string | null {
    const changed = keys.filter((k) => r.changes?.[k]);
    if (changed.length === 0) return null;
    const names = { date: 'date', time: 'time', venue: 'venue', guests: 'guests', budget: 'budget' };
    return `Requested: ${changed.map((k) => (keys.length > 1 ? `${names[k]} ${r.changes![k]!.from}` : r.changes![k]!.from)).join(' · ')}`;
}

/** The preliminary layout saved with a standard request (null for custom projects and older requests). */
export type RequestLayout = {
    theme: { name: string; venue: string; style: string; minGuests: number | null; maxGuests: number } | null;
    items: {
        id: number;
        name: string;
        category: string;
        description: string | null;
        isCustom: boolean;
        isDefault: boolean;
        quantity: number;
        perGuest: boolean;
        guestsPerUnit: number | null;
        /** null = to be priced */
        unitPrice: number | null;
        subtotal: number | null;
    }[];
    assetsTotal: number;
    toBePriced: number;
    /** Services (with the Event Styling fee) + priced assets. */
    total: number;
};

export const MEETING_MODES: { value: MeetingMode; label: string; hint: string }[] = [
    { value: 'online', label: 'Online', hint: 'Video call; the link is sent before the meeting' },
    { value: 'face_to_face', label: 'Face to face', hint: "At our office or a place you choose" },
];

export const meetingModeLabel = (m: MeetingMode | null) => MEETING_MODES.find((x) => x.value === m)?.label ?? '—';

/* ---------- formatting ---------- */

export const fromISO = (iso: string) => {
    const [y, m, d] = iso.split('-').map(Number);
    return new Date(y, m - 1, d);
};

export const toISO = (d: Date) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;

export const addDaysISO = (iso: string, n: number) => {
    const d = fromISO(iso);
    d.setDate(d.getDate() + n);
    return toISO(d);
};

export const isSunday = (iso: string) => fromISO(iso).getDay() === 0;

/** "Nov 23, 2026" */
export const formatDate = (iso: string) => fromISO(iso).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });

/** "Monday, November 23, 2026" */
export const formatLongDate = (iso: string) =>
    fromISO(iso).toLocaleDateString('en-US', { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' });

/** "14:00" → "2:00 PM" */
export const formatTime = (hhmm: string) => {
    const [h, m] = hhmm.split(':').map(Number);
    return `${h % 12 === 0 ? 12 : h % 12}:${String(m).padStart(2, '0')} ${h < 12 ? 'AM' : 'PM'}`;
};

/** Standard: "Dec 10, 2026 · 2:00 PM – 10:00 PM". Custom: "Dec 10 – Dec 14, 2026". */
export function formatWhen(p: { startDate: string; endDate: string; startTime: string | null; endTime: string | null }) {
    if (p.startDate !== p.endDate) {
        const start = fromISO(p.startDate);
        const end = fromISO(p.endDate);
        // "Dec 15 – 31, 2026" within a month, "Dec 28 – Jan 3, 2027" within a year, full dates across years.
        if (start.getFullYear() !== end.getFullYear()) return `${formatDate(p.startDate)} – ${formatDate(p.endDate)}`;
        const from = start.toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
        const to = start.getMonth() === end.getMonth() ? String(end.getDate()) : end.toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
        return `${from} – ${to}, ${end.getFullYear()}`;
    }

    return p.startTime && p.endTime ? `${formatDate(p.startDate)} · ${formatTime(p.startTime)} – ${formatTime(p.endTime)}` : formatDate(p.startDate);
}

/** The date only, no time: "Dec 10, 2026", or "Dec 10 – 14, 2026" for a multi-day project. Used in lists and headers. */
export function formatDay(p: { startDate: string; endDate: string }) {
    return formatWhen({ ...p, startTime: null, endTime: null });
}

/** "₱68,075" for whole pesos, "₱6,807.50" when there are centavos (never "₱6,807.5"). */
export const peso = (n: number) =>
    `₱${n.toLocaleString('en-PH', Number.isInteger(Math.round(n * 100) / 100) ? { maximumFractionDigits: 0 } : { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

/** A range ("₱100,000 – ₱250,000", "Below …", "Above …"), or an exact budget saved as one amount ("₱180,000"). */
export const budgetLabel = (min: number, max: number | null) =>
    max === null ? `Above ${peso(min)}` : min === max ? peso(min) : min === 0 ? `Below ${peso(max)}` : `${peso(min)} – ${peso(max)}`;

/** The pill colour for a project's phase or a request's review status. */
export function statusTone(item: { requestStatus?: string; status: ProjectStatusInfo | null }): PillTone {
    if (!item.status) return item.requestStatus === 'rejected' ? 'gray' : 'yellow';
    if (item.status.name === 'Completed') return 'green';
    if (item.status.name === 'Cancelled') return 'red';
    if (item.status.onHold) return 'yellow';
    return item.status.phase === 'Execution' ? 'blue' : 'cream';
}

/**
 * "Designing", "Pending review", "Not approved", "On hold · Designing".
 * The sub-status only: the phase shows in its colour (statusTone) and on the project's timeline.
 */
export function statusText(item: { requestStatus?: string; status: ProjectStatusInfo | null }): string {
    if (!item.status) return item.requestStatus === 'rejected' ? 'Not approved' : 'Pending review';
    return item.status.onHold && !item.status.terminal ? `On hold · ${item.status.name}` : item.status.name;
}

/* ---------- Project Details: the project record (App\Services\ProjectRecord) ---------- */

export type RecordPill = 'green' | 'gold' | 'blue' | 'red' | 'gray';

export type RecordFile = { name: string; url: string; isImage: boolean; isLink?: boolean };

/** One part of a row's "Details" pop-up. */
export type RecordBlock =
    | { type: 'rows'; title: string | null; rows: { label: string; value: string }[] }
    | { type: 'text'; title: string; text: string }
    | { type: 'files'; title: string; files: RecordFile[] }
    | {
          type: 'table';
          title: string;
          items: { name: string; note: string | null; qty: string; amount: string }[];
          total: { label: string; value: string };
      };

/** A finished, approved or in-progress step or bill: up to three key facts, the rest in its pop-up. */
export type RecordRow = {
    key: string;
    label: string;
    icon: 'messages' | 'map-pin' | 'palette' | 'file-certificate' | 'receipt' | 'cash' | 'hammer' | 'tools';
    tone: 'done' | 'current' | 'attention' | 'skipped';
    facts: { label: string; value: string; pill: RecordPill | null }[];
    details: RecordBlock[];
};

export type ProjectRecordData = { rows: RecordRow[]; note: string | null };
