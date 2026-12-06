import { Head } from '@inertiajs/react';
import ProjectCalendar from '@/components/project-manager/project-calendar';
import type { Milestone } from '@/components/project-manager/project-calendar';
import { PROJECTS_URL } from '@/components/project-manager/steps/step-ui';
import ProjectManagerLayout from '@/layouts/project-manager-layout';

/** Project Manager > Calendar (CalendarController). */
export default function Calendar({ month, milestones }: { month: string; milestones: Milestone[] }) {
    return (
        <ProjectManagerLayout>
            <Head title="Calendar" />
            <ProjectCalendar month={month} milestones={milestones} pageUrl="/project-manager/calendar" projectBase={PROJECTS_URL} />
        </ProjectManagerLayout>
    );
}
