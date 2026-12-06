import { Link, router, usePage } from '@inertiajs/react';
import { Bell, CalendarDays, FolderOpen, House, LogOut, UserRound } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { cx } from '@/components/dashboard/ui';

/*
 * Owner sidebar, in the customer's style. The number beside Projects counts the design
 * proposals waiting for the Owner's review (shared prop ownerWaiting). Notifications is a
 * placeholder until in-system notifications are built.
 */

type NavItem = { title: string; href: string; icon: LucideIcon };

export const ownerItems: NavItem[] = [
    { title: 'Dashboard', href: '/owner', icon: House },
    { title: 'Projects', href: '/owner/projects', icon: FolderOpen },
    { title: 'Calendar', href: '/owner/calendar', icon: CalendarDays },
    { title: 'Notifications', href: '/owner/notifications', icon: Bell },
    { title: 'My Profile', href: '/settings/profile', icon: UserRound },
];

export default function OwnerSidebar({ onNavigate }: { onNavigate?: () => void }) {
    const { url, props } = usePage<{ ownerWaiting?: number | null }>();
    const path = url.split('?')[0];
    const waiting = props.ownerWaiting ?? 0;
    const isActive = (href: string) => (href === '/owner' ? path === href : path.startsWith(href));

    return (
        <div className="flex h-full flex-col bg-[#222222] text-white">
            <nav className="flex-1 overflow-y-auto pt-6" aria-label="Owner menu">
                <ul>
                    {ownerItems.map((item) => {
                        const active = isActive(item.href);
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
                                    {item.href === '/owner/projects' && waiting > 0 && (
                                        <span
                                            className={cx('min-w-5 rounded-full px-1.5 text-center text-xs leading-5 font-bold', active ? 'bg-white text-gold-dark' : 'bg-gold text-white')}
                                            aria-label={`${waiting} waiting for your review`}
                                        >
                                            {waiting}
                                        </span>
                                    )}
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
