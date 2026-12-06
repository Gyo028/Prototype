import { Head } from '@inertiajs/react';
import ProjectList from '@/components/project-manager/project-list';
import type { ProjectRow } from '@/components/project-manager/project-list';
import OwnerLayout from '@/layouts/owner-layout';

/** Owner > Projects: the Project Manager's table, read-only, with who handles each project. */
export default function Projects({ projects }: { projects: ProjectRow[] }) {
    return (
        <OwnerLayout>
            <Head title="Projects" />
            <ProjectList
                projects={projects}
                basePath="/owner/projects"
                description="Every project, newest first, with who handles it. Open one to see its finished steps."
                attentionLabel="Waiting for you"
                emptyAttention="No design proposals are waiting for your review."
            />
        </OwnerLayout>
    );
}
