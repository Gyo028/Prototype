import { Head } from '@inertiajs/react';
import ProjectRequestReview from '@/components/project-manager/project-request-review';
import type { RequestRow } from '@/components/project-manager/project-request-review';
import ProjectManagerLayout from '@/layouts/project-manager-layout';

type Props = {
    /** One row per service request, newest first. */
    requests: RequestRow[];
};

export default function ServiceRequests({ requests }: Props) {
    return (
        <ProjectManagerLayout>
            <Head title="Service Requests" />

            <ProjectRequestReview requests={requests} />
        </ProjectManagerLayout>
    );
}
