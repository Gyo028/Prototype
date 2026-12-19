import { Head } from '@inertiajs/react';
import ProjectList from '@/components/bookkeeper/project-list';
import type { ProjectFilter, ProjectPage } from '@/components/bookkeeper/types';
import BookkeeperLayout from '@/layouts/bookkeeper-layout';

type Props = {
    list: ProjectPage;
    counts: Record<ProjectFilter, number>;
    query: { q: string; filter: ProjectFilter };
};

export default function Projects(props: Props) {
    return (
        <BookkeeperLayout>
            <Head title="Projects" />
            <ProjectList {...props} />
        </BookkeeperLayout>
    );
}
