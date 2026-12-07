import { usePage } from '@inertiajs/react';
import { Bell, CreditCard, FilePlus, FolderOpen, House, Star } from 'lucide-react';
import type { ReactNode } from 'react';
import AppShell from '@/components/dashboard/app-shell';
import type { ShellItem } from '@/components/dashboard/app-shell';

export const customerItems: ShellItem[] = [
    { title: 'Dashboard', href: '/customer', icon: House },
    { title: 'New Service Request', href: '/customer/new-request', icon: FilePlus },
    { title: 'My Projects', href: '/customer/projects', icon: FolderOpen },
    { title: 'Billing & Payments', href: '/customer/billing', icon: CreditCard },
    { title: 'Notifications', href: '/customer/notifications', icon: Bell },
    { title: 'Ratings & Reviews', href: '/customer/reviews', icon: Star },
];

/** A red dot on the user in the top bar until My Profile has a contact number (needed before the first request). */
export default function CustomerLayout({ children }: { children: ReactNode }) {
    const incomplete = usePage<{ customerProfileComplete?: boolean | null }>().props.customerProfileComplete === false;

    return (
        <AppShell root="/customer" items={customerItems} roleLabel="Customer" profileHref="/customer/profile" profileIncomplete={incomplete}>
            {children}
        </AppShell>
    );
}
