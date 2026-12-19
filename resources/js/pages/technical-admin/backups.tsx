import { Head, router } from '@inertiajs/react';
import {
    DatabaseBackup,
    Download,
    LoaderCircle,
    TriangleAlert,
} from 'lucide-react';
import { useState } from 'react';
import { ListPager } from '@/components/customer/list-parts';
import { GoldButton, PageHeader, cx } from '@/components/dashboard/ui';
import TechnicalAdminLayout from '@/layouts/technical-admin-layout';

/*
 * Technical Admin > Backups: the database backups in the private backups bucket, newest
 * first, 15 per page. "Back up now" runs a backup, shows the result as a toast and the
 * list updates; the nightly one runs at 2:00 AM. A failed backup shows at the top until
 * the next one succeeds. The table becomes cards on phones.
 */

type BackupRow = { path: string; date: string; size: number };

type Props = {
    backups: {
        rows: BackupRow[];
        page: number;
        pageSize: number;
        total: number;
    };
    summary: {
        lastBackupAt: string | null;
        count: number;
        usedBytes: number;
        schedule: string;
        bucket: string;
    };
    lastFailure: { at: string; message: string } | null;
    storageError: string | null;
};

const BACKUPS_URL = '/technical-admin/backups';

/** "1.4 MB" */
function size(bytes: number) {
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
    if (bytes < 1024 * 1024 * 1024)
        return `${(bytes / 1024 / 1024).toFixed(1)} MB`;

    return `${(bytes / 1024 / 1024 / 1024).toFixed(2)} GB`;
}

/** "Saturday, Dec 19, 2026 · 2:00 AM" (Manila time). */
function dateTime(iso: string) {
    const d = new Date(iso);
    const day = d.toLocaleDateString('en-US', {
        weekday: 'long',
        month: 'short',
        day: 'numeric',
        year: 'numeric',
        timeZone: 'Asia/Manila',
    });
    const time = d.toLocaleTimeString('en-US', {
        hour: 'numeric',
        minute: '2-digit',
        timeZone: 'Asia/Manila',
    });

    return `${day} · ${time}`;
}

/** "Today, 2:00 AM", "Yesterday, 2:00 AM" or the full date. */
function lastBackup(iso: string | null) {
    if (!iso) return 'None yet';
    const d = new Date(iso);
    const key = (x: Date) =>
        x.toLocaleDateString('en-CA', { timeZone: 'Asia/Manila' });
    const today = new Date();
    const yesterday = new Date(Date.now() - 86_400_000);
    const time = d.toLocaleTimeString('en-US', {
        hour: 'numeric',
        minute: '2-digit',
        timeZone: 'Asia/Manila',
    });
    if (key(d) === key(today)) return `Today, ${time}`;
    if (key(d) === key(yesterday)) return `Yesterday, ${time}`;

    return dateTime(iso);
}

function Tile({
    label,
    value,
    note,
    noteClass,
}: {
    label: string;
    value: string;
    note: string;
    noteClass?: string;
}) {
    return (
        <div className="bg-cream/70 ring-gold-light/60 min-w-0 rounded-xl p-4 ring-1">
            <p className="text-ink-soft text-xs font-semibold">{label}</p>
            <p className="text-ink mt-1 truncate text-lg font-bold">{value}</p>
            <p
                className={cx(
                    'mt-0.5 truncate text-xs text-ink-soft',
                    noteClass,
                )}
            >
                {note}
            </p>
        </div>
    );
}

export default function Backups({
    backups,
    summary,
    lastFailure,
    storageError,
}: Props) {
    const [busy, setBusy] = useState(false);

    const backUpNow = () =>
        router.post(
            BACKUPS_URL,
            {},
            {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
            },
        );

    const downloadUrl = (path: string) =>
        `${BACKUPS_URL}/download?path=${encodeURIComponent(path)}`;

    return (
        <TechnicalAdminLayout>
            <Head title="Backups" />
            <div className="mx-auto w-full max-w-[1000px]">
                <PageHeader
                    title="Backups"
                    description={`The database is backed up ${summary.schedule.charAt(0).toLowerCase()}${summary.schedule.slice(1)} to private storage.`}
                    actions={
                        <GoldButton
                            type="button"
                            onClick={backUpNow}
                            disabled={busy}
                            className="inline-flex items-center gap-2"
                        >
                            {busy && (
                                <LoaderCircle
                                    className="size-4 animate-spin"
                                    aria-hidden="true"
                                />
                            )}
                            {busy ? 'Backing up...' : 'Back up now'}
                        </GoldButton>
                    }
                />

                {(lastFailure || storageError) && (
                    <div
                        role="alert"
                        className="mb-4 flex gap-3 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800"
                    >
                        <TriangleAlert
                            className="mt-0.5 size-5 shrink-0"
                            aria-hidden="true"
                        />
                        <div className="min-w-0">
                            <p className="font-bold">
                                {storageError
                                    ? 'Backups could not be listed'
                                    : 'The last backup failed'}
                            </p>
                            <p className="mt-0.5 break-words">
                                {storageError ?? lastFailure?.message}
                            </p>
                            {!storageError && lastFailure && (
                                <p className="mt-1 text-xs text-red-700">
                                    {dateTime(lastFailure.at)}
                                </p>
                            )}
                        </div>
                    </div>
                )}

                <div className="mb-5 grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <Tile
                        label="Last backup"
                        value={lastBackup(summary.lastBackupAt)}
                        note={
                            summary.lastBackupAt
                                ? lastFailure
                                    ? 'A later backup failed'
                                    : 'Completed'
                                : 'Run the first backup'
                        }
                        noteClass={
                            summary.lastBackupAt && !lastFailure
                                ? 'text-green-700'
                                : undefined
                        }
                    />
                    <Tile
                        label="Backups kept"
                        value={String(summary.count)}
                        note="Older ones are cleaned up daily"
                    />
                    <Tile
                        label="Storage used"
                        value={size(summary.usedBytes)}
                        note={`Supabase · ${summary.bucket} bucket`}
                    />
                </div>

                <section className="overflow-hidden rounded-2xl border border-black/10 bg-white shadow-sm">
                    {backups.rows.length === 0 ? (
                        <div className="px-6 py-14 text-center">
                            <DatabaseBackup
                                className="text-ink-soft/50 mx-auto size-9"
                                strokeWidth={1.5}
                                aria-hidden="true"
                            />
                            <p className="text-ink mt-3 font-bold">
                                No backups yet
                            </p>
                            <p className="text-ink-soft mt-1 text-sm">
                                The first one runs tonight at 2:00 AM, or select
                                Back up now.
                            </p>
                        </div>
                    ) : (
                        <>
                            <div className="text-ink-soft hidden grid-cols-[minmax(0,1fr)_100px_110px] gap-3 border-b border-black/10 px-5 py-3 text-xs font-bold sm:grid">
                                <span>Backup</span>
                                <span>Size</span>
                                <span />
                            </div>
                            <ul className="divide-y divide-black/10">
                                {backups.rows.map((b) => (
                                    <li
                                        key={b.path}
                                        className="flex flex-wrap items-center gap-x-3 gap-y-1 px-4 py-3 text-sm sm:grid sm:grid-cols-[minmax(0,1fr)_100px_110px] sm:px-5"
                                    >
                                        <span className="text-ink w-full font-semibold sm:w-auto sm:font-normal">
                                            {dateTime(b.date)}
                                        </span>
                                        <span className="text-ink-soft tabular-nums">
                                            {size(b.size)}
                                        </span>
                                        <a
                                            href={downloadUrl(b.path)}
                                            className="text-gold-dark ml-auto inline-flex items-center gap-1.5 font-bold hover:underline sm:ml-0"
                                            aria-label={`Download the backup of ${dateTime(b.date)}`}
                                        >
                                            <Download
                                                className="size-4"
                                                aria-hidden="true"
                                            />
                                            Download
                                        </a>
                                    </li>
                                ))}
                            </ul>
                            <ListPager
                                page={backups.page}
                                pageSize={backups.pageSize}
                                total={backups.total}
                                onPage={(p) =>
                                    router.get(
                                        BACKUPS_URL,
                                        { page: p },
                                        { preserveScroll: true },
                                    )
                                }
                            />
                        </>
                    )}
                </section>
            </div>
        </TechnicalAdminLayout>
    );
}
