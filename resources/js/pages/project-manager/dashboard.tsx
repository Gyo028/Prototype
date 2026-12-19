import { Head } from '@inertiajs/react';
import PmDashboard from '@/components/project-manager/dashboard/pm-dashboard';
import type { PmDashboardProps } from '@/components/project-manager/dashboard/pm-dashboard';
import ProjectManagerLayout from '@/layouts/project-manager-layout';

export default function Dashboard(props: PmDashboardProps) {
    return (
        <ProjectManagerLayout>
            <Head title="Dashboard" />
            <PmDashboard {...props} />
        </ProjectManagerLayout>
    );
}
