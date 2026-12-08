import BillingProject from '@/components/project-manager/billing/billing-project';
import type { ProjectBilling } from '@/components/project-manager/billing/billing-project';
import ProjectManagerLayout from '@/layouts/project-manager-layout';

export default function BillingProjectPage({ project }: { project: ProjectBilling }) {
    return (
        <ProjectManagerLayout>
            <BillingProject project={project} />
        </ProjectManagerLayout>
    );
}
