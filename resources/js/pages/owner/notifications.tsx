import { Head } from '@inertiajs/react';
import ComingSoon from '@/components/dashboard/coming-soon';
import OwnerLayout from '@/layouts/owner-layout';

export default function Notifications() {
    return (
        <OwnerLayout>
            <Head title="Notifications" />
            <ComingSoon title="Notifications" description="In-system notifications are coming soon. Updates are sent to your email for now." />
        </OwnerLayout>
    );
}
