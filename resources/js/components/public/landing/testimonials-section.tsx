import { Star } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';

import { cn } from '@/lib/utils';

type Review = {
    name: string;
    role: string;
    quote: string;
    rating: number;
    avatar?: string;
    avatarColor: string;
};

/** A featured customer review, from the server. */
export type FeaturedReview = { name: string; role: string; quote: string; rating: number };

/** Avatar colours for featured reviews, in turn. */
const AVATAR_COLORS = ['bg-[#B8946A]', 'bg-[#8B6914]', 'bg-[#A0826D]', 'bg-[#6B5B4B]'];

/** Quotes longer than this get "Read more" (the card shows 4 lines). */
const LONG_QUOTE = 160;

/** Shown until reviews are featured from Project Manager > Reviews. */
const defaultReviews: Review[] = [
    {
        name: 'Jessica Tan',
        role: 'Corporate Event Client',
        quote: 'The level of professionalism and real-time coordination for our corporate gala was incredible. We could visualize our setup beforehand, and the execution was flawless from start to finish.',
        rating: 5,
        avatarColor: 'bg-[#B8946A]',
    },
    {
        name: 'Carmela Lazaro',
        role: 'Custom Projects Client',
        quote: 'The live venue styling was picture-perfect!',
        rating: 5,
        avatarColor: 'bg-[#1F2023]',
    },
    {
        name: 'Mark Johnson',
        role: 'Wedding Client',
        quote: 'Planning a wedding felt effortless with the automated schedule updates and clear role access. Every detail of our theme was executed beautifully, and staying within budget was stress-free!',
        rating: 5,
        avatarColor: 'bg-[#8A7A5C]',
    },
    {
        name: 'Sarah Lim',
        role: 'Birthday Client',
        quote: 'Every detail of our theme was executed beautifully, and staying within budget was stress-free!',
        rating: 5,
        avatarColor: 'bg-[#D4B98C]',
    },
];

const quoteSerif = "font-['Lora',serif]";

function Stars({ rating }: { rating: number }) {
    return (
        <div className="mt-3 flex justify-center gap-1" role="img" aria-label={`${rating} out of 5 stars`}>
            {Array.from({ length: 5 }, (_, i) => (
                <Star
                    key={i}
                    className={cn('h-3.5 w-3.5', i < rating ? 'fill-[#C9A77C] text-[#C9A77C]' : 'fill-[#E8DCC6] text-[#E8DCC6]')}
                />
            ))}
        </div>
    );
}

function Avatar({ review }: { review: Review }) {
    const initials = review.name
        .split(' ')
        .map((part) => part[0])
        .join('')
        .slice(0, 2);

    return (
        <div className="absolute -top-[22px] left-1/2 -translate-x-1/2">
            {review.avatar ? (
                <img src={review.avatar} alt={review.name} className="h-11 w-11 rounded-md object-cover shadow-sm" />
            ) : (
                <span
                    className={cn(
                        'flex h-11 w-11 items-center justify-center rounded-md text-sm font-semibold text-white shadow-sm',
                        review.avatarColor,
                    )}
                >
                    {initials}
                </span>
            )}
        </div>
    );
}

function ReviewCard({ review, onReadMore }: { review: Review; onReadMore: () => void }) {
    return (
        <article className="relative flex h-full flex-col rounded-2xl bg-white px-6 pt-9 pb-5 text-center shadow-[0_6px_18px_-8px_rgba(120,90,40,0.25)] transition-shadow duration-500 hover:shadow-[0_0_26px_rgba(201,167,124,0.45)]">
            <Avatar review={review} />
            <p className="text-base font-semibold text-[#111111]">{review.name}</p>
            <p className="text-xs text-neutral-500">{review.role}</p>
            <div className="mt-3 flex-1">
                <p className={`${quoteSerif} line-clamp-4 text-[13px] leading-[1.45] text-[#111111] italic`}>
                    &ldquo;{review.quote}&rdquo;
                </p>
                {review.quote.length > LONG_QUOTE && (
                    <button type="button" onClick={onReadMore} className="mt-1 text-xs font-semibold text-[#8B6914] hover:underline">
                        Read more
                    </button>
                )}
            </div>
            <Stars rating={review.rating} />
        </article>
    );
}

const COPIES = 6;
const SPEED = 40; 
const RESUME_DELAY = 2500; 

export default function TestimonialsSection({ featured = [] }: { featured?: FeaturedReview[] }) {
    const reviews: Review[] =
        featured.length > 0 ? featured.map((r, i) => ({ ...r, avatarColor: AVATAR_COLORS[i % AVATAR_COLORS.length] })) : defaultReviews;
    const [reading, setReading] = useState<Review | null>(null);
    const scrollerRef = useRef<HTMLDivElement>(null);
    const ui = useRef({ hovering: false, dragging: false, resumeAt: 0, dragStartX: 0, dragStartScroll: 0 });
    const copyWidth = useRef(0);

    const items = Array.from({ length: COPIES }, (_, copy) =>
        reviews.map((review, i) => ({ review, copy, key: `${copy}-${i}-${review.name}` })),
    ).flat();

    const pause = (ms = RESUME_DELAY) => {
        ui.current.resumeAt = performance.now() + ms;
    };

    const wrap = () => {
        const el = scrollerRef.current;
        const W = copyWidth.current;
        if (!el || !W) return 0;

        let delta = 0;
        if (el.scrollLeft >= 3 * W) delta = -2 * W;
        else if (el.scrollLeft < W) delta = 2 * W;

        if (delta) {
            el.scrollLeft += delta;
            ui.current.dragStartScroll += delta;
        }
        return delta;
    };

    useEffect(() => {
        const el = scrollerRef.current;
        if (!el) return;

        const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        const measure = () => {
            copyWidth.current = el.scrollWidth / COPIES;
        };
        measure();
        el.scrollLeft = copyWidth.current; 

        const onResize = () => {
            measure();
            el.scrollLeft = copyWidth.current + (el.scrollLeft % copyWidth.current);
        };
        window.addEventListener('resize', onResize);

        let pos = el.scrollLeft;
        let last = performance.now();
        let raf = 0;

        const tick = (now: number) => {
            const dt = Math.min(now - last, 50);
            last = now;
            const u = ui.current;

            if (u.hovering || u.dragging || now < u.resumeAt || reduceMotion) {
                pos = el.scrollLeft; 
            } else {
                pos += (SPEED * dt) / 1000; 
                el.scrollLeft = pos;
            }
            raf = requestAnimationFrame(tick);
        };
        raf = requestAnimationFrame(tick);

        return () => {
            cancelAnimationFrame(raf);
            window.removeEventListener('resize', onResize);
        };
    }, []);

    return (
        <section id="testimonials" className="scroll-mt-16 bg-gradient-to-br from-[#FBF9F4] to-[#EDE2CE] py-16 lg:py-24">
            <div className="mx-auto max-w-[1400px] px-6">
                <div className="mb-10 text-center">
                    <h2 className="mt-3 font-['DM_Serif_Display',serif] text-4xl font-normal text-[#111111] md:text-5xl">Our Client Reviews</h2>
                </div>
            </div>

            <div className="relative">
               
                <div
                    ref={scrollerRef}
                    tabIndex={0}
                    aria-label="Client reviews. Scroll sideways to see more."
                    onScroll={wrap}
                    onWheel={() => pause()}
                    onTouchStart={() => pause(60000)}
                    onTouchEnd={() => pause()}
                    onPointerEnter={(e) => {
                        if (e.pointerType === 'mouse') ui.current.hovering = true;
                    }}
                    onPointerLeave={() => {
                        ui.current.hovering = false;
                    }}
                    onPointerDown={(e) => {
                        if (e.pointerType !== 'mouse' || e.button !== 0) return;
                        // Buttons inside the cards (Read more) keep their click.
                        if ((e.target as HTMLElement).closest('button')) return;
                        const u = ui.current;
                        u.dragging = true;
                        u.dragStartX = e.clientX;
                        u.dragStartScroll = e.currentTarget.scrollLeft;
                        e.currentTarget.setPointerCapture(e.pointerId);
                    }}
                    onPointerMove={(e) => {
                        const u = ui.current;
                        if (!u.dragging) return;
                        e.currentTarget.scrollLeft = u.dragStartScroll - (e.clientX - u.dragStartX);
                    }}
                    onPointerUp={(e) => {
                        ui.current.dragging = false;
                        pause();
                        if (e.currentTarget.hasPointerCapture(e.pointerId)) e.currentTarget.releasePointerCapture(e.pointerId);
                    }}
                    onPointerCancel={() => {
                        ui.current.dragging = false;
                    }}
                    className="cursor-grab overflow-x-auto overflow-y-hidden py-10 outline-none select-none active:cursor-grabbing [mask-image:linear-gradient(to_right,transparent,black_6%,black_94%,transparent)] [scrollbar-width:none] [&::-webkit-scrollbar]:hidden"
                >
                    <div className="flex w-max">
                        {items.map(({ review, copy, key }) => (
                            <div key={key} className="w-[300px] shrink-0 pr-5 sm:w-[340px]" aria-hidden={copy > 0 ? true : undefined}>
                                <ReviewCard review={review} onReadMore={() => setReading(review)} />
                            </div>
                        ))}
                    </div>
                </div>
            </div>

            <Dialog open={reading !== null} onOpenChange={(o) => !o && setReading(null)}>
                <DialogContent className="max-w-md">
                    {reading && (
                        <>
                            <DialogHeader>
                                <DialogTitle>{reading.name}</DialogTitle>
                                <DialogDescription>{reading.role}</DialogDescription>
                            </DialogHeader>
                            <Stars rating={reading.rating} />
                            <p className={`${quoteSerif} text-sm leading-relaxed whitespace-pre-line text-[#111111] italic`}>
                                &ldquo;{reading.quote}&rdquo;
                            </p>
                        </>
                    )}
                </DialogContent>
            </Dialog>
        </section>
    );
}
