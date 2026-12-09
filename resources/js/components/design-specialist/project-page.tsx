import { Link, router } from '@inertiajs/react';
import { AlertCircle, ArrowLeft, CalendarClock, CheckCircle2, ClipboardList, Clock, PencilRuler, XCircle } from 'lucide-react';
import { useEffect, useState } from 'react';
import type { ComponentType } from 'react';
import { formatDate, formatWhen } from '@/components/customer/project-types';
import { Pill, cx } from '@/components/dashboard/ui';
import { designTone } from '@/components/design-specialist/assigned-projects';
import { ConsultationPanel, OcularVisitPanel, RequestDetailsPanel } from '@/components/design-specialist/brief-panels';
import ProposalPanel from '@/components/design-specialist/proposal-panel';
import type { ConsultationData, CopyFrom, OcularVisitData, ProjectHeader, ProposalPage, RequestDetailsData, VersionDetail } from '@/components/design-specialist/types';
import { Skeleton } from '@/components/ui/skeleton';

/*
 * Design Specialist > Assigned Projects > one project
 *  - header: code, design status, title, customer, event date and design deadline, then
 *    the "What to do now" band (gold when it's the Design Specialist's turn);
 *  - two tabs: Proposal (the work) and Project specifications (everything needed to make the design), with
 *    the Project specifications tab's sub-tabs Request details, Consultation and Ocular visit, in project order.
 *
 * Only the header and the Proposal tab come with the page. Each Project specifications sub-tab is an optional
 * prop that is fetched the first time the tab opens (a skeleton until then) and kept after
 * that, so a tab nobody opens is never queried. The open tab is kept in the address
 * (?tab=brief&section=ocular), so a refresh reopens it; the same goes for a version's
 * pop-up on the Proposal tab (?version=37, see proposal-panel).
 */

type Tab = 'proposal' | 'brief';
type Section = 'request' | 'consultation' | 'ocular';

const SECTIONS: { key: Section; label: string; prop: 'requestDetails' | 'consultation' | 'ocularVisit' }[] = [
    { key: 'request', label: 'Request details', prop: 'requestDetails' },
    { key: 'consultation', label: 'Consultation', prop: 'consultation' },
    { key: 'ocular', label: 'Ocular visit', prop: 'ocularVisit' },
];

type Props = {
    project: ProjectHeader;
    proposal: ProposalPage;
    /** Deferred: arrives right after the page. */
    copyFrom?: CopyFrom;
    // Optional props: undefined until their tab asks for them.
    requestDetails?: RequestDetailsData;
    consultation?: ConsultationData;
    ocularVisit?: OcularVisitData;
    /** The version pop-up's details (?version=N), asked for by the Proposal tab. */
    versionDetail?: VersionDetail | null;
};

type Loaded = { requestDetails?: RequestDetailsData; consultation?: ConsultationData; ocularVisit?: OcularVisitData };

/** The tab and sub-tab in the address, if any. */
function fromAddress(): { tab: Tab | null; section: Section | null } {
    if (typeof window === 'undefined') return { tab: null, section: null };
    const q = new URLSearchParams(window.location.search);
    const tab = q.get('tab');
    const section = q.get('section');
    return {
        // A version in the address (?version=37) opens on the Proposal tab, where its pop-up is.
        tab: q.get('version') ? 'proposal' : tab === 'proposal' || tab === 'brief' ? tab : null,
        section: SECTIONS.some((s) => s.key === section) ? (section as Section) : null,
    };
}

/** Puts the open tab in the address without a visit (the page's history entry stays the same). */
function toAddress(tab: Tab, section: Section) {
    const url = new URL(window.location.href);
    url.searchParams.set('tab', tab);
    if (tab === 'brief') {
        url.searchParams.set('section', section);
        url.searchParams.delete('version'); // the version pop-up belongs to the Proposal tab
        url.searchParams.delete('view');
    } else url.searchParams.delete('section');
    window.history.replaceState(window.history.state, '', url.toString());
}

export default function ProjectPage({ project, proposal, copyFrom, requestDetails, consultation, ocularVisit }: Props) {
    const initial = fromAddress();
    // Opens on Proposal when it's the Design Specialist's turn, otherwise on the Project specifications.
    const [tab, setTab] = useState<Tab>(initial.tab ?? (project.design.needsAction ? 'proposal' : 'brief'));
    const [section, setSection] = useState<Section>(initial.section ?? 'request');
    const [loaded, setLoaded] = useState<Loaded>({});
    const [loading, setLoading] = useState<Section | null>(null);

    // Keep each Project specifications part once it arrives (a later visit, such as saving a draft, doesn't resend them).
    useEffect(() => {
        setLoaded((l) => ({
            ...l,
            ...(requestDetails !== undefined ? { requestDetails } : {}),
            ...(consultation !== undefined ? { consultation } : {}),
            ...(ocularVisit !== undefined ? { ocularVisit } : {}),
        }));
    }, [requestDetails, consultation, ocularVisit]);

    const propOf = (s: Section) => SECTIONS.find((x) => x.key === s)!.prop;
    const isLoaded = (s: Section) => loaded[propOf(s)] !== undefined;

    // Fetch the open Project specifications part the first time it's shown.
    useEffect(() => {
        if (tab !== 'brief' || isLoaded(section) || loading === section) return;

        setLoading(section);
        router.reload({
            only: [propOf(section)],
            onFinish: () => setLoading((s) => (s === section ? null : s)),
        });
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [tab, section, loaded]);

    const openTab = (t: Tab) => {
        setTab(t);
        toAddress(t, section);
    };
    const openSection = (s: Section) => {
        setSection(s);
        toAddress('brief', s);
    };

    return (
        <div className="mx-auto w-full max-w-[1150px]">
            <Link href="/design-specialist/projects" className="mb-4 inline-flex items-center gap-1.5 text-sm font-bold text-gold-dark hover:underline">
                <ArrowLeft className="size-4" /> Assigned Projects
            </Link>

            {/* overflow-clip (not hidden) keeps the rounded corners without breaking the sticky panel and buttons inside. */}
            <section className="overflow-clip rounded-2xl border border-black/10 bg-white shadow-sm">
                <Header project={project} />
                <WhatToDo project={project} proposal={proposal} />

                <div role="tablist" aria-label="Project" className="flex border-t border-black/10 px-2 sm:px-4">
                    <TabButton active={tab === 'proposal'} onClick={() => openTab('proposal')} icon={PencilRuler}>
                        Proposal
                    </TabButton>
                    <TabButton active={tab === 'brief'} onClick={() => openTab('brief')} icon={ClipboardList}>
                        Project specifications
                    </TabButton>
                </div>

                <div className="min-w-0 border-t border-black/10 p-4 sm:p-5 lg:p-6">
                    {/* Hidden, not removed, on the Project specifications tab: unsaved edits to the version survive a look at the Project specifications. */}
                    <div hidden={tab !== 'proposal'}>
                        <ProposalPanel projectId={project.id} proposal={proposal} copyFrom={copyFrom} />
                    </div>
                    {tab === 'brief' && (
                        <div className="grid gap-4">
                            <div role="tablist" aria-label="Project specifications" className="flex flex-wrap gap-2">
                                {SECTIONS.map((s) => (
                                    <button
                                        key={s.key}
                                        type="button"
                                        role="tab"
                                        aria-selected={section === s.key}
                                        onClick={() => openSection(s.key)}
                                        className={cx(
                                            'inline-flex h-9 items-center rounded-full border px-4 text-sm font-bold whitespace-nowrap transition',
                                            section === s.key ? 'border-ink bg-ink text-white' : 'border-black/15 bg-white text-ink hover:border-gold',
                                        )}
                                    >
                                        {s.label}
                                    </button>
                                ))}
                            </div>

                            {!isLoaded(section) ? (
                                <BriefSkeleton />
                            ) : section === 'request' ? (
                                <RequestDetailsPanel data={loaded.requestDetails!} />
                            ) : section === 'consultation' ? (
                                <ConsultationPanel data={loaded.consultation ?? null} />
                            ) : (
                                <OcularVisitPanel data={loaded.ocularVisit!} />
                            )}
                        </div>
                    )}
                </div>
            </section>
        </div>
    );
}

function Header({ project: p }: { project: ProjectHeader }) {
    const overdue = (() => {
        if (!p.deadline || !p.design.needsAction) return false;
        const [y, m, d] = p.deadline.split('-').map(Number);
        const today = new Date();
        today.setHours(0, 0, 0, 0);
        return new Date(y, m - 1, d) < today;
    })();

    return (
        <div className="px-4 py-4 sm:px-5 lg:px-6">
            <p className="flex flex-wrap items-center gap-2 text-xs font-semibold tracking-wide text-ink-soft uppercase">
                {p.code}
                <Pill tone={designTone(p.design)} className="tracking-normal whitespace-nowrap normal-case">
                    {p.design.label}
                </Pill>
            </p>
            <h1 className="mt-1 text-xl font-bold break-words text-ink sm:text-2xl">{p.title}</h1>

            <dl className="mt-3 grid gap-x-6 gap-y-2 text-sm sm:grid-cols-3">
                <div className="min-w-0">
                    <dt className="text-xs text-ink-soft">Customer</dt>
                    <dd className="font-semibold break-words text-ink">{p.customer}</dd>
                </div>
                <div className="min-w-0">
                    <dt className="text-xs text-ink-soft">Schedule</dt>
                    <dd className="font-semibold text-ink">{formatWhen(p)}</dd>
                </div>
                <div className="min-w-0">
                    <dt className="text-xs text-ink-soft">Design deadline</dt>
                    <dd className={cx('font-semibold', overdue ? 'text-red-700' : p.deadline ? 'text-ink' : 'text-ink-soft')}>
                        {p.deadline ? `${formatDate(p.deadline)}${overdue ? ' · overdue' : ''}` : 'Not set'}
                    </dd>
                </div>
            </dl>
        </div>
    );
}

/** The band under the header: what to do now (gold), or where things stand (grey; red when ended). */
function WhatToDo({ project, proposal }: { project: ProjectHeader; proposal: ProposalPage }) {
    const d = project.design;
    const latest = proposal.history[0]?.version;
    const next = proposal.nextVersion;

    const [title, text, Icon, tone] = ((): [string, string, ComponentType<{ className?: string }>, 'gold' | 'gray' | 'green' | 'red'] => {
        switch (d.key) {
            case 'to_design':
                return [
                    'What to do now',
                    proposal.draft
                        ? 'Finish version 1 and submit it for the Project Manager’s review.'
                        : 'Read the project specifications, then prepare version 1: upload the 2D design and fill in the quotation, and submit it for the Project Manager’s review.',
                    AlertCircle,
                    'gold',
                ];
            case 'revision':
                return [
                    'What to do now',
                    `${proposal.returned ? proposal.returned.by.charAt(0).toUpperCase() + proposal.returned.by.slice(1) : 'A reviewer'} returned version ${latest}. Read the remarks, then submit version ${next}.`,
                    AlertCircle,
                    'gold',
                ];
            case 'pm_review':
                return ['Where things stand', `Version ${latest} is with the Project Manager for review. Nothing needed from you.`, Clock, 'gray'];
            case 'owner_review':
                return ['Where things stand', `Version ${latest} is with the Owner for review. Nothing needed from you.`, Clock, 'gray'];
            case 'customer_review':
                return ['Where things stand', `Version ${latest} is with the customer for review. Nothing needed from you.`, Clock, 'gray'];
            case 'approved':
                return ['Where things stand', `The customer approved version ${latest}. The design is final.`, CheckCircle2, 'green'];
            default:
                return ['Where things stand', `This project is ${(project.statusName ?? 'closed').toLowerCase()}. Nothing needed from you.`, XCircle, 'red'];
        }
    })();

    return (
        <div
            className={cx(
                'flex items-start gap-3 border-t px-4 py-3 sm:px-5 lg:px-6',
                tone === 'gold' && 'border-gold/30 bg-gold/10',
                tone === 'gray' && 'border-black/10 bg-black/[0.03]',
                tone === 'green' && 'border-green-200 bg-green-50',
                tone === 'red' && 'border-red-200 bg-red-50',
            )}
        >
            <Icon
                className={cx(
                    'mt-0.5 size-5 shrink-0',
                    tone === 'gold' && 'text-gold-dark',
                    tone === 'gray' && 'text-ink-soft',
                    tone === 'green' && 'text-green-700',
                    tone === 'red' && 'text-red-700',
                )}
            />
            <div className="min-w-0">
                <p
                    className={cx(
                        'text-sm font-bold',
                        tone === 'gold' && 'text-gold-dark',
                        tone === 'gray' && 'text-ink',
                        tone === 'green' && 'text-green-800',
                        tone === 'red' && 'text-red-800',
                    )}
                >
                    {title}
                </p>
                <p className="text-sm text-ink">{text}</p>
            </div>
            {project.deadline && d.needsAction && (
                <span className="ml-auto hidden shrink-0 items-center gap-1.5 text-xs text-ink-soft sm:inline-flex">
                    <CalendarClock className="size-4" /> Due {formatDate(project.deadline)}
                </span>
            )}
        </div>
    );
}

function TabButton({
    active,
    onClick,
    icon: Icon,
    children,
}: {
    active: boolean;
    onClick: () => void;
    icon: ComponentType<{ className?: string }>;
    children: string;
}) {
    return (
        <button
            type="button"
            role="tab"
            aria-selected={active}
            onClick={onClick}
            className={cx(
                '-mb-px inline-flex h-12 items-center gap-2 border-b-2 px-4 text-sm font-bold transition',
                active ? 'border-gold text-ink' : 'border-transparent text-ink-soft hover:text-ink',
            )}
        >
            <Icon className="size-4" />
            {children}
        </button>
    );
}

/** Grey placeholder shaped like a Project specifications part, while it loads. */
function BriefSkeleton() {
    return (
        <div className="grid gap-4" aria-busy="true" aria-label="Loading">
            <div className="rounded-xl border border-black/10 p-4 sm:p-5">
                <Skeleton className="h-5 w-40" />
                <div className="mt-4 grid gap-3 sm:grid-cols-3">
                    <Skeleton className="h-10 w-full" />
                    <Skeleton className="h-10 w-full" />
                    <Skeleton className="h-10 w-full" />
                </div>
                <Skeleton className="mt-4 h-4 w-full max-w-lg" />
                <Skeleton className="mt-2 h-4 w-2/3 max-w-md" />
            </div>
            <div className="rounded-xl border border-black/10 p-4 sm:p-5">
                <Skeleton className="h-5 w-32" />
                <Skeleton className="mt-3 h-28 w-full" />
            </div>
        </div>
    );
}
