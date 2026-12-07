import { usePage } from '@inertiajs/react';
import { Bell, CalendarDays, FolderOpen, House } from 'lucide-react';
import type { ReactNode } from 'react';
import AppShell from '@/components/dashboard/app-shell';

/** The number beside Projects counts the design proposals waiting for the Owner's review (shared prop ownerWaiting). */
export default function OwnerLayout({ children }: { children: ReactNode }) {
    const waiting = usePage<{ ownerWaiting?: number | null }>().props.ownerWaiting ?? 0;

    return (
        <AppShell
            root="/owner"
            roleLabel="Owner"
            profileHref="/owner/profile"
            items={[
                { title: 'Dashboard', href: '/owner', icon: House },
                { title: 'Projects', href: '/owner/projects', icon: FolderOpen, count: waiting, countLabel: `${waiting} waiting for your review` },
                { title: 'Calendar', href: '/owner/calendar', icon: CalendarDays },
                { title: 'Notifications', href: '/owner/notifications', icon: Bell },
            ]}
        >
            {children}
        </AppShell>
    );
}
