import { Head, Link, router } from '@inertiajs/react';
import { ChevronRight, Star } from 'lucide-react';
import { ListPager } from '@/components/customer/list-parts';
import { formatDate } from '@/components/customer/project-types';
import { PageHeader, cx } from '@/components/dashboard/ui';
import CustomerLayout from '@/layouts/customer-layout';

/*
 * Customer > Ratings & Reviews: completed projects waiting for a rating (each opens the
 * project on its Completed step, where the rating form is), and the reviews already sent,
 * 10 per page. Lists become cards on phones.
 */

type ReviewRow = {
    projectId: number;
    code: string;
    title: string;
    startDate: string | null;
    endDate: string | null;
    rating: number | null;
    text: string | null;
    reviewedAt: string | null;
};

type Props = {
    waiting: ReviewRow[];
    reviewed: {
        rows: ReviewRow[];
        page: number;
        pageSize: number;
        total: number;
    };
};

const PROJECT_URL = (id: number) => `/customer/projects/${id}`;

/** "Dec 12, 2026", or "Dec 12 – Dec 14, 2026" for a date range. */
function eventDates(row: ReviewRow) {
    if (!row.startDate) return null;

    return row.endDate && row.endDate !== row.startDate
        ? `${formatDate(row.startDate)} – ${formatDate(row.endDate)}`
        : formatDate(row.startDate);
}

function Stars({ rating }: { rating: number }) {
    return (
        <span
            className="inline-flex gap-0.5"
            role="img"
            aria-label={`${rating} out of 5 stars`}
        >
            {[1, 2, 3, 4, 5].map((n) => (
                <Star
                    key={n}
                    className={cx(
                        'size-3.5',
                        n <= rating
                            ? 'fill-gold text-gold'
                            : 'fill-black/10 text-black/10',
                    )}
                    aria-hidden="true"
                />
            ))}
        </span>
    );
}

export default function Reviews({ waiting, reviewed }: Props) {
    const nothing = waiting.length === 0 && reviewed.total === 0;

    return (
        <CustomerLayout>
            <Head title="Ratings & Reviews" />
            <div className="mx-auto w-full max-w-[1000px]">
                <PageHeader
                    title="Ratings & Reviews"
                    description="Rate your completed projects. A review can't be changed once sent."
                />

                {nothing ? (
                    <section className="rounded-2xl border border-dashed border-black/20 bg-white px-6 py-14 text-center">
                        <Star
                            className="text-ink-soft/50 mx-auto size-9"
                            strokeWidth={1.5}
                            aria-hidden="true"
                        />
                        <p className="text-ink mt-3 font-bold">
                            Nothing to rate yet
                        </p>
                        <p className="text-ink-soft mt-1 text-sm">
                            Your completed projects will appear here for you to
                            rate.
                        </p>
                    </section>
                ) : (
                    <div className="space-y-6">
                        {waiting.length > 0 && (
                            <section>
                                <h2 className="text-ink mb-2 text-sm font-bold">
                                    Waiting for your rating · {waiting.length}
                                </h2>
                                <ul className="divide-y divide-black/10 overflow-hidden rounded-2xl border border-black/10 bg-white shadow-sm">
                                    {waiting.map((row) => (
                                        <li
                                            key={row.projectId}
                                            className="flex flex-col gap-3 px-4 py-4 sm:flex-row sm:items-center sm:px-5"
                                        >
                                            <div className="min-w-0 flex-1">
                                                <p className="text-ink truncate font-bold">
                                                    {row.title}
                                                </p>
                                                <p className="text-ink-soft truncate text-xs">
                                                    {row.code}
                                                    {eventDates(row) &&
                                                        ` · Event on ${eventDates(row)}`}
                                                </p>
                                            </div>
                                            <Link
                                                href={PROJECT_URL(
                                                    row.projectId,
                                                )}
                                                className="bg-gold hover:bg-gold-dark inline-flex w-full items-center justify-center rounded-lg px-4 py-2 text-sm font-bold text-white transition sm:w-auto"
                                            >
                                                Rate now
                                            </Link>
                                        </li>
                                    ))}
                                </ul>
                            </section>
                        )}

                        {reviewed.total > 0 && (
                            <section>
                                <h2 className="text-ink mb-2 text-sm font-bold">
                                    Your reviews · {reviewed.total}
                                </h2>
                                <div className="overflow-hidden rounded-2xl border border-black/10 bg-white shadow-sm">
                                    <ul className="divide-y divide-black/10">
                                        {reviewed.rows.map((row) => (
                                            <li key={row.projectId}>
                                                <Link
                                                    href={PROJECT_URL(
                                                        row.projectId,
                                                    )}
                                                    className="flex gap-3 px-4 py-4 hover:bg-black/[0.02] sm:px-5"
                                                >
                                                    <div className="min-w-0 flex-1">
                                                        <p className="truncate">
                                                            <span className="text-ink font-bold">
                                                                {row.title}
                                                            </span>
                                                            <span className="text-ink-soft text-xs">
                                                                {' '}
                                                                · {row.code}
                                                            </span>
                                                        </p>
                                                        <p className="text-ink-soft mt-1 flex flex-wrap items-center gap-x-2 text-xs">
                                                            {row.rating && (
                                                                <Stars
                                                                    rating={
                                                                        row.rating
                                                                    }
                                                                />
                                                            )}
                                                            {row.reviewedAt && (
                                                                <span>
                                                                    Sent{' '}
                                                                    {formatDate(
                                                                        row.reviewedAt,
                                                                    )}
                                                                </span>
                                                            )}
                                                        </p>
                                                        {row.text ? (
                                                            <p className="text-ink mt-1.5 line-clamp-3 text-sm whitespace-pre-line">
                                                                &ldquo;
                                                                {row.text}
                                                                &rdquo;
                                                            </p>
                                                        ) : (
                                                            <p className="text-ink-soft mt-1.5 text-sm italic">
                                                                No written
                                                                review
                                                            </p>
                                                        )}
                                                    </div>
                                                    <ChevronRight
                                                        className="text-ink-soft mt-1 size-4 shrink-0"
                                                        aria-hidden="true"
                                                    />
                                                </Link>
                                            </li>
                                        ))}
                                    </ul>
                                    <ListPager
                                        page={reviewed.page}
                                        pageSize={reviewed.pageSize}
                                        total={reviewed.total}
                                        onPage={(p) =>
                                            router.get(
                                                '/customer/reviews',
                                                { page: p },
                                                {
                                                    preserveScroll: true,
                                                    only: ['reviewed'],
                                                },
                                            )
                                        }
                                    />
                                </div>
                            </section>
                        )}
                    </div>
                )}
            </div>
        </CustomerLayout>
    );
}
