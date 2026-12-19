import { Head } from '@inertiajs/react';
import ProjectFolder from '@/components/customer/project-folder';
import type { ReviewInfo } from '@/components/customer/review-panel';
import type {
    ConsultationInfo,
    ConsultationRules,
    ContractInfo,
    DesignInfo,
    ExecutionInfo,
    NextAction,
    OcularVisitInfo,
    FinalBillBar,
    PaidReservationFee,
    ProjectDetail,
    ReservationFeeCard,
    Step,
    StepKey,
} from '@/components/customer/project-types';
import CustomerLayout from '@/layouts/customer-layout';

type Props = {
    project: ProjectDetail;
    steps: Step[];
    currentStep: StepKey;
    nextAction: NextAction;
    reservationFee: ReservationFeeCard;
    paidReservationFee: PaidReservationFee;
    finalBill: FinalBillBar;
    // Deferred unless it is the current step's (see ProjectController::show).
    consultation?: ConsultationInfo;
    ocularVisit?: OcularVisitInfo;
    design?: DesignInfo;
    contract?: ContractInfo;
    execution?: ExecutionInfo;
    availableSlots?: Record<string, string[]>;
    rules?: ConsultationRules;
    review?: ReviewInfo | null;
};

export default function ProjectShow(props: Props) {
    return (
        <CustomerLayout>
            <Head title={props.project.title} />
            <ProjectFolder {...props} />
        </CustomerLayout>
    );
}
