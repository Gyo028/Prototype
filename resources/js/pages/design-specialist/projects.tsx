import { Head } from '@inertiajs/react';
import AssignedProjects from '@/components/design-specialist/assigned-projects';
import type { AssignedProject } from '@/components/design-specialist/assigned-projects';
import DesignSpecialistLayout from '@/layouts/design-specialist-layout';

type Props = {
    items: AssignedProject[];
    employeeMissing: boolean;
};

export default function Projects({ items, employeeMissing }: Props) {
    return (
        <DesignSpecialistLayout>
            <Head title="Assigned Projects" />
            <AssignedProjects items={items} employeeMissing={employeeMissing} />
        </DesignSpecialistLayout>
    );
}
