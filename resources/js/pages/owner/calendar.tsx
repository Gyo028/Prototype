import { Head } from '@inertiajs/react';
import ProjectCalendar from '@/components/project-manager/project-calendar';
import type { Milestone } from '@/components/project-manager/project-calendar';
import OwnerLayout from '@/layouts/owner-layout';

/** Owner > Calendar (Owner\CalendarController): the same milestones as the Project Manager's. */
export default function Calendar({ month, milestones }: { month: string; milestones: Milestone[] }) {
    return (
        <OwnerLayout>
            <Head title="Calendar" />
            <ProjectCalendar month={month} milestones={milestones} pageUrl="/owner/calendar" projectBase="/owner/projects" />
        </OwnerLayout>
    );
}
