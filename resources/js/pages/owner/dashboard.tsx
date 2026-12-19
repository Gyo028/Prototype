import { Head } from '@inertiajs/react';
import OwnerDashboard from '@/components/owner/dashboard/owner-dashboard';
import type { DashboardProps } from '@/components/owner/dashboard/owner-dashboard';
import OwnerLayout from '@/layouts/owner-layout';

export default function Dashboard(props: DashboardProps) {
    return (
        <OwnerLayout>
            <Head title="Dashboard" />
            <OwnerDashboard {...props} />
        </OwnerLayout>
    );
}
