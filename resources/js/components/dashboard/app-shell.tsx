import { Link, router, usePage } from '@inertiajs/react';
import { LogOut, Menu, X } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import BrandLogo from '@/components/brand-logo';
import { cx } from '@/components/dashboard/ui';
import PageSkeleton, { usePendingPage } from '@/components/page-skeleton';

/*
 * The shell every role uses: a top bar and a dark sidebar around the page.
 *  - Top bar: the logo, and on the right the signed-in user (initials, name and role),
 *    which opens My Profile. On phones and tablets the menu button sits beside it, and the
 *    bar slides away while scrolling down.
 *  - Sidebar: one flat list of the role's pages with icons (Notifications included), and
 *    Logout at the bottom. A number can sit beside an item (e.g. unread notifications).
 *  - While another page in the section opens, a skeleton stands in for the content.
 */

export type ShellItem = {
    title: string;
    href: string;
    icon: LucideIcon;
    /** A count shown beside the title (hidden when 0). */
    count?: number;
    countLabel?: string;
};

type Props = {
    /** The section's home, e.g. /project-manager: highlighted only on that exact page. */
    root: string;
    items: ShellItem[];
    roleLabel: string;
    /** My Profile, opened from the user in the top bar. */
    profileHref: string;
    /** A dot on the user until the profile is complete (customers: the contact number). */
    profileIncomplete?: boolean;
    children: ReactNode;
};

type SharedProps = { auth?: { user?: { name?: string } }; notificationsUnread?: number | null };

export function initials(name: string) {
    return name
        .split(' ')
        .filter(Boolean)
        .map((word) => word[0])
        .slice(0, 2)
        .join('')
        .toUpperCase();
}

export default function AppShell({ root, items, roleLabel, profileHref, profileIncomplete = false, children }: Props) {
    const { props } = usePage<SharedProps>();
    const name = props.auth?.user?.name || roleLabel;
    const [open, setOpen] = useState(false);
    const pending = usePendingPage(root);

    // Phones and tablets: the top bar slides away while scrolling down and comes back when
    // scrolling up. On desktop (lg) it always stays, since the sidebar sits right under it.
    const [barHidden, setBarHidden] = useState(false);
    const lastY = useRef(0);

    useEffect(() => {
        const onScroll = () => {
            const y = window.scrollY;
            const delta = y - lastY.current;
            if (Math.abs(delta) < 6) return;
            setBarHidden(delta > 0 && y > 80);
            lastY.current = y;
        };
        window.addEventListener('scroll', onScroll, { passive: true });
        return () => window.removeEventListener('scroll', onScroll);
    }, []);

    // Unread notifications, beside every role's Notifications item.
    const unread = props.notificationsUnread ?? 0;
    const withCounts = items.map((item) =>
        item.href.endsWith('/notifications') ? { ...item, count: unread, countLabel: `${unread} unread ${unread === 1 ? 'notification' : 'notifications'}` } : item,
    );
    const sidebar = (onNavigate?: () => void) => <ShellSidebar root={root} items={withCounts} roleLabel={roleLabel} onNavigate={onNavigate} />;

    return (
        <div className="flex min-h-svh flex-col bg-neutral-100">
            <header
                className={cx(
                    'sticky top-0 z-30 flex h-20 items-center justify-between gap-3 bg-white px-4 shadow-md transition-transform duration-300 md:px-8 lg:translate-y-0',
                    barHidden && !open ? '-translate-y-full' : 'translate-y-0',
                )}
            >
                <Link href="/" aria-label="Back to home page" className="min-w-0">
                    <BrandLogo />
                </Link>

                <div className="flex shrink-0 items-center gap-2">
                    <Link
                        href={profileHref}
                        aria-label={`My Profile: ${name}, ${roleLabel}`}
                        className="flex items-center gap-2.5 rounded-full border border-black/10 p-1 transition hover:border-gold hover:bg-gold/5 sm:pr-4"
                    >
                        <span className="relative flex size-9 shrink-0 items-center justify-center rounded-full bg-gold text-xs font-bold text-white">
                            {initials(name)}
                            {profileIncomplete && (
                                <span className="absolute -top-0.5 -right-0.5 size-2.5 rounded-full bg-red-500 ring-2 ring-white" aria-label="Profile incomplete" />
                            )}
                        </span>
                        <span className="hidden min-w-0 leading-tight sm:block">
                            <span className="block max-w-[180px] truncate text-sm font-bold text-ink">{name}</span>
                            <span className="block text-xs text-ink-soft">{roleLabel}</span>
                        </span>
                    </Link>

                    <button
                        type="button"
                        className="flex size-11 items-center justify-center rounded-md hover:bg-black/5 lg:hidden"
                        aria-label="Open menu"
                        onClick={() => setOpen(true)}
                    >
                        <Menu className="size-6" />
                    </button>
                </div>
            </header>

            <div className="flex flex-1">
                {/* Desktop sidebar (stays in view under the top bar) */}
                <aside className="hidden w-56 shrink-0 lg:block">
                    <div className="sticky top-20 h-[calc(100svh-5rem)]">{sidebar()}</div>
                </aside>

                {/* Phones and tablets: the same sidebar as a drawer */}
                {open && (
                    <div className="fixed inset-0 z-40 lg:hidden">
                        <div className="absolute inset-0 bg-black/50" onClick={() => setOpen(false)} />
                        <div className="absolute inset-y-0 left-0 w-64">
                            <button type="button" aria-label="Close menu" onClick={() => setOpen(false)} className="absolute top-3 right-3 z-10 text-white">
                                <X className="size-5" />
                            </button>
                            {sidebar(() => setOpen(false))}
                        </div>
                    </div>
                )}

                <main className="min-w-0 flex-1 p-4 md:p-8">
                    {/* Hidden, not removed: if the visit is cancelled, the page comes back as it was. */}
                    <div hidden={pending !== null}>{children}</div>
                    {pending && <PageSkeleton kind={pending} />}
                </main>
            </div>
        </div>
    );
}

function ShellSidebar({ root, items, roleLabel, onNavigate }: { root: string; items: ShellItem[]; roleLabel: string; onNavigate?: () => void }) {
    const { url } = usePage();
    const path = url.split('?')[0];
    const isActive = (href: string) => (href === root ? path === href : path === href || path.startsWith(`${href}/`));

    return (
        <div className="flex h-full flex-col bg-[#222222] text-white">
            <nav className="flex-1 overflow-y-auto pt-6" aria-label={`${roleLabel} menu`}>
                <ul>
                    {items.map((item) => {
                        const active = isActive(item.href);
                        return (
                            <li key={item.href}>
                                <Link
                                    href={item.href}
                                    onClick={onNavigate}
                                    aria-current={active ? 'page' : undefined}
                                    className={cx('flex items-center gap-4 px-4 py-3 text-sm font-medium transition', active ? 'bg-gold text-white' : 'text-white/90 hover:bg-white/10')}
                                >
                                    <item.icon className="size-5 shrink-0" strokeWidth={active ? 2.25 : 1.75} />
                                    <span className="flex-1">{item.title}</span>
                                    {(item.count ?? 0) > 0 && (
                                        <span
                                            className={cx('min-w-5 rounded-full px-1.5 text-center text-xs leading-5 font-bold', active ? 'bg-white text-gold-dark' : 'bg-gold text-white')}
                                            aria-label={item.countLabel ?? `${item.count}`}
                                        >
                                            {item.count}
                                        </span>
                                    )}
                                </Link>
                            </li>
                        );
                    })}
                </ul>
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
