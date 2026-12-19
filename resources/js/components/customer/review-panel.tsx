import { router } from '@inertiajs/react';
import { Star } from 'lucide-react';
import { useState } from 'react';
import { GoldButton, cx, textareaClass } from '@/components/dashboard/ui';
import { formatDate } from '@/components/customer/project-types';

/*
 * The Completed step's rating and review. Before it is sent: 1 to 5 stars (required) and
 * an optional written review. Once sent it shows the review, read-only: a review is final.
 */

export type ReviewInfo = {
    canReview: boolean;
    rating: number | null;
    text: string | null;
    reviewedAt: string | null;
    maxLength: number;
};

const WORDS = ['', 'Poor', 'Fair', 'Good', 'Very good', 'Excellent'];

function StarsView({
    rating,
    size = 'size-5',
}: {
    rating: number;
    size?: string;
}) {
    return (
        <div
            className="flex gap-0.5"
            role="img"
            aria-label={`${rating} out of 5 stars`}
        >
            {[1, 2, 3, 4, 5].map((n) => (
                <Star
                    key={n}
                    className={cx(
                        size,
                        n <= rating
                            ? 'fill-gold text-gold'
                            : 'fill-black/10 text-black/10',
                    )}
                    aria-hidden="true"
                />
            ))}
        </div>
    );
}

export default function ReviewPanel({
    projectId,
    review,
}: {
    projectId: number;
    review: ReviewInfo;
}) {
    if (!review.canReview && review.rating) {
        return (
            <section className="rounded-xl border border-black/10 p-4 sm:p-5">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <h3 className="text-ink text-base font-bold">
                        Your review
                    </h3>
                    {review.reviewedAt && (
                        <span className="text-ink-soft text-xs">
                            {formatDate(review.reviewedAt)}
                        </span>
                    )}
                </div>
                <div className="mt-2 flex items-center gap-2">
                    <StarsView rating={review.rating} />
                    <span className="text-ink-soft text-sm">
                        {WORDS[review.rating]}
                    </span>
                </div>
                {review.text && (
                    <p className="text-ink mt-3 text-sm leading-relaxed whitespace-pre-line">
                        &ldquo;{review.text}&rdquo;
                    </p>
                )}
                <p className="text-ink-soft mt-3 text-xs">
                    Thank you for your feedback.
                </p>
            </section>
        );
    }

    return <ReviewForm projectId={projectId} maxLength={review.maxLength} />;
}

function ReviewForm({
    projectId,
    maxLength,
}: {
    projectId: number;
    maxLength: number;
}) {
    const [rating, setRating] = useState(0);
    const [hover, setHover] = useState(0);
    const [text, setText] = useState('');
    const [error, setError] = useState('');
    const [saving, setSaving] = useState(false);

    const shown = hover || rating;

    const send = () => {
        if (rating < 1) {
            setError('Choose a rating from 1 to 5 stars.');
            return;
        }
        router.post(
            `/customer/projects/${projectId}/review`,
            { rating, text: text.trim() || null },
            {
                preserveScroll: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
                onError: (e) =>
                    setError(
                        e.rating ??
                            e.text ??
                            'Your review could not be sent. Please try again.',
                    ),
            },
        );
    };

    return (
        <section className="border-gold-light bg-cream/40 rounded-xl border p-4 sm:p-5">
            <h3 className="text-ink text-base font-bold">
                How was your experience?
            </h3>
            <p className="text-ink-soft mt-0.5 text-sm">
                Rate our team&apos;s service. Your review can&apos;t be changed
                once sent.
            </p>

            <div className="mt-4 flex flex-wrap items-center gap-3">
                <div
                    role="radiogroup"
                    aria-label="Rating"
                    className="flex gap-1"
                    onMouseLeave={() => setHover(0)}
                >
                    {[1, 2, 3, 4, 5].map((n) => (
                        <button
                            key={n}
                            type="button"
                            role="radio"
                            aria-checked={rating === n}
                            aria-label={`${n} ${n === 1 ? 'star' : 'stars'} · ${WORDS[n]}`}
                            onClick={() => {
                                setRating(n);
                                setError('');
                            }}
                            onMouseEnter={() => setHover(n)}
                            className="focus-visible:ring-gold/40 rounded-md p-1 focus-visible:ring-2 focus-visible:outline-none"
                        >
                            <Star
                                className={cx(
                                    'size-8 transition sm:size-7',
                                    n <= shown
                                        ? 'fill-gold text-gold'
                                        : 'fill-black/10 text-black/15',
                                )}
                                aria-hidden="true"
                            />
                        </button>
                    ))}
                </div>
                <span className="text-ink text-sm font-semibold">
                    {shown ? `${shown} of 5 · ${WORDS[shown]}` : 'Tap a star'}
                </span>
            </div>

            <label
                htmlFor="review-text"
                className="text-ink mt-4 block text-xs font-bold"
            >
                Your review{' '}
                <span className="text-ink-soft font-normal">(optional)</span>
            </label>
            <textarea
                id="review-text"
                value={text}
                maxLength={maxLength}
                onChange={(e) => setText(e.target.value)}
                placeholder="Tell us about the setup, the team and your event."
                className={cx(textareaClass, 'mt-1 bg-white')}
            />

            <div className="mt-2 flex flex-wrap items-center justify-between gap-3">
                <span className="text-ink-soft text-xs">
                    {text.length} / {maxLength}
                </span>
                <GoldButton
                    type="button"
                    onClick={send}
                    disabled={saving}
                    className="w-full sm:w-auto sm:px-6"
                >
                    {saving ? 'Sending...' : 'Send review'}
                </GoldButton>
            </div>
            {error && (
                <p className="mt-2 text-xs font-semibold text-red-600">
                    {error}
                </p>
            )}
        </section>
    );
}
