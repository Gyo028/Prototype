import { Head } from '@inertiajs/react';
import RequestSummary from '@/components/customer/request-summary';
import type { RequestDetail, RequestLayout } from '@/components/customer/project-types';
import CustomerLayout from '@/layouts/customer-layout';

type Props = {
    request: RequestDetail;
    layout: RequestLayout | null;
    isProject: boolean;
};

export default function RequestSummaryPage(props: Props) {
    return (
        <CustomerLayout>
            <Head title={`Your request · ${props.request.code}`} />
            <RequestSummary {...props} />
        </CustomerLayout>
    );
}
