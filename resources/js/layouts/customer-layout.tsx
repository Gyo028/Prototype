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
    const props = usePage<{ customerProfileComplete?: boolean | null; customerReviewsWaiting?: number | null }>().props;
    const incomplete = props.customerProfileComplete === false;
    // The number beside Ratings & Reviews: completed projects not rated yet.
    const waiting = props.customerReviewsWaiting ?? 0;
    const items = customerItems.map((item) =>
        item.href === '/customer/reviews' ? { ...item, count: waiting, countLabel: `${waiting} waiting for your rating` } : item,
    );

    return (
        <AppShell root="/customer" items={items} roleLabel="Customer" profileHref="/customer/profile" profileIncomplete={incomplete}>
            {children}
        </AppShell>
    );
}
