import { Head } from '@inertiajs/react';
import OwnerProjectPage from '@/components/owner/project-page';
import type { OwnerProjectProps } from '@/components/owner/project-page';
import OwnerLayout from '@/layouts/owner-layout';

/** Owner > Projects > a project (Owner\ProjectController::show). */
export default function ProjectShow(props: OwnerProjectProps) {
    return (
        <OwnerLayout>
            <Head title={`${props.project.code} · ${props.project.title}`} />
            {/* Keyed by project so the selected step resets when another project opens. */}
            <OwnerProjectPage key={props.project.id} {...props} />
        </OwnerLayout>
    );
}
