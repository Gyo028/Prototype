/*
 * Fabrication and installation ("Manage Project Execution").
 *
 * Once the contract is verified, the Project Manager schedules fabrication (the Head, an
 * instructions file and a due date; it starts when the work order is sent), then
 * installation (the Head, an instructions file and the set-up days), which can be
 * scheduled as soon as fabrication has a due date. Saving a stage emails its Head the
 * work order. A stage can be rescheduled with a reason and is marked done with photos.
 */

export const EXECUTION_PHASES = [
    { key: 'fabrication', title: 'Fabrication', head: 'Fabrication Head' },
    { key: 'installation', title: 'Installation', head: 'Installation Head' },
] as const;

export type PhaseKey = (typeof EXECUTION_PHASES)[number]['key'];

/** The instructions file the Head gets with the work order. */
export const INSTRUCTION_TYPES = ['pdf', 'docx'];
export const INSTRUCTIONS_MAX_MB = 10;

/** An employee who can lead a stage. */
export type SetUpHead = {
    id: number;
    name: string;
    phase: PhaseKey;
    email: string | null; // the work order is emailed here
};

export type StageWorkOrder = {
    code: string; // e.g. "WO-26-0006-F"
    sentAt: string | null; // ISO date-time; null when the email could not be sent
    pdfUrl: string | null;
    instructions: { name: string; url: string } | null;
};

/** An earlier schedule of the stage, and why it moved. */
export type StageChange = { reason: string; startDate: string; targetDate: string; by: string };

export type StageCompletion = {
    by: string;
    at: string; // ISO date-time
    note: string | null;
    photos: { id: number; name: string; url: string }[];
};

export type Stage = {
    id: number;
    startDate: string; // 'YYYY-MM-DD'; fabrication: the day the work order was first sent
    targetDate: string; // 'YYYY-MM-DD'; fabrication: the due date
    state: 'scheduled' | 'in_progress' | 'done';
    needsReschedule?: boolean; // set for the event's old date: the event moved
    headId: number | null;
    headName: string | null;
    headEmail: string | null;
    workOrder: StageWorkOrder;
    completion: StageCompletion | null;
    changes: StageChange[]; // newest first
};

/** Both stages, or null on the project while nothing is planned. */
export type ExecutionSchedule = Record<PhaseKey, Stage | null>;

/** One Head's other fabrication and installation work, for the date picker. */
export type HeadCalendar = {
    headId: number;
    work: { code: string; stage: string; start: string; end: string }[];
    busy: Record<string, string[]>; // 'YYYY-MM-DD' → ["PRJ-26-0004 fabrication due"]
};

/* ---------- project status ---------- */

/** The project's final statuses. */
export const EXECUTION_STATUSES = ['Completed', 'Cancelled'] as const;
export type ExecutionStatus = (typeof EXECUTION_STATUSES)[number];

/** These statuses cannot be saved without remarks. */
export const STATUSES_NEEDING_REMARKS: ExecutionStatus[] = ['Cancelled'];

export type StatusUpdate = {
    status: ExecutionStatus;
    remarks: string | null;
    updatedBy: string;
    updatedAt: string; // ISO date-time
};

/* ---------- sample data ---------- */

export const SAMPLE_SET_UP_HEADS: SetUpHead[] = [
    { id: 31, name: 'Mark Reyes', phase: 'fabrication', email: 'mark.reyes@gr3ats.com' },
    { id: 32, name: 'Paolo Garcia', phase: 'fabrication', email: 'paolo.garcia@gr3ats.com' },
    { id: 41, name: 'Jun Cruz', phase: 'installation', email: 'jun.cruz@gr3ats.com' },
    { id: 42, name: 'Liza Ramos', phase: 'installation', email: null },
];
