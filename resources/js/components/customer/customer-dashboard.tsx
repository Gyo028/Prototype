import { Deferred, Link } from '@inertiajs/react';
import {
    ArrowRight,
    CalendarDays,
    Check,
    ChevronLeft,
    ChevronRight,
    ClipboardCheck,
    FilePlus,
    FileSignature,
    FileText,
    Hammer,
    MapPin,
    MessagesSquare,
    Palette,
    PartyPopper,
    Phone,
    Sparkles,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import ProfileSetupDialog from '@/components/customer/profile-setup-dialog';
import type { ProfileSetup } from '@/components/customer/profile-setup-dialog';
import { formatDate, formatTime, fromISO } from '@/components/customer/project-types';
import { cx } from '@/components/dashboard/ui';
import { Skeleton } from '@/components/ui/skeleton';

/*
 * Customer > Dashboard, across all of the customer's projects:
 *
 *   Welcome
 *   Event countdown           the next event, with where the project is
 *   Needs action | Upcoming   what waits on the customer (3 a page) |
 *                             the next 3 consultations and ocular visits
 *
 * A new customer (no requests yet) sees "Start your first project" and how it
 * works instead; without a contact number yet (signed up with Google), the
 * welcome dialog asks for it and "Finish setup" stands in for New Service Request. Phones: one column in the same order.
 *
 * The welcome line comes with the page. The countdown, Needs action and Upcoming
 * are deferred (they read every project's steps): skeletons show until the
 * second request brings them, right after the page appears.
 */

export type DashboardStep = { label: string; state: 'done' | 'current' | 'locked' | 'skipped' | 'cancelled' };

export type DashboardData = {
    profileMissing: boolean;
    /** The setup card's details while there is no contact number yet, else null. */
    setup: ProfileSetup | null;
    /** True on the first visit after a Google sign-up: the welcome dialog opens by itself. */
    welcome: boolean;
    firstName: string | null;
    hasRequests: boolean;
    // countdown, actions, pending and upcoming are deferred: undefined until they arrive.
    countdown?: {
        code: string;
        title: string;
        url: string;
        date: string;
        endDate: string;
        startTime: string;
        endTime: string;
        venue: string;
        daysLeft: number;
        steps: DashboardStep[];
        currentStep: string;
        currentNumber: number;
        onHold: boolean;
    } | null;
    actions?: {
        projectCode: string;
        projectTitle: string;
        title: string;
        /** Amount and due date for a payment, else a short hint. */
        note: string;
        button: string;
        payment: boolean;
        url: string;
    }[];
    pending?: { code: string; title: string; submittedOn: string; url: string }[];
    upcoming?: {
        id: number;
        type: 'consultation' | 'ocular_visit';
        date: string;
        startTime: string;
        endTime: string;
        where: string;
        pending: boolean;
        code: string;
        title: string;
        url: string;
    }[];
};

const card = 'rounded-2xl border border-black/10 bg-white shadow-sm';
const goldLink =
    'inline-flex items-center justify-center gap-2 rounded-lg bg-gold px-4 py-2 text-sm font-bold text-white transition hover:bg-gold-dark';
const outlineLink =
    'inline-flex items-center justify-center gap-2 rounded-lg border border-gold bg-white px-4 py-2 text-sm font-bold text-ink transition hover:bg-gold/10';

export default function CustomerDashboard(props: DashboardData) {
    const name = props.firstName ? `, ${props.firstName}` : '';

    if (!props.hasRequests) {
        return <NewCustomer name={name} setup={props.profileMissing ? props.setup : null} welcome={props.welcome} />;
    }

    return (
        <div className="space-y-5 md:space-y-6">
            <header>
                <h1 className="text-2xl font-bold text-ink md:text-3xl">Welcome back{name}</h1>
                <p className="mt-1 text-sm text-ink-soft md:text-base">Here&apos;s what&apos;s happening with your projects.</p>
            </header>

            <Deferred data={['countdown', 'actions', 'pending', 'upcoming']} fallback={<PanelsSkeleton />}>
                {() => (
                    <>
                        {props.countdown && <Countdown event={props.countdown} />}

                        {/*
                          Same height side by side; rows keep their own height, spare space stays at the bottom.
                          grid-cols-1 (minmax(0, 1fr)) on phones: without it the column grows to fit the longest
                          single-line text (the truncated project names) and pushes the cards past the screen.
                        */}
                        <div className="grid grid-cols-1 items-stretch gap-5 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                            <ActionNeeded actions={props.actions!} pending={props.pending!} />
                            <Upcoming items={props.upcoming!} />
                        </div>
                    </>
                )}
            </Deferred>
        </div>
    );
}

/** Grey placeholders shaped like the countdown and the two cards, while they load. */
function PanelsSkeleton() {
    return (
        <div className="space-y-5 md:space-y-6" aria-busy="true" aria-label="Loading your projects">
            <div className="flex flex-col gap-4 rounded-2xl border border-gold-light bg-cream p-5 md:flex-row md:items-center md:gap-6 md:p-6">
                <Skeleton className="h-10 w-40 md:size-28 md:rounded-2xl" />
                <div className="min-w-0 flex-1 space-y-2">
                    <Skeleton className="h-3 w-28" />
                    <Skeleton className="h-6 w-2/3 max-w-sm" />
                    <Skeleton className="h-4 w-1/2 max-w-xs" />
                    <Skeleton className="mt-3 h-2 w-full" />
                </div>
            </div>
            <div className="grid grid-cols-1 items-stretch gap-5 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                {[3, 2].map((rows, i) => (
                    <div key={i} className={cx(card, 'min-w-0 p-5')}>
                        <Skeleton className="h-5 w-36" />
                        <div className="mt-5 space-y-4">
                            {Array.from({ length: rows }, (_, r) => (
                                <div key={r} className="flex items-center gap-3">
                                    <Skeleton className="size-9 shrink-0 rounded-full" />
                                    <div className="min-w-0 flex-1 space-y-2">
                                        <Skeleton className="h-4 w-3/4" />
                                        <Skeleton className="h-3 w-1/2" />
                                    </div>
                                </div>
                            ))}
                        </div>
                    </div>
                ))}
            </div>
        </div>
    );
}

/* ---------------- New customer ---------------- */

type Who = 'you' | 'us';

/** Every project's steps, in three phases. "You": the customer's turn; "Us": our team handles it. */
const PHASES: { title: string; note: string; steps: { icon: LucideIcon; title: string; text: string; who: Who[] }[] }[] = [
    {
        title: 'Plan',
        note: 'Tell us about your event',
        steps: [
            { icon: FileText, title: 'Service request', text: 'Event details, budget and, for standard events, a decor layout.', who: ['you'] },
            { icon: MessagesSquare, title: 'Consultation', text: 'A 1-hour meeting with our Project Manager, online or in person.', who: ['you', 'us'] },
            { icon: MapPin, title: 'Ocular visit', text: 'After the reservation fee, we check the venue.', who: ['us'] },
        ],
    },
    {
        title: 'Design and sign',
        note: 'You approve before we build',
        steps: [
            { icon: Palette, title: 'Proposal', text: 'Review the design and quotation, then approve it or ask for changes.', who: ['you'] },
            { icon: FileSignature, title: 'Contract', text: 'Sign online. Work starts once it is verified.', who: ['you'] },
        ],
    },
    {
        title: 'Build and celebrate',
        note: 'Final bill due by the event day',
        steps: [
            { icon: Hammer, title: 'Fabrication and setup', text: 'We build your decor and set it up, with photos when each is done.', who: ['us'] },
            { icon: PartyPopper, title: 'Your event', text: 'Enjoy the day, then tell us how we did.', who: ['you'] },
        ],
    },
];

const WHO: Record<Who, { label: string; className: string }> = {
    you: { label: 'You', className: 'bg-gold/20 text-gold-dark' },
    us: { label: 'Us', className: 'bg-black/[0.06] text-ink-soft' },
};

function WhoTag({ who }: { who: Who }) {
    return <span className={cx('rounded-md px-1.5 py-px text-[11px] font-bold', WHO[who].className)}>{WHO[who].label}</span>;
}

/**
 * The getting-started page. A Google sign-up without a contact number yet gets the welcome
 * dialog (by itself on the first visit), a reminder bar and "Finish setup" in place of
 * New Service Request until it is saved.
 */
function NewCustomer({ name, setup, welcome }: { name: string; setup: ProfileSetup | null; welcome: boolean }) {
    const [setupOpen, setSetupOpen] = useState(!!setup && welcome);
    const openSetup = () => setSetupOpen(true);

    const finishSetup = (
        <button type="button" onClick={openSetup} className={cx(goldLink, 'min-h-11 shrink-0 px-5 md:min-h-10')}>
            <ArrowRight className="size-4" /> Finish setup to start
        </button>
    );

    return (
        <div className="space-y-5 md:space-y-6">
            {setup && <ProfileSetupDialog setup={setup} open={setupOpen} onOpenChange={setSetupOpen} />}

            <header>
                <h1 className="text-2xl font-bold text-ink md:text-3xl">Welcome{name}</h1>
                <p className="mt-1 text-sm text-ink-soft md:text-base">
                    Thanks for joining GR3AT A&apos;s. Here&apos;s how we&apos;ll style your event together.
                </p>
            </header>

            {setup && (
                <div className="flex flex-col gap-3 rounded-xl border border-gold/50 bg-gold/15 px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
                    <p className="flex items-center gap-2 text-sm font-bold text-ink">
                        <Phone className="size-4 shrink-0 text-gold-dark" />
                        Add your contact number to start requesting services.
                    </p>
                    <button type="button" onClick={openSetup} className={cx(goldLink, 'min-h-10 shrink-0 py-1.5')}>
                        Finish setup
                    </button>
                </div>
            )}

            {/* Getting started: the two steps before a project begins. */}
            <section aria-labelledby="getting-started" className="rounded-2xl border border-gold-light bg-cream p-5 md:p-6">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div className="flex items-start gap-3">
                        <span aria-hidden className="hidden size-11 shrink-0 items-center justify-center rounded-xl border border-gold-light bg-white text-gold-dark sm:flex">
                            <Sparkles className="size-5" strokeWidth={1.75} />
                        </span>
                        <div>
                            <h2 id="getting-started" className="text-xl font-bold text-ink">
                                Start your first project
                            </h2>
                            <p className="mt-0.5 text-sm text-ink-soft">Two quick steps, then we take it from there.</p>
                        </div>
                    </div>
                    {setup ? (
                        finishSetup
                    ) : (
                        <Link href="/customer/new-request" className={cx(goldLink, 'min-h-11 shrink-0 px-5 md:min-h-10')}>
                            <FilePlus className="size-4" /> New Service Request
                        </Link>
                    )}
                </div>

                <ol className="mt-4 grid gap-3 sm:grid-cols-2">
                    <li
                        className={cx(
                            'flex items-center gap-3 rounded-xl px-3.5 py-3',
                            setup ? 'border-2 border-gold bg-white' : 'border border-green-600/20 bg-green-50',
                        )}
                    >
                        <span
                            className={cx(
                                'flex size-8 shrink-0 items-center justify-center rounded-full text-sm font-bold text-white',
                                setup ? 'bg-gold' : 'bg-green-600',
                            )}
                        >
                            {setup ? '1' : <Check className="size-4" />}
                        </span>
                        <span className="min-w-0 text-sm">
                            <span className={cx('block font-bold', setup ? 'text-ink' : 'text-green-800')}>{setup ? 'Set up your account' : 'Account set up'}</span>
                            <span className={setup ? 'text-ink-soft' : 'text-green-700'}>{setup ? 'Add your contact number' : 'Contact number saved'}</span>
                        </span>
                    </li>
                    <li
                        className={cx(
                            'flex items-center gap-3 rounded-xl px-3.5 py-3',
                            setup ? 'border border-black/10 bg-white/60' : 'border-2 border-gold bg-white',
                        )}
                    >
                        <span
                            className={cx(
                                'flex size-8 shrink-0 items-center justify-center rounded-full text-sm font-bold',
                                setup ? 'bg-black/10 text-ink-soft' : 'bg-gold text-white',
                            )}
                        >
                            2
                        </span>
                        <span className="min-w-0 text-sm">
                            <span className={cx('block font-bold', setup ? 'text-ink-soft' : 'text-ink')}>Send your first request</span>
                            <span className="text-ink-soft">Date, venue, budget and design</span>
                        </span>
                    </li>
                </ol>
            </section>

            {/* How every project goes, in three phases. */}
            <section aria-labelledby="how-it-works">
                <div className="mb-3 flex flex-wrap items-end justify-between gap-2">
                    <div>
                        <h2 id="how-it-works" className="text-lg font-bold text-ink">
                            How every project goes
                        </h2>
                        <p className="text-sm text-ink-soft">You&apos;ll see where you are on each project&apos;s page.</p>
                    </div>
                    <p className="flex items-center gap-3 text-xs text-ink-soft">
                        <span className="flex items-center gap-1">
                            <WhoTag who="you" /> your turn
                        </span>
                        <span className="flex items-center gap-1">
                            <WhoTag who="us" /> our team
                        </span>
                    </p>
                </div>

                <ol className="grid gap-4 lg:grid-cols-3">
                    {PHASES.map((phase, i) => (
                        <li key={phase.title} className={cx(card, 'p-4')}>
                            <h3 className="font-bold text-ink">
                                <span className="text-gold-dark">{i + 1}</span> · {phase.title}
                            </h3>
                            <p className="text-xs text-ink-soft">{phase.note}</p>
                            <ul className="mt-3 divide-y divide-black/10 border-t border-black/10">
                                {phase.steps.map(({ icon: Icon, title, text, who }) => (
                                    <li key={title} className="flex items-start gap-3 py-2.5">
                                        <span aria-hidden className="flex size-9 shrink-0 items-center justify-center rounded-lg bg-cream text-gold-dark">
                                            <Icon className="size-4.5" />
                                        </span>
                                        <span className="min-w-0">
                                            <span className="flex flex-wrap items-center gap-1.5 text-sm font-bold text-ink">
                                                {title}
                                                {who.map((w) => (
                                                    <WhoTag key={w} who={w} />
                                                ))}
                                            </span>
                                            <span className="mt-0.5 block text-xs leading-relaxed text-ink-soft">{text}</span>
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        </li>
                    ))}
                </ol>
            </section>
        </div>
    );
}

/* ---------------- Event countdown ---------------- */

function Countdown({ event }: { event: NonNullable<DashboardData['countdown']> }) {
    const d = fromISO(event.date);
    const days = event.daysLeft;
    const headline =
        days === 0 ? `Your ${event.title} is today` : days === 1 ? `Your ${event.title} is tomorrow` : `Your ${event.title} is in ${days} days`;
    const longDate = d.toLocaleDateString('en-US', { month: 'long', day: 'numeric', year: 'numeric' });
    const multiDay = event.endDate !== event.date;

    return (
        <section
            aria-label="Your next event"
            className="flex flex-col gap-4 rounded-2xl border border-gold-light bg-cream p-5 md:flex-row md:items-center md:gap-6 md:p-6"
        >
            <div
                aria-hidden
                className="flex shrink-0 items-center gap-2 md:size-28 md:flex-col md:justify-center md:gap-0 md:rounded-2xl md:border md:border-gold-light md:bg-white"
            >
                <span className="text-sm font-extrabold tracking-wide text-gold-dark uppercase">
                    {d.toLocaleDateString('en-US', { month: 'short' })}
                </span>
                <span className="text-2xl font-extrabold text-ink md:text-4xl md:leading-tight">{d.getDate()}</span>
                <span className="text-sm font-bold text-gold-dark">{d.toLocaleDateString('en-US', { weekday: 'long' })}</span>
            </div>

            <div className="min-w-0 flex-1">
                <p className="text-xs font-bold tracking-wide text-gold-dark uppercase">Your next event</p>
                <h2 className="mt-1 text-xl font-bold text-ink md:text-2xl">{headline}</h2>
                <p className="mt-1 text-sm text-ink">
                    {multiDay
                        ? `${formatDate(event.date)} – ${formatDate(event.endDate)}`
                        : `${longDate} · ${formatTime(event.startTime)} – ${formatTime(event.endTime)}`}
                    {event.venue && ` · ${event.venue}`}
                </p>

                <div className="mt-3 max-w-md">
                    <div className="flex gap-1" aria-hidden>
                        {event.steps.map((s) => (
                            <span
                                key={s.label}
                                className={cx(
                                    'h-1.5 flex-1 rounded-full',
                                    (s.state === 'done' || s.state === 'skipped') && 'bg-gold',
                                    s.state === 'current' && 'bg-ink',
                                    s.state === 'locked' && 'border border-gold-light bg-white',
                                    s.state === 'cancelled' && 'bg-red-400',
                                )}
                            />
                        ))}
                    </div>
                    <p className="mt-1.5 text-xs text-ink">
                        {event.code} · Now at {event.currentStep} (step {event.currentNumber} of {event.steps.length}){event.onHold && ' · On hold'}
                    </p>
                </div>
            </div>

            <Link href={event.url} className={cx(outlineLink, 'min-h-11 shrink-0 md:min-h-0')}>
                Open project <ChevronRight className="size-4" />
            </Link>
        </section>
    );
}

/* ---------------- Needs action ---------------- */

function SectionHead({ id, title, count, aside }: { id: string; title: string; count?: number; aside?: ReactNode }) {
    return (
        <div className="flex items-center justify-between gap-3 border-b border-black/10 px-5 py-4">
            <h2 id={id} className="flex items-center gap-2.5 text-lg font-bold text-ink">
                {title}
                {count !== undefined && count > 0 && (
                    <span className="rounded-full bg-gold px-2 py-0.5 text-xs font-extrabold text-white">{count}</span>
                )}
            </h2>
            {aside}
        </div>
    );
}

function Empty({ icon, title, children }: { icon: ReactNode; title: string; children?: ReactNode }) {
    return (
        <div className="flex flex-1 flex-col items-center justify-center gap-1.5 px-5 py-8 text-center">
            <span className="text-gold-dark">{icon}</span>
            <p className="font-bold text-ink">{title}</p>
            {children && <div className="text-sm text-ink-soft">{children}</div>}
        </div>
    );
}

const PER_PAGE = 3;

function ActionNeeded({ actions, pending }: { actions: NonNullable<DashboardData['actions']>; pending: NonNullable<DashboardData['pending']> }) {
    const [page, setPage] = useState(1);
    const pages = Math.max(1, Math.ceil(actions.length / PER_PAGE));
    const current = Math.min(page, pages);
    const shown = actions.slice((current - 1) * PER_PAGE, current * PER_PAGE);

    return (
        <section className={cx(card, 'flex min-w-0 flex-col')} aria-labelledby="needs-action">
            <SectionHead id="needs-action" title="Needs action" count={actions.length} />

            {actions.length > 0 ? (
                <>
                    <ul className="divide-y divide-black/10">
                        {shown.map((a) => (
                            <li key={`${a.projectCode}-${a.title}`} className="flex flex-col gap-3 px-5 py-4 sm:flex-row sm:items-center sm:gap-4">
                                {/* Icon beside the details on every screen; the button goes below on phones. */}
                                <div className="flex min-w-0 flex-1 items-start gap-3.5">
                                    <span
                                        aria-hidden
                                        className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-cream font-bold text-gold-dark"
                                    >
                                        {a.payment ? '₱' : <ClipboardCheck className="size-5" />}
                                    </span>
                                    <div className="min-w-0">
                                        <p className="font-bold text-ink">{a.title}</p>
                                        <p className="mt-0.5 text-xs font-semibold text-ink-soft">
                                            {a.projectCode} · {a.projectTitle}
                                        </p>
                                        <p className="mt-0.5 text-sm text-ink">{a.note}</p>
                                    </div>
                                </div>
                                <Link href={a.url} className={cx(a.payment ? goldLink : outlineLink, 'min-h-11 shrink-0 sm:min-h-0')}>
                                    {a.button}
                                </Link>
                            </li>
                        ))}
                    </ul>

                    {pages > 1 && (
                        <div className="mt-auto flex items-center justify-center gap-3 border-t border-black/10 px-5 py-3">
                            <button
                                type="button"
                                aria-label="Previous page"
                                disabled={current === 1}
                                onClick={() => setPage(current - 1)}
                                className="flex size-9 items-center justify-center rounded-lg border border-black/15 bg-white disabled:opacity-35"
                            >
                                <ChevronLeft className="size-4" />
                            </button>
                            <span className="text-sm font-bold text-ink" aria-live="polite">
                                {current} / {pages}
                            </span>
                            <button
                                type="button"
                                aria-label="Next page"
                                disabled={current === pages}
                                onClick={() => setPage(current + 1)}
                                className="flex size-9 items-center justify-center rounded-lg border border-black/15 bg-white disabled:opacity-35"
                            >
                                <ChevronRight className="size-4" />
                            </button>
                        </div>
                    )}
                </>
            ) : pending.length > 0 ? (
                <Empty
                    icon={<ClipboardCheck className="size-7" />}
                    title={pending.length === 1 ? 'Your request is being reviewed' : 'Your requests are being reviewed'}
                >
                    {pending.map((r) => (
                        <p key={r.code}>
                            <Link href={r.url} className="font-semibold text-gold-dark hover:underline">
                                {r.code} · {r.title}
                            </Link>
                            , sent {formatDate(r.submittedOn)}
                        </p>
                    ))}
                    <p className="mt-1">We&apos;ll contact you to schedule your consultation.</p>
                </Empty>
            ) : (
                <Empty icon={<ClipboardCheck className="size-7" />} title="You're all caught up">
                    Nothing needs you right now. We&apos;ll show it here when something does.
                </Empty>
            )}
        </section>
    );
}

/* ---------------- Upcoming ---------------- */

const UPCOMING_LABEL: Record<NonNullable<DashboardData['upcoming']>[number]['type'], string> = {
    consultation: 'Consultation',
    ocular_visit: 'Ocular visit',
};

function Upcoming({ items }: { items: NonNullable<DashboardData['upcoming']> }) {
    return (
        <section className={cx(card, 'flex min-w-0 flex-col')} aria-labelledby="upcoming">
            <SectionHead id="upcoming" title="Upcoming" aside={<span className="text-sm text-ink-soft">Next 30 days</span>} />

            {items.length > 0 ? (
                <ul className="divide-y divide-black/10">
                    {items.map((u) => {
                        const d = fromISO(u.date);
                        return (
                            <li key={u.id}>
                                <Link href={u.url} className="flex items-center gap-3.5 px-5 py-3.5 transition hover:bg-gold/5">
                                    <span className="w-12 shrink-0 rounded-xl border border-black/15 py-1 text-center">
                                        <span className="block text-[11px] font-bold text-gold-dark uppercase">
                                            {d.toLocaleDateString('en-US', { month: 'short' })}
                                        </span>
                                        <span className="block text-lg leading-tight font-extrabold text-ink">{d.getDate()}</span>
                                    </span>
                                    <span className="min-w-0 flex-1">
                                        <span className="block font-bold text-ink">
                                            {UPCOMING_LABEL[u.type]}
                                            {u.pending && <span className="ml-2 text-xs font-semibold text-gold-dark">Pending</span>}
                                        </span>
                                        <span className="mt-0.5 block text-xs text-ink-soft">
                                            {d.toLocaleDateString('en-US', { weekday: 'short' })} · {formatTime(u.startTime)} –{' '}
                                            {formatTime(u.endTime)} · {u.where}
                                        </span>
                                        <span className="block truncate text-xs text-ink-soft">
                                            {u.code} · {u.title}
                                        </span>
                                    </span>
                                    <ChevronRight aria-hidden className="size-4 shrink-0 text-ink-soft" />
                                </Link>
                            </li>
                        );
                    })}
                </ul>
            ) : (
                <Empty icon={<CalendarDays className="size-7" />} title="Nothing scheduled in the next 30 days">
                    Your consultations and ocular visits show here.
                </Empty>
            )}
        </section>
    );
}
