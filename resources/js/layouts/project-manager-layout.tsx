import { Bell, CalendarDays, CreditCard, FileText, FolderOpen, House, Star } from 'lucide-react';
import type { ReactNode } from 'react';
import AppShell from '@/components/dashboard/app-shell';
import type { ShellItem } from '@/components/dashboard/app-shell';

export const projectManagerItems: ShellItem[] = [
    { title: 'Dashboard', href: '/project-manager', icon: House },
    { title: 'Service Requests', href: '/project-manager/service-requests', icon: FileText },
    { title: 'Projects', href: '/project-manager/projects', icon: FolderOpen },
    { title: 'Billing & Payments', href: '/project-manager/billing-payments', icon: CreditCard },
    { title: 'Calendar', href: '/project-manager/calendar', icon: CalendarDays },
    { title: 'Reviews', href: '/project-manager/reviews', icon: Star },
    { title: 'Notifications', href: '/project-manager/notifications', icon: Bell },
];

export default function ProjectManagerLayout({ children }: { children: ReactNode }) {
    return (
        <AppShell root="/project-manager" items={projectManagerItems} roleLabel="Project Manager" profileHref="/project-manager/profile">
            {children}
        </AppShell>
    );
}
