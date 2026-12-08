import { Bell, FolderOpen } from 'lucide-react';
import type { ReactNode } from 'react';
import AppShell from '@/components/dashboard/app-shell';
import type { ShellItem } from '@/components/dashboard/app-shell';

// No dashboard: Assigned Projects is the first page.
export const designSpecialistItems: ShellItem[] = [
    { title: 'Assigned Projects', href: '/design-specialist/projects', icon: FolderOpen },
    { title: 'Notifications', href: '/design-specialist/notifications', icon: Bell },
];

export default function DesignSpecialistLayout({ children }: { children: ReactNode }) {
    return (
        <AppShell root="/design-specialist" items={designSpecialistItems} roleLabel="Design Specialist" profileHref="/design-specialist/profile">
            {children}
        </AppShell>
    );
}
