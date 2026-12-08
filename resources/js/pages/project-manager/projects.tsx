import { Head } from '@inertiajs/react';
import ProjectList from '@/components/project-manager/project-list';
import type { ProjectRow } from '@/components/project-manager/project-list';
import ProjectManagerLayout from '@/layouts/project-manager-layout';

type Props = {
    /** One row per project, newest first. */
    projects: ProjectRow[];
};

export default function Projects({ projects }: Props) {
    return (
        <ProjectManagerLayout>
            <Head title="Projects" />

            <ProjectList projects={projects} />
        </ProjectManagerLayout>
    );
}
