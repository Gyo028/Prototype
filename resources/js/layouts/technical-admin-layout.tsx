import { Bell, Contact, DatabaseBackup, FlaskConical, Globe, House, Package, Users } from 'lucide-react';
import type { ReactNode } from 'react';
import AppShell from '@/components/dashboard/app-shell';
import type { ShellItem } from '@/components/dashboard/app-shell';

export const technicalAdminItems: ShellItem[] = [
    { title: 'Dashboard', href: '/technical-admin', icon: House },
    { title: 'User Accounts', href: '/technical-admin/users', icon: Users },
    { title: 'Website Content', href: '/technical-admin/website-content', icon: Globe },
    { title: 'Services and Assets', href: '/technical-admin/services-assets', icon: Package },
    { title: 'Employee Records', href: '/technical-admin/employees', icon: Contact },
    { title: 'Backups', href: '/technical-admin/backups', icon: DatabaseBackup },
    { title: 'Demo Mode', href: '/technical-admin/demo-mode', icon: FlaskConical },
    { title: 'Notifications', href: '/technical-admin/notifications', icon: Bell },
];

export default function TechnicalAdminLayout({ children }: { children: ReactNode }) {
    return (
        <AppShell root="/technical-admin" items={technicalAdminItems} roleLabel="Technical Administrator" profileHref="/technical-admin/profile">
            {children}
        </AppShell>
    );
}
