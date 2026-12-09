import { Head, Link, usePage } from '@inertiajs/react';
import { AlertCircle, AlertTriangle, ArrowLeft, ArrowRight, ArrowUpRight, Ban, CalendarClock, Check, CheckCircle2, ChevronDown, Clock, Lock, X, XCircle } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { DangerButton, GoldButton, Panel, Pill, cx } from '@/components/dashboard/ui';
import { peso } from '@/components/project-manager/billing/billing-parts';
import MoveEventDialog from '@/components/project-manager/move-event-dialog';
import CompletedStep, { CancelProjectForm, projectStatusTone, unpaidFinalBill } from '@/components/project-manager/project-status';
import { RequestDetails, formatDate } from '@/components/project-manager/request-details';
import ConsultationStep from '@/components/project-manager/steps/consultation-step';
import ContractStep from '@/components/project-manager/steps/contract-step';
import DesignAssignmentStep from '@/components/project-manager/steps/design-assignment-step';
import DesignProposalStep from '@/components/project-manager/steps/design-proposal-step';
import ExecutionStep from '@/components/project-manager/steps/execution-step';
import PaymentsStep from '@/components/project-manager/steps/payments-step';
import ReservationFeeStep from '@/components/project-manager/steps/reservation-fee-step';
import SiteAssessmentStep from '@/components/project-manager/steps/site-assessment-step';
import { PROJECTS_URL } from '@/components/project-manager/steps/step-ui';
import type { StepProps } from '@/components/project-manager/steps/step-ui';
import { SAMPLE_SET_UP_HEADS } from '@/data/project-manager/execution';
import type { SetUpHead } from '@/data/project-manager/execution';
import {
    SAMPLE_SPECIALISTS,
    STEPS,
    activeStep,
    executionStatus,
    getSampleProject,
    isNotProceeding,
    isStepComplete,
    projectStatus,
    saveSampleProject,
    stepStates,
    waitingReason,
} from '@/data/project-manager/projects';
import type { DesignSpecialist, PartKey, Project, StepKey, StepState } from '@/data/project-manager/projects';

type StepDef = (typeof STEPS)[number];
import { requestTitle } from '@/data/project-manager/project-requests';

/*
 * Project Manager > Projects > one project.
 *
 * Laid out like the customer's project page, in one container:
 *  - the header: codes, title, customer, date and status, with "View request"; beside it a
 *    band with what to do now (or a link back to the current step when viewing another)
 *  - the seven steps in a row grouped by phase (a scrollable strip on phones)
 *  - the selected step. Some steps hold two parts, one under the other:
 *    Ocular Visit = Reservation Fee + Site Assessment, Design = Design Assignment + Design
 *    Proposal, Contract = Contract + Payments.
 * A step (and a part inside it) opens once the one before it is complete.
 */

const stateLabel: Record<StepState, string> = {
    done: 'Completed',
    skipped: 'Not required',
    current: 'Needs action',
    waiting: 'Waiting',
    locked: 'Locked',
    closed: 'Closed',
};

const PART_TITLES: Record<PartKey, string> = {
    consultation: 'Consultation',
    reservationFee: 'Reservation Fee',
    siteAssessment: 'Site Assessment',
    designAssignment: 'Design Specialist',
    designProposal: 'Proposal',
    contract: 'Contract',
    payments: 'Payments',
    fabrication: 'Fabrication',
    installation: 'Installation',
    completed: 'Completed',
};

/** A delivery-only custom project calls its installation step Delivery. */
const isDelivery = (project: Project) => project.requestType === 'custom' && project.siteScope === 'delivery';
const stepTitle = (key: string, title: string, delivery: boolean) => (delivery && key === 'installation' ? 'Delivery' : title);

/** Parts connected to the backend. With real data, any other part shows a notice instead of a form. */
const CONNECTED_PARTS: PartKey[] = ['consultation', 'reservationFee', 'siteAssessment', 'designAssignment', 'designProposal', 'contract', 'payments', 'fabrication', 'installation'];

/** A step is connected when at least one of its parts is (Completed is a summary of the others). */
const stepConnected = (key: StepKey) =>
    key === 'completed' || ((STEPS.find((s) => s.key === key)?.parts as readonly PartKey[] | undefined)?.some((p) => CONNECTED_PARTS.includes(p)) ?? false);

/** Shown in place of a step or part that is not connected to the database yet. */
function NotConnected({ title }: { title: string }) {
    return (
        <div className="flex items-start gap-3 rounded-xl border border-dashed border-black/15 bg-neutral-50 p-4 text-sm text-ink-soft">
            <Lock className="mt-0.5 size-4 shrink-0" />
            <p>
                <b className="text-ink">{title}</b> is not connected to the database yet.
            </p>
        </div>
    );
}

// A cancelled project's Completed step stays open so its status history can be seen.
const canOpen = (state: StepState, key?: StepKey) => state !== 'locked' && (state !== 'closed' || key === 'completed');

/** Shown in place of a part that cannot be opened yet. */
function LockedPart({ title, after }: { title: string; after: string }) {
    return (
        <div className="flex items-start gap-3 rounded-xl border border-dashed border-black/15 bg-neutral-50 p-4 text-sm text-ink-soft">
            <Lock className="mt-0.5 size-4 shrink-0" />
            <p>
                <b className="text-ink">{title}</b> opens once the {after.toLowerCase()} is done.
            </p>
        </div>
    );
}

type Props = {
    /** Sent by the controller. Leave it out to use the sample data. */
    project?: Project;
    specialists?: DesignSpecialist[];
    setUpHeads?: SetUpHead[];
    /** Used to find the sample project while the backend is not ready. */
    projectId: number;
};

export default function ProjectWizard({ project: serverProject, specialists, setUpHeads, projectId }: Props) {
    const { props } = usePage();
    const managerName = props.auth?.user?.name ?? 'Project Manager';

    const usingSample = serverProject === undefined;
    const [sampleProject, setSampleProject] = useState(() => getSampleProject(projectId));
    const project = serverProject ?? sampleProject;

    const [selected, setSelected] = useState<StepKey>(() => (project ? (activeStep(project) ?? 'completed') : 'consultation'));
    const [showDetails, setShowDetails] = useState(false);
    const [cancelling, setCancelling] = useState(false);
    const [movingEvent, setMovingEvent] = useState(false);

    if (!project) {
        return (
            <Panel className="text-center">
                <p className="mb-3 text-ink">This project could not be found.</p>
                <Link href={PROJECTS_URL} className="font-semibold text-gold-dark underline">
                    Back to Projects
                </Link>
            </Panel>
        );
    }

    const states = stepStates(project);
    const status = projectStatus(project);
    const notProceeding = isNotProceeding(project);
    const heads = setUpHeads ?? SAMPLE_SET_UP_HEADS;
    // Move event date and Cancel Project: from after the consultation until the end of the event
    // day, while the project is open (the server sends the window; the sample data has none).
    const unpaid = unpaidFinalBill(project);
    const canMove = !usingSample && Boolean(project.canChangeEvent);
    const canCancel = usingSample ? !notProceeding && executionStatus(project) === null : Boolean(project.canChangeEvent);

    const selectedIndex = STEPS.findIndex((s) => s.key === selected);
    const nextStep = STEPS[selectedIndex + 1];
    const canGoNext = nextStep !== undefined && canOpen(states[nextStep.key], nextStep.key);

    // Sample mode: save to the in-memory store so the Projects list sees the change too.
    const onSaved = (updated: Project) => {
        saveSampleProject(updated);
        setSampleProject(updated);
    };

    const stepProps: StepProps = { project, usingSample, managerName, onSaved };

    /** A part of the selected step: shown only once the part before it is complete. */
    const part = (key: PartKey, before: PartKey | null, content: ReactNode) => (
        <div key={key} className="border-b border-black/10 pb-6 last:border-0 last:pb-0">
            {before && !isStepComplete(project, before) ? (
                <LockedPart title={stepTitle(key, PART_TITLES[key], isDelivery(project))} after={stepTitle(before, PART_TITLES[before], isDelivery(project))} />
            ) : !usingSample && !CONNECTED_PARTS.includes(key) ? (
                <NotConnected title={stepTitle(key, PART_TITLES[key], isDelivery(project))} />
            ) : (
                content
            )}
        </div>
    );

    const ocularNotRequired = project.consultation?.ocularVisit.required === false;

    const activeKey = activeStep(project);
    const viewingOther = activeKey !== null && selected !== activeKey;
    const custom = project.requestType === 'custom';
    const dateText = custom && project.endDate && project.endDate !== project.eventDate
        ? `${formatDate(project.eventDate)} – ${formatDate(project.endDate)}`
        : formatDate(project.eventDate);

    return (
        <div className="mx-auto w-full max-w-[1150px]">
            <Head title={`${project.code} · Projects`} />

            <Link href={PROJECTS_URL} className="mb-4 inline-flex items-center gap-1.5 text-sm font-bold text-gold-dark hover:underline">
                <ArrowLeft className="size-4" /> Projects
            </Link>

            {canMove && <MoveEventDialog open={movingEvent} onClose={() => setMovingEvent(false)} project={project} usingSample={usingSample} />}

            {cancelling && canCancel && <CancelProjectForm {...stepProps} setUpHeads={heads} onClose={() => setCancelling(false)} />}

            {/* One container: the header, the steps, then the selected step. overflow-clip keeps sticky bars working. */}
            <section className="overflow-clip rounded-2xl border border-black/10 bg-white shadow-sm">
                {/* Three columns: the details, where things stand, then the actions (phones: stacked). */}
                <div className="flex flex-col border-b border-black/10 md:flex-row md:items-stretch">
                    <div className="min-w-0 px-4 py-4 sm:px-5 md:w-[42%] md:shrink-0 lg:px-6">
                        {/* The request code opens the request (the sample data has none: a Details toggle instead). */}
                        <p className="text-xs font-semibold tracking-wide text-ink-soft uppercase">
                            {project.code} ·{' '}
                            {project.requestId ? (
                                <Link
                                    href={`/project-manager/service-requests/${project.requestId}`}
                                    title="View request"
                                    className="inline-flex items-center gap-0.5 text-gold-dark underline-offset-2 hover:underline"
                                >
                                    {project.requestCode ?? 'Request'} <ArrowUpRight className="size-3" />
                                </Link>
                            ) : (
                                <button
                                    type="button"
                                    onClick={() => setShowDetails((v) => !v)}
                                    aria-expanded={showDetails}
                                    className="inline-flex items-center gap-0.5 text-gold-dark uppercase hover:underline"
                                >
                                    Request details <ChevronDown className={cx('size-3 transition-transform', showDetails && 'rotate-180')} />
                                </button>
                            )}{' '}
                            · {custom ? 'Custom' : 'Standard'}
                        </p>
                        <h1 className="mt-1 text-xl font-bold break-words text-ink sm:text-2xl">{requestTitle(project)}</h1>
                        <p className="mt-0.5 text-sm break-words text-ink-soft">
                            {project.customer.name} · {dateText}
                        </p>
                        {project.eventMove && (
                            <p className="mt-0.5 text-xs break-words text-ink-soft">
                                Moved from {project.eventMove.from}: {project.eventMove.reason}
                            </p>
                        )}
                        <div className="mt-2 flex flex-wrap gap-1.5">
                            <Pill tone={projectStatusTone[status]} className="whitespace-nowrap">
                                {status}
                            </Pill>
                            {project.onHold && <Pill tone="yellow">On hold</Pill>}
                            {unpaid && (
                                <Pill tone={unpaid.state === 'overdue' ? 'red' : 'yellow'} className="whitespace-nowrap">
                                    {unpaid.state === 'overdue' ? 'Overdue' : 'Unpaid'}
                                </Pill>
                            )}
                        </div>
                    </div>
                    <StatusBand
                        project={project}
                        states={states}
                        activeKey={activeKey}
                        viewing={viewingOther ? STEPS[selectedIndex] : null}
                        onBack={() => activeKey && setSelected(activeKey)}
                    />
                    {(canMove || (canCancel && !cancelling)) && (
                        <div className="grid grid-cols-2 gap-2 border-t border-black/10 px-4 py-3 sm:px-5 md:flex md:w-auto md:shrink-0 md:flex-col md:justify-center md:border-t-0 md:border-l md:px-5">
                            {canMove && (
                                <button
                                    type="button"
                                    onClick={() => setMovingEvent(true)}
                                    className={cx(
                                        'inline-flex items-center justify-center gap-1.5 rounded-lg border border-gold bg-white px-3 py-2 text-sm font-bold whitespace-nowrap text-ink hover:bg-gold/10 md:py-1.5',
                                        !(canCancel && !cancelling) && 'col-span-2',
                                    )}
                                >
                                    <CalendarClock className="size-4" /> Move event date
                                </button>
                            )}
                            {canCancel && !cancelling && (
                                <DangerButton onClick={() => setCancelling(true)} className={cx('w-full justify-center whitespace-nowrap md:py-1.5', !canMove && 'col-span-2')}>
                                    <Ban className="size-4" /> Cancel Project
                                </DangerButton>
                            )}
                        </div>
                    )}
                </div>

                {showDetails && !project.requestId && (
                    <div className="border-b border-black/10 p-4 sm:p-5">
                        <RequestDetails request={project} />
                    </div>
                )}

                <div className="border-b border-black/10 bg-black/[0.015]">
                    <StepStrip states={states} selected={selected} notProceeding={notProceeding} onSelect={setSelected} delivery={isDelivery(project)} />
                    <StepRow states={states} selected={selected} notProceeding={notProceeding} onSelect={setSelected} delivery={isDelivery(project)} />
                </div>

                {/* The selected step */}
                <div className="min-w-0 p-4 sm:p-5 lg:p-6">
                    {!usingSample && !stepConnected(selected) ? (
                        <NotConnected title={STEPS[selectedIndex].title} />
                    ) : (
                        <div className="grid gap-6">
                            {selected === 'consultation' && <ConsultationStep key={project.id} {...stepProps} />}

                            {selected === 'ocularVisit' && (
                                <>
                                    {part('reservationFee', null, <ReservationFeeStep key={project.id} {...stepProps} />)}
                                    {part(
                                        'siteAssessment',
                                        'reservationFee',
                                        ocularNotRequired ? (
                                            <p className="rounded-xl border border-black/10 p-4 text-sm text-ink-soft">
                                                <b className="text-ink">Site Assessment:</b> not required. No ocular visit was needed for this project.
                                            </p>
                                        ) : (
                                            <SiteAssessmentStep key={project.id} {...stepProps} />
                                        ),
                                    )}
                                </>
                            )}

                            {selected === 'design' && (
                                <>
                                    {part(
                                        'designAssignment',
                                        null,
                                        <DesignAssignmentStep key={project.id} {...stepProps} specialists={specialists ?? SAMPLE_SPECIALISTS} />,
                                    )}
                                    {part('designProposal', 'designAssignment', <DesignProposalStep key={project.id} {...stepProps} />)}
                                </>
                            )}

                            {selected === 'contract' && (
                                <>
                                    {part('contract', null, <ContractStep key={project.id} {...stepProps} />)}
                                    {part('payments', null, <PaymentsStep key={project.id} {...stepProps} />)}
                                </>
                            )}

                            {selected === 'fabrication' && (
                                <ExecutionStep key={`${project.id}-fabrication`} {...stepProps} setUpHeads={heads} phaseKey="fabrication" />
                            )}
                            {selected === 'installation' && (
                                <ExecutionStep key={`${project.id}-installation`} {...stepProps} setUpHeads={heads} phaseKey="installation" />
                            )}

                            {selected === 'completed' && <CompletedStep key={project.id} {...stepProps} />}
                        </div>
                    )}

                    {/* Move on once the next step is unlocked */}
                    {canGoNext && (
                        <div className="mt-6 flex justify-end border-t border-black/10 pt-4">
                            <GoldButton onClick={() => setSelected(nextStep.key)}>
                                Next: {stepTitle(nextStep.key, nextStep.title, isDelivery(project))} <ArrowRight className="size-4" />
                            </GoldButton>
                        </div>
                    )}
                </div>
            </section>
        </div>
    );
}

/* ---------------- Header band and steps ---------------- */

/** Beside the title: what to do now on the current step, or a link back to it from another step. */
function StatusBand({
    project,
    states,
    activeKey,
    viewing,
    onBack,
}: {
    project: Project;
    states: Record<StepKey, StepState>;
    activeKey: StepKey | null;
    viewing: StepDef | null;
    onBack: () => void;
}) {
    const closed = isNotProceeding(project) || executionStatus(project) === 'Cancelled' || project.statusName === 'Cancelled';
    const completed = !closed && activeKey === null;
    const active = activeKey ? STEPS.find((st) => st.key === activeKey) : undefined;
    const part = (active?.parts as readonly PartKey[] | undefined)?.find((x) => !isStepComplete(project, x));
    const reason = part ? waitingReason(project, part) : null;
    // Completed with the final bill still to be paid: yellow while unpaid or to verify, red once overdue or disputed.
    const bill = completed ? unpaidFinalBill(project) : null;
    const billRed = bill?.state === 'overdue' || bill?.state === 'disputed';
    const yourTurn = (active !== undefined && states[active.key] === 'current') || bill?.state === 'under_review';

    const tone = viewing
        ? 'border-black/15 bg-black/[0.03]'
        : closed || billRed
          ? 'border-red-300 bg-red-50'
          : bill
            ? 'border-gold bg-gold/10'
            : completed
              ? 'border-green-300 bg-green-50'
              : yourTurn
                ? 'border-gold bg-gold/10'
                : 'border-black/15 bg-black/[0.03]';
    const Icon = closed ? XCircle : billRed ? AlertTriangle : bill ? AlertCircle : completed ? CheckCircle2 : yourTurn ? AlertCircle : Clock;

    let label = 'Where things stand';
    let title = '';
    let detail = '';
    if (closed) {
        title = isNotProceeding(project) ? 'This project will not proceed' : 'This project was cancelled';
        detail = (isNotProceeding(project) ? project.consultation?.decisionReason : project.statusUpdates.at(-1)?.remarks) ?? 'The remaining steps are closed.';
    } else if (bill) {
        label = bill.state === 'under_review' ? 'What to do now' : 'Where things stand';
        title = {
            unpaid: 'Completed · Final bill unpaid',
            overdue: 'Completed · Final bill overdue',
            under_review: 'Completed · Verify the final bill payment',
            disputed: 'Completed · Final bill disputed',
            paid: 'Project completed',
        }[bill.state];
        detail =
            bill.state === 'overdue'
                ? `${peso(bill.amount)} was due ${formatDate(bill.dueDate)}.`
                : bill.state === 'under_review'
                  ? 'The customer submitted a payment. Open the bill to verify it.'
                  : bill.state === 'disputed'
                    ? 'The customer disputed the final bill. Open the bill to resolve it.'
                    : `${peso(bill.amount)} due by ${formatDate(bill.dueDate)}.`;
    } else if (completed) {
        title = 'Project completed';
        detail = 'Every step is done.';
    } else if (active) {
        const partTitle = stepTitle(part ?? active.key, part ? PART_TITLES[part] : active.title, isDelivery(project));
        label = yourTurn ? 'What to do now' : 'Where things stand';
        title = yourTurn ? partTitle : `Waiting · ${partTitle}`;
        detail = reason ?? 'Open the step below to continue.';
    }

    return (
        <div className={cx('flex min-w-0 flex-1 border-t-[3px] px-4 py-3 sm:px-5 md:border-t-0 md:border-l-[3px] lg:px-6', tone)}>
            {viewing && active ? (
                <button type="button" onClick={onBack} className="group flex min-w-0 flex-1 items-center justify-between gap-3 text-left">
                    <span className="min-w-0">
                        <span className="block text-[11px] font-bold tracking-wide text-ink-soft uppercase">You&apos;re viewing {stepTitle(viewing.key, viewing.title, isDelivery(project))}</span>
                        <span className="block text-sm text-ink-soft">
                            Now at: <span className="font-bold text-ink group-hover:underline">{stepTitle(active.key, active.title, isDelivery(project))}</span>
                            {yourTurn && part && <span className="text-ink"> · {PART_TITLES[part]}</span>}
                        </span>
                    </span>
                    <ArrowRight className="size-5 shrink-0 text-gold-dark" />
                </button>
            ) : (
                <div className="flex min-w-0 flex-1 items-start gap-3 md:items-center">
                    <Icon className={cx('mt-0.5 size-5 shrink-0 md:mt-0', closed || billRed ? 'text-red-600' : bill ? 'text-gold-dark' : completed ? 'text-green-700' : yourTurn ? 'text-gold-dark' : 'text-ink-soft')} />
                    <div className="min-w-0">
                        <p className="text-[11px] font-bold tracking-wide text-ink-soft uppercase">{label}</p>
                        <p className="font-bold break-words text-ink">{title}</p>
                        <p className="text-sm break-words text-ink-soft">{detail}</p>
                    </div>
                </div>
            )}
        </div>
    );
}

const PHASES: { label: string; keys: StepKey[] }[] = [
    { label: 'Planning', keys: ['consultation', 'ocularVisit', 'design', 'contract'] },
    { label: 'Execution', keys: ['fabrication', 'installation'] },
    { label: 'Closing', keys: ['completed'] },
];

type StepsProps = { states: Record<StepKey, StepState>; selected: StepKey; notProceeding: boolean; onSelect: (k: StepKey) => void; delivery: boolean };

const openable = (state: StepState, key: StepKey, notProceeding: boolean) => canOpen(state, key) && !(state === 'closed' && notProceeding);

/** Medium screens and up: the steps in a row, grouped by phase. */
function StepRow({ states, selected, notProceeding, onSelect, delivery }: StepsProps) {
    const columns = { gridTemplateColumns: `repeat(${STEPS.length}, minmax(0, 1fr))` };
    const passed = (key: StepKey | undefined) => key !== undefined && (states[key] === 'done' || states[key] === 'skipped');

    return (
        <nav aria-label="Project steps" className="hidden px-3 pt-3 pb-2 md:block lg:px-4">
            <div className="grid" style={columns}>
                {PHASES.map((g) => (
                    <p
                        key={g.label}
                        style={{ gridColumn: `span ${g.keys.length}` }}
                        className="mx-2 mb-1 border-b border-black/10 pb-1 text-center text-[11px] font-bold tracking-wide text-ink-soft uppercase"
                    >
                        {g.label}
                    </p>
                ))}
            </div>
            <ol className="grid" style={columns}>
                {STEPS.map((step, i) => {
                    const state = states[step.key];
                    const open = openable(state, step.key, notProceeding);
                    const active = step.key === selected;
                    return (
                        <li key={step.key} className="relative">
                            {i > 0 && (
                                <span aria-hidden className={cx('absolute left-0 h-0.5 w-1/2', passed(STEPS[i - 1].key) ? 'bg-green-300' : 'bg-black/10')} style={{ top: 23 }} />
                            )}
                            {i < STEPS.length - 1 && (
                                <span aria-hidden className={cx('absolute right-0 h-0.5 w-1/2', passed(step.key) ? 'bg-green-300' : 'bg-black/10')} style={{ top: 23 }} />
                            )}
                            <button
                                type="button"
                                disabled={!open}
                                aria-pressed={active}
                                aria-current={state === 'current' ? 'step' : undefined}
                                onClick={() => onSelect(step.key)}
                                className={cx(
                                    'relative mx-auto flex w-full flex-col items-center gap-1 rounded-xl px-1 pt-2 pb-2 text-center transition',
                                    active && 'bg-gold/15 ring-1 ring-gold/60',
                                    !active && open && 'hover:bg-black/[0.04]',
                                    !open && 'cursor-not-allowed',
                                )}
                            >
                                <StepIcon state={state} number={i + 1} />
                                <span className={cx('text-xs leading-tight font-bold lg:text-sm', open ? 'text-ink' : 'text-ink-soft/70')}>{stepTitle(step.key, step.title, delivery)}</span>
                                <span className="text-[11px] leading-tight text-ink-soft">{stateLabel[state]}</span>
                            </button>
                        </li>
                    );
                })}
            </ol>
        </nav>
    );
}

/** Phones: the steps as a scrollable row that keeps the selected step in view. */
function StepStrip({ states, selected, notProceeding, onSelect, delivery }: StepsProps) {
    const navRef = useRef<HTMLElement>(null);

    useEffect(() => {
        const nav = navRef.current;
        const button = nav?.querySelector<HTMLElement>('[aria-pressed="true"]');
        if (!nav || !button) return;
        nav.scrollTo({ left: button.offsetLeft - (nav.clientWidth - button.offsetWidth) / 2, behavior: 'smooth' });
    }, [selected]);

    return (
        <nav ref={navRef} aria-label="Project steps" className="overflow-x-auto p-3 md:hidden">
            <ol className="flex min-w-max items-center gap-1">
                {STEPS.map((step, i) => {
                    const state = states[step.key];
                    const open = openable(state, step.key, notProceeding);
                    const active = step.key === selected;
                    return (
                        <li key={step.key} className="flex items-center gap-1">
                            <button
                                type="button"
                                disabled={!open}
                                aria-pressed={active}
                                aria-label={`${i + 1}. ${stepTitle(step.key, step.title, delivery)} (${stateLabel[state]})`}
                                onClick={() => onSelect(step.key)}
                                className={cx('flex flex-col items-center gap-1 rounded-lg px-1.5 py-1', active && 'bg-gold/15', !open && 'cursor-not-allowed')}
                            >
                                <StepIcon state={state} number={i + 1} />
                                <span className={cx('text-[11px] font-semibold whitespace-nowrap', active ? 'text-ink' : 'text-ink-soft')}>{stepTitle(step.key, step.title, delivery)}</span>
                            </button>
                            {i < STEPS.length - 1 && <span aria-hidden className="h-0.5 w-3 bg-black/10" />}
                        </li>
                    );
                })}
            </ol>
        </nav>
    );
}

function StepIcon({ state, number }: { state: StepState; number: number }) {
    const base = 'relative z-10 flex size-8 shrink-0 items-center justify-center rounded-full text-xs font-bold';

    switch (state) {
        case 'done':
        case 'skipped':
            return (
                <span className={cx(base, 'bg-green-100 text-green-700')}>
                    <Check className="size-4" />
                </span>
            );
        case 'current':
            return <span className={cx(base, 'bg-gold text-white ring-4 ring-gold/20')}>{number}</span>;
        case 'waiting':
            return (
                <span className={cx(base, 'border border-sky-300 bg-sky-50 text-sky-700')}>
                    <Clock className="size-4" />
                </span>
            );
        case 'closed':
            return (
                <span className={cx(base, 'bg-red-100 text-red-700')}>
                    <X className="size-4" />
                </span>
            );
        default:
            return (
                <span className={cx(base, 'border border-black/10 bg-white text-ink-soft/70')}>
                    <Lock className="size-3.5" />
                </span>
            );
    }
}

