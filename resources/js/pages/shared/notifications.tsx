import { Head, Link, router } from '@inertiajs/react';
import {
    Archive,
    Bell,
    CalendarDays,
    CreditCard,
    FileSignature,
    FileText,
    Inbox,
    Palette,
    Star,
    TriangleAlert,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useState } from 'react';
import { ListPager } from '@/components/customer/list-parts';
import { PageHeader, cx } from '@/components/dashboard/ui';
import RoleLayout from '@/layouts/role-layout';

/*
 * Notifications, for every role: the signed-in person's notifications, newest first,
 * 15 per page (paged on the server), with All · Unread · Archived. Opening one marks it
 * read and goes to its page. Archiving hides it from the list without deleting it.
 */

type Filter = 'all' | 'unread' | 'archived';

type NotificationRow = {
    id: string;
    title: string;
    body: string | null;
    url: string | null;
    kind: string;
    read: boolean;
    archived: boolean;
    createdAt: string | null;
};

type Props = {
    filter: Filter;
    notifications: {
        rows: NotificationRow[];
        page: number;
        pageSize: number;
        total: number;
    };
    notificationsUnread?: number | null;
};

const FILTERS: { value: Filter; label: string }[] = [
    { value: 'all', label: 'All' },
    { value: 'unread', label: 'Unread' },
    { value: 'archived', label: 'Archived' },
];

const ICONS: Record<string, LucideIcon> = {
    payment: CreditCard,
    design: Palette,
    contract: FileSignature,
    schedule: CalendarDays,
    request: FileText,
    review: Star,
    alert: TriangleAlert,
    system: TriangleAlert,
};

/** "Just now", "5 min ago", "3 hours ago", "Yesterday", "Dec 15" or "Dec 15, 2025". */
function when(iso: string | null) {
    if (!iso) return '';
    const date = new Date(iso);
    const minutes = Math.round((Date.now() - date.getTime()) / 60_000);
    if (minutes < 1) return 'Just now';
    if (minutes < 60) return `${minutes} min ago`;
    if (minutes < 24 * 60) {
        const hours = Math.round(minutes / 60);
        return `${hours} ${hours === 1 ? 'hour' : 'hours'} ago`;
    }
    const today = new Date();
    const yesterday = new Date(
        today.getFullYear(),
        today.getMonth(),
        today.getDate() - 1,
    );
    if (date.toDateString() === yesterday.toDateString()) return 'Yesterday';

    return date.toLocaleDateString(
        'en-US',
        date.getFullYear() === today.getFullYear()
            ? { month: 'short', day: 'numeric' }
            : { month: 'short', day: 'numeric', year: 'numeric' },
    );
}

export default function Notifications({
    filter,
    notifications,
    notificationsUnread,
}: Props) {
    const [busy, setBusy] = useState(false);
    const rows = notifications?.rows ?? [];
    const unread = notificationsUnread ?? 0;
    const hasRead = rows.some((n) => n.read && !n.archived);

    const visit = (params: { filter?: Filter; page?: number }) =>
        router.get(
            window.location.pathname,
            { filter: params.filter ?? filter, page: params.page ?? 1 },
            { preserveState: true, preserveScroll: true },
        );

    const action = (method: 'post' | 'patch', url: string) =>
        router[method](
            url,
            {},
            {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
            },
        );

    return (
        <RoleLayout>
            <Head title="Notifications" />
            <div className="mx-auto w-full max-w-[900px]">
                <PageHeader
                    title="Notifications"
                    description="Updates on your projects and the actions waiting for you."
                />

                <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                    <div
                        className="flex flex-wrap gap-2"
                        role="radiogroup"
                        aria-label="Show"
                    >
                        {FILTERS.map((f) => (
                            <button
                                key={f.value}
                                type="button"
                                role="radio"
                                aria-checked={filter === f.value}
                                onClick={() => visit({ filter: f.value })}
                                className={cx(
                                    'inline-flex h-8 items-center gap-1.5 rounded-full border px-3 text-sm font-bold whitespace-nowrap transition',
                                    filter === f.value
                                        ? 'border-ink bg-ink text-white'
                                        : 'border-black/15 bg-white text-ink hover:border-gold',
                                )}
                            >
                                {f.label}
                                {f.value === 'unread' && unread > 0 && (
                                    <span className="text-xs font-semibold opacity-80">
                                        {unread}
                                    </span>
                                )}
                            </button>
                        ))}
                    </div>
                    {filter !== 'archived' && (
                        <div className="flex flex-wrap gap-4 text-sm font-bold">
                            {unread > 0 && (
                                <button
                                    type="button"
                                    disabled={busy}
                                    onClick={() =>
                                        action(
                                            'post',
                                            '/notifications/read-all',
                                        )
                                    }
                                    className="text-gold-dark hover:underline disabled:opacity-50"
                                >
                                    Mark all as read
                                </button>
                            )}
                            {hasRead && (
                                <button
                                    type="button"
                                    disabled={busy}
                                    onClick={() =>
                                        action(
                                            'post',
                                            '/notifications/archive-read',
                                        )
                                    }
                                    className="text-ink-soft hover:underline disabled:opacity-50"
                                >
                                    Archive all read
                                </button>
                            )}
                        </div>
                    )}
                </div>

                <section className="overflow-hidden rounded-2xl border border-black/10 bg-white shadow-sm">
                    {rows.length === 0 ? (
                        <div className="px-6 py-14 text-center">
                            {filter === 'archived' ? (
                                <Archive
                                    className="text-ink-soft/50 mx-auto size-9"
                                    strokeWidth={1.5}
                                    aria-hidden="true"
                                />
                            ) : (
                                <Inbox
                                    className="text-ink-soft/50 mx-auto size-9"
                                    strokeWidth={1.5}
                                    aria-hidden="true"
                                />
                            )}
                            <p className="text-ink mt-3 font-bold">
                                {filter === 'archived'
                                    ? 'No archived notifications'
                                    : 'No new updates available.'}
                            </p>
                        </div>
                    ) : (
                        <ul className="divide-y divide-black/10">
                            {rows.map((n) => {
                                const Icon = ICONS[n.kind] ?? Bell;
                                const content = (
                                    <>
                                        <span
                                            className={cx(
                                                'flex size-9 shrink-0 items-center justify-center rounded-lg',
                                                n.kind === 'system' ||
                                                    n.kind === 'alert'
                                                    ? 'bg-red-50 text-red-600'
                                                    : 'bg-gold/15 text-gold-dark',
                                            )}
                                        >
                                            <Icon
                                                className="size-4.5"
                                                aria-hidden="true"
                                            />
                                        </span>
                                        <span className="min-w-0 flex-1">
                                            <span
                                                className={cx(
                                                    'block text-sm text-ink',
                                                    !n.read && 'font-bold',
                                                )}
                                            >
                                                {n.title}
                                            </span>
                                            {n.body && (
                                                <span className="text-ink-soft mt-0.5 line-clamp-2 block text-sm">
                                                    {n.body}
                                                </span>
                                            )}
                                            <span className="text-ink-soft mt-1 block text-xs">
                                                {when(n.createdAt)}
                                            </span>
                                        </span>
                                    </>
                                );

                                return (
                                    <li
                                        key={n.id}
                                        className={cx(
                                            'flex items-start gap-2 pr-2',
                                            !n.read && 'bg-cream/50',
                                        )}
                                    >
                                        {n.url ? (
                                            <Link
                                                href={`/notifications/${n.id}/open`}
                                                className="flex min-w-0 flex-1 items-start gap-3 py-3.5 pl-4 hover:bg-black/[0.02] sm:pl-5"
                                            >
                                                {content}
                                            </Link>
                                        ) : (
                                            <div className="flex min-w-0 flex-1 items-start gap-3 py-3.5 pl-4 sm:pl-5">
                                                {content}
                                            </div>
                                        )}
                                        <div className="flex shrink-0 items-center gap-1 pt-3.5">
                                            {!n.read && (
                                                <span
                                                    className="bg-gold size-2 rounded-full"
                                                    aria-label="Unread"
                                                />
                                            )}
                                            {!n.archived && (
                                                <button
                                                    type="button"
                                                    disabled={busy}
                                                    onClick={() =>
                                                        action(
                                                            'patch',
                                                            `/notifications/${n.id}/archive`,
                                                        )
                                                    }
                                                    aria-label={`Archive: ${n.title}`}
                                                    title="Archive"
                                                    className="text-ink-soft hover:text-ink rounded-md p-2 hover:bg-black/5 disabled:opacity-50"
                                                >
                                                    <Archive
                                                        className="size-4"
                                                        aria-hidden="true"
                                                    />
                                                </button>
                                            )}
                                        </div>
                                    </li>
                                );
                            })}
                        </ul>
                    )}
                    {notifications && (
                        <ListPager
                            page={notifications.page}
                            pageSize={notifications.pageSize}
                            total={notifications.total}
                            onPage={(p) => visit({ page: p })}
                        />
                    )}
                </section>
            </div>
        </RoleLayout>
    );
}
