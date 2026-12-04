import { Link, router, usePage } from '@inertiajs/react';
import { Bell, FolderOpen, LogOut, UserRound } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { cx } from '@/components/dashboard/ui';

/*
 * Design Specialist sidebar.
 * No dashboard: Assigned Projects is the first page. Notifications is a placeholder
 * until in-system notifications are built.
 */

type NavItem = { title: string; href: string; icon: LucideIcon };

export const designSpecialistItems: NavItem[] = [
    { title: 'Assigned Projects', href: '/design-specialist/projects', icon: FolderOpen },
    { title: 'Notifications', href: '/design-specialist/notifications', icon: Bell },
    { title: 'My Profile', href: '/settings/profile', icon: UserRound },
];

export default function DesignSpecialistSidebar({ onNavigate }: { onNavigate?: () => void }) {
    const { url } = usePage();
    const path = url.split('?')[0];

    return (
        <div className="flex h-full flex-col bg-[#222222] text-white">
            <nav className="flex-1 overflow-y-auto pt-6" aria-label="Design Specialist menu">
                <ul>
                    {designSpecialistItems.map((item) => {
                        const active = path.startsWith(item.href);
                        return (
                            <li key={item.href}>
                                <Link
                                    href={item.href}
                                    onClick={onNavigate}
                                    aria-current={active ? 'page' : undefined}
                                    className={cx(
                                        'flex items-center gap-4 px-4 py-3 text-sm font-medium transition',
                                        active ? 'bg-gold text-white' : 'text-white/90 hover:bg-white/10',
                                    )}
                                >
                                    <item.icon className="size-5 shrink-0" strokeWidth={active ? 2.25 : 1.75} />
                                    <span className="flex-1">{item.title}</span>
                                </Link>
                            </li>
                        );
                    })}
                </ul>

                <div className="mx-6 mt-5 border-t border-white/20" />
            </nav>

            <div className="border-t border-white/10 py-2">
                <button
                    type="button"
                    onClick={() => router.post('/logout')}
                    className="flex w-full items-center gap-4 px-4 py-3 text-left text-sm font-bold text-red-500 transition hover:bg-white/10"
                >
                    <LogOut className="size-5 shrink-0" />
                    Logout
                </button>
            </div>
        </div>
    );
}
