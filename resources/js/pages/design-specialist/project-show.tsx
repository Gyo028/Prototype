import { Head } from '@inertiajs/react';
import ProjectPage from '@/components/design-specialist/project-page';
import type { ConsultationData, CopyFrom, OcularVisitData, ProjectHeader, ProposalPage, RequestDetailsData, VersionDetail } from '@/components/design-specialist/types';
import DesignSpecialistLayout from '@/layouts/design-specialist-layout';

type Props = {
    project: ProjectHeader;
    proposal: ProposalPage;
    copyFrom?: CopyFrom;
    requestDetails?: RequestDetailsData;
    consultation?: ConsultationData;
    ocularVisit?: OcularVisitData;
    versionDetail?: VersionDetail | null;
};

export default function ProjectShow(props: Props) {
    return (
        <DesignSpecialistLayout>
            <Head title={`${props.project.code} · ${props.project.title}`} />
            <ProjectPage {...props} />
        </DesignSpecialistLayout>
    );
}
