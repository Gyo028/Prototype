import { Head } from '@inertiajs/react';
import BillingList from '@/components/project-manager/billing/billing-list';
import type { BillingRow } from '@/components/project-manager/billing/billing-list';
import ProjectManagerLayout from '@/layouts/project-manager-layout';

export default function BillingPaymentsPage({ projects }: { projects: BillingRow[] }) {
    return (
        <ProjectManagerLayout>
            <Head title="Billing & Payments" />
            <BillingList projects={projects} />
        </ProjectManagerLayout>
    );
}
