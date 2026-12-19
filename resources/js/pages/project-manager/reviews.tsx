import { Head, Link, router } from '@inertiajs/react';
import { Star } from 'lucide-react';
import { useState } from 'react';
import { ListPager } from '@/components/customer/list-parts';
import { formatDate } from '@/components/customer/project-types';
import { PageHeader, Switch, cx } from '@/components/dashboard/ui';
import ProjectManagerLayout from '@/layouts/project-manager-layout';

/*
 * Project Manager > Reviews: customer reviews of completed projects, newest first,
 * 10 per page (paged on the server). Each row has a switch to feature the review on the
 * website; a rating without written text can't be featured. Rows become cards on phones.
 */

type Filter = 'all' | 'featured' | 'not_featured';

type ReviewRow = {
    projectId: number;
    code: string;
    title: string;
    customer: string;
    rating: number;
    text: string | null;
    reviewedAt: string | null;
    featured: boolean;
};

type Props = {
    filter: Filter;
    reviews: {
        rows: ReviewRow[];
        page: number;
        pageSize: number;
        total: number;
    };
    totals: { count: number; average: number | null };
};

const REVIEWS_URL = '/project-manager/reviews';

const FILTERS: { value: Filter; label: string }[] = [
    { value: 'all', label: 'All' },
    { value: 'featured', label: 'Featured' },
    { value: 'not_featured', label: 'Not featured' },
];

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

export default function Reviews({ filter, reviews, totals }: Props) {
    const [busy, setBusy] = useState<number | null>(null);
    const [open, setOpen] = useState<number | null>(null);

    const visit = (params: { filter?: Filter; page?: number }) =>
        router.get(
            REVIEWS_URL,
            { filter: params.filter ?? filter, page: params.page ?? 1 },
            {
                preserveState: true,
                preserveScroll: true,
                only: ['filter', 'reviews'],
            },
        );

    const feature = (row: ReviewRow, featured: boolean) =>
        router.patch(
            `${REVIEWS_URL}/${row.projectId}/feature`,
            { featured },
            {
                preserveScroll: true,
                only: ['reviews'],
                onStart: () => setBusy(row.projectId),
                onFinish: () => setBusy(null),
            },
        );

    return (
        <ProjectManagerLayout>
            <Head title="Reviews" />
            <div className="mx-auto w-full max-w-[1150px]">
                <PageHeader
                    title="Reviews"
                    description={
                        totals.count > 0
                            ? `Average ${totals.average} out of 5 · ${totals.count} ${totals.count === 1 ? 'review' : 'reviews'}`
                            : 'Customer reviews of completed projects appear here.'
                    }
                />

                <div
                    className="mb-4 flex flex-wrap gap-2"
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
                                'inline-flex h-8 items-center rounded-full border px-3 text-sm font-bold whitespace-nowrap transition',
                                filter === f.value
                                    ? 'border-ink bg-ink text-white'
                                    : 'border-black/15 bg-white text-ink hover:border-gold',
                            )}
                        >
                            {f.label}
                        </button>
                    ))}
                </div>

                <section className="overflow-hidden rounded-2xl border border-black/10 bg-white shadow-sm">
                    {reviews.rows.length === 0 ? (
                        <div className="px-6 py-14 text-center">
                            <Star
                                className="text-ink-soft/50 mx-auto size-9"
                                strokeWidth={1.5}
                                aria-hidden="true"
                            />
                            <p className="text-ink mt-3 font-bold">
                                {filter === 'all'
                                    ? 'No reviews yet'
                                    : 'No reviews here'}
                            </p>
                            <p className="text-ink-soft mt-1 text-sm">
                                Customers can rate a project once it is
                                completed.
                            </p>
                        </div>
                    ) : (
                        <ul className="divide-y divide-black/10">
                            {reviews.rows.map((row) => {
                                const expanded = open === row.projectId;
                                const canFeature = !!row.text;

                                return (
                                    <li
                                        key={row.projectId}
                                        className="flex gap-4 px-4 py-4 sm:px-5"
                                    >
                                        <div className="min-w-0 flex-1">
                                            <div className="flex flex-wrap items-baseline gap-x-2 gap-y-0.5">
                                                <Link
                                                    href={`/project-manager/projects/${row.projectId}`}
                                                    className="text-ink font-bold hover:underline"
                                                >
                                                    {row.title}
                                                </Link>
                                                <span className="text-ink-soft text-xs">
                                                    {row.code}
                                                </span>
                                            </div>
                                            <div className="text-ink-soft mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs">
                                                <Stars rating={row.rating} />
                                                <span>{row.customer}</span>
                                                {row.reviewedAt && (
                                                    <span>
                                                        ·{' '}
                                                        {formatDate(
                                                            row.reviewedAt,
                                                        )}
                                                    </span>
                                                )}
                                            </div>
                                            {row.text ? (
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        setOpen(
                                                            expanded
                                                                ? null
                                                                : row.projectId,
                                                        )
                                                    }
                                                    aria-expanded={expanded}
                                                    className={cx(
                                                        'mt-2 block text-left text-sm whitespace-pre-line text-ink',
                                                        !expanded &&
                                                            'line-clamp-2',
                                                    )}
                                                >
                                                    &ldquo;{row.text}&rdquo;
                                                </button>
                                            ) : (
                                                <p className="text-ink-soft mt-2 text-sm italic">
                                                    No written review
                                                </p>
                                            )}
                                        </div>
                                        <div className="flex w-20 shrink-0 flex-col items-center gap-1 pt-1 text-center">
                                            <Switch
                                                checked={row.featured}
                                                disabled={
                                                    !canFeature ||
                                                    busy === row.projectId
                                                }
                                                onChange={(v: boolean) =>
                                                    feature(row, v)
                                                }
                                                label={`Feature the review of ${row.title} on the website`}
                                            />
                                            <span className="text-ink-soft text-[11px] leading-tight">
                                                {row.featured
                                                    ? 'Featured'
                                                    : canFeature
                                                      ? 'Feature'
                                                      : 'Needs text'}
                                            </span>
                                        </div>
                                    </li>
                                );
                            })}
                        </ul>
                    )}
                    <ListPager
                        page={reviews.page}
                        pageSize={reviews.pageSize}
                        total={reviews.total}
                        onPage={(p) => visit({ page: p })}
                    />
                </section>
            </div>
        </ProjectManagerLayout>
    );
}
