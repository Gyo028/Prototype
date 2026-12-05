import { BillLinkCard, peso } from '@/components/project-manager/billing/billing-parts';
import { CompletedNotice, StepIntro, WaitingNotice } from '@/components/project-manager/steps/step-ui';
import type { StepProps } from '@/components/project-manager/steps/step-ui';
import { waitingReason } from '@/data/project-manager/projects';

/*
 * Ocular Visit > Reservation Fee. After the consultation the customer pays the reservation
 * fee. Its payment is verified (or a cash or cheque payment recorded) on the bill's page in
 * Billing & Payments; this part shows the bill and links there. Once it is paid, the event
 * date is confirmed and the customer can book the ocular visit.
 */
export default function ReservationFeeStep({ project }: StepProps) {
    const card = project.billCards?.find((b) => b.kind === 'reservation_fee');
    const waiting = waitingReason(project, 'reservationFee');

    return (
        <>
            <StepIntro title="Reservation Fee">Verify the reservation fee in Billing &amp; Payments. Once it is paid, the customer can book the ocular visit.</StepIntro>

            <div className="grid gap-3">
                {project.reservationFee.paid ? (
                    <CompletedNotice>
                        <b>The reservation fee ({peso(project.reservationFee.amount)}) is paid.</b> The event date is confirmed and the customer was asked to book the
                        ocular visit.
                    </CompletedNotice>
                ) : (
                    waiting && card?.state !== 'under_review' && (
                        <WaitingNotice>
                            <b>{waiting}</b>
                        </WaitingNotice>
                    )
                )}
                {card ? (
                    <BillLinkCard bill={card} />
                ) : (
                    <p className="text-sm text-ink">
                        Reservation fee billed: <b>{peso(project.reservationFee.amount)}</b>
                    </p>
                )}
            </div>
        </>
    );
}
