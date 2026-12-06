import ProjectRequestDetail from '@/components/project-manager/project-request-detail';
import type { RequestPageProps } from '@/components/project-manager/project-request-detail';
import OwnerLayout from '@/layouts/owner-layout';

/** Owner > Projects > a project > View project details: the original request, read-only. */
export default function ProjectRequest(props: RequestPageProps) {
    return (
        <OwnerLayout>
            <ProjectRequestDetail {...props} />
        </OwnerLayout>
    );
}
