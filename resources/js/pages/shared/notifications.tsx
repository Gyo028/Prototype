import { Head } from '@inertiajs/react';
import ComingSoon from '@/components/dashboard/coming-soon';
import RoleLayout from '@/layouts/role-layout';

/** Notifications, for every role: a placeholder until in-system notifications are built. */
export default function Notifications() {
    return (
        <RoleLayout>
            <Head title="Notifications" />
            <ComingSoon title="Notifications" description="In-system notifications are coming soon. Updates are sent to your email for now." />
        </RoleLayout>
    );
}
