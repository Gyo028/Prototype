import ProjectRequestDetail from '@/components/project-manager/project-request-detail';
import type { RequestPageProps } from '@/components/project-manager/project-request-detail';
import ProjectManagerLayout from '@/layouts/project-manager-layout';

export default function ServiceRequestShow(props: RequestPageProps) {
    return (
        <ProjectManagerLayout>
            {/* Keyed by request so the tab and pop-up reset when another request opens. */}
            <ProjectRequestDetail key={props.request.id} {...props} />
        </ProjectManagerLayout>
    );
}
