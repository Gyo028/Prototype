import { Head } from '@inertiajs/react';
import ComingSoon from '@/components/dashboard/coming-soon';
import OwnerLayout from '@/layouts/owner-layout';

export default function Dashboard() {
    return (
        <OwnerLayout>
            <Head title="Owner Dashboard" />
            <ComingSoon title="Owner Dashboard" description="An overview of the business. Coming soon." />
        </OwnerLayout>
    );
}
