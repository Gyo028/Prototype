import BillingBill from '@/components/project-manager/billing/billing-bill';
import type { BillPageProps } from '@/components/project-manager/billing/billing-bill';
import ProjectManagerLayout from '@/layouts/project-manager-layout';

export default function BillingBillPage(props: BillPageProps) {
    return (
        <ProjectManagerLayout>
            {/* Keyed by bill so the pop-ups and forms reset when another bill opens. */}
            <BillingBill key={props.bill.id} {...props} />
        </ProjectManagerLayout>
    );
}
