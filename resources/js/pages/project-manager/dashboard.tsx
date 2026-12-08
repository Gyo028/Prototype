import { Head } from '@inertiajs/react';
import ComingSoon from '@/components/dashboard/coming-soon';
import ProjectManagerLayout from '@/layouts/project-manager-layout';

export default function Dashboard() {
    return (
        <ProjectManagerLayout>
            <Head title="Project Manager Dashboard" />
            <ComingSoon title="Project Manager Dashboard" description="An overview of the business. Coming soon." />
        </ProjectManagerLayout>
    );
}
