import { Bell, FileText, House, Receipt } from 'lucide-react';
import type { ReactNode } from 'react';
import AppShell from '@/components/dashboard/app-shell';
import type { ShellItem } from '@/components/dashboard/app-shell';

export const bookkeeperItems: ShellItem[] = [
    { title: 'Dashboard', href: '/bookkeeper', icon: House },
    { title: 'Expenses', href: '/bookkeeper/expenses', icon: Receipt },
    { title: 'Financial Reports', href: '/bookkeeper/financial-reports', icon: FileText },
    { title: 'Notifications', href: '/bookkeeper/notifications', icon: Bell },
];

export default function BookkeeperLayout({ children }: { children: ReactNode }) {
    return (
        <AppShell root="/bookkeeper" items={bookkeeperItems} roleLabel="Bookkeeper" profileHref="/bookkeeper/profile">
            {children}
        </AppShell>
    );
}
