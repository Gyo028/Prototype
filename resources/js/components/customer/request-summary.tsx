import { Link } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import type { ReactNode } from 'react';
import { budgetLabel, formatDate, formatTime, formatWhen, peso, requestedNote } from '@/components/customer/project-types';
import type { RequestDetail, RequestLayout } from '@/components/customer/project-types';
import { Description, LayoutAndQuotation, Pairs, RequestFiles, spanDays } from '@/components/customer/request-details';
import VenueLink from '@/components/venue-link';

/*
 * Customer > My Projects > Project Details > View full request.
 * Everything the customer submitted, on one page, read-only:
 *   Event (or Project) · Venue and budget · Initial layout and quotation
 *   (standard only) · Description and reference files.
 *
 * "Print or save as PDF" uses the browser's print; the back link and the
 * button itself are left out of the printout (print:hidden).
 */

type Props = {
    request: RequestDetail;
    layout: RequestLayout | null;
    /** For the back link's label: "Project details" once approved, "Request details" before. */
    isProject: boolean;
};

export default function RequestSummary({ request: r, layout, isProject }: Props) {
    const custom = r.requestType === 'custom';
    const days = spanDays(r.startDate, r.endDate);

    return (
        <div className="mx-auto w-full max-w-[1150px]">
            <Link
                href={`/customer/requests/${r.id}`}
                className="mb-4 inline-flex items-center gap-1.5 text-sm font-bold text-gold-dark hover:underline print:hidden"
            >
                <ArrowLeft className="size-4" /> {isProject ? 'Project details' : 'Request details'}
            </Link>

            <section className="overflow-hidden rounded-2xl border border-black/10 bg-white shadow-sm print:rounded-none print:border-0 print:shadow-none">
                <div className="flex flex-col gap-3 px-4 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-5 lg:px-6">
                    <div className="min-w-0">
                        <p className="text-xs font-semibold tracking-wide text-ink-soft uppercase">
                            {r.code} · {custom ? 'Custom project' : 'Standard event styling'}
                        </p>
                        <h1 className="mt-1 text-xl font-bold break-words text-ink sm:text-2xl">{r.title}</h1>
                        <p className="mt-0.5 text-sm text-ink-soft">
                            {r.changes ? `Sent on ${formatDate(r.requestDate)}, updated at your consultation` : `Your request, as sent on ${formatDate(r.requestDate)}`}
                        </p>
                    </div>
                    <button
                        type="button"
                        onClick={() => window.print()}
                        className="inline-flex shrink-0 items-center justify-center gap-1.5 rounded-lg border border-black/15 bg-white px-3 py-2 text-sm font-bold text-ink hover:border-gold sm:py-1.5 print:hidden"
                    >
                        <Printer className="size-4" /> Print or save as PDF
                    </button>
                </div>

                {custom ? (
                    <Section title="Project">
                        <Pairs
                            rows={[
                                ['Project title', r.projectTitle ?? '—'],
                                [days === 1 ? 'Date' : 'Dates', formatWhen(r), requestedNote(r, 'date')],
                                ['Length', `${days} ${days === 1 ? 'day' : 'days'}`],
                            ]}
                            columns={3}
                        />
                    </Section>
                ) : (
                    <Section title="Event">
                        <Pairs
                            rows={[
                                ['Event type', r.eventType ?? '—'],
                                ['Date', formatDate(r.startDate), requestedNote(r, 'date')],
                                ['Time', r.startTime && r.endTime ? `${formatTime(r.startTime)} – ${formatTime(r.endTime)}` : '—', requestedNote(r, 'time')],
                                ['Guests', r.guests === null ? '—' : String(r.guests), requestedNote(r, 'guests')],
                            ]}
                            columns={4}
                        />
                    </Section>
                )}

                <Section title="Venue and budget">
                    <Pairs
                        rows={[
                            [custom ? 'Venue or mall location' : 'Venue', <VenueLink venue={r.venue} mapUrl={r.venueMap} />, requestedNote(r, 'venue')],
                            [r.exactBudget ? 'Budget' : 'Budget range', budgetLabel(r.budgetMin, r.budgetMax), requestedNote(r, 'budget')],
                            ['Reservation fee', peso(r.reservationFee)],
                        ]}
                        columns={3}
                    />
                    <p className="mt-3 text-xs text-ink-soft">
                        The reservation fee is 10% of {r.reservationFeeBasis}, billed after your consultation once you decide to proceed. It reserves
                        your date and is deducted from your final bill.
                    </p>
                </Section>

                {custom ? (
                    <Section title="Quotation">
                        <p className="text-sm text-ink-soft">Custom projects are quoted with the design proposal.</p>
                    </Section>
                ) : (
                    <Section title="Initial layout and quotation">
                        <div className="grid gap-5">
                            <LayoutAndQuotation request={r} layout={layout} />
                        </div>
                    </Section>
                )}

                <Section title={`Description and reference files (${r.files.length})`}>
                    <div className="grid gap-5 lg:grid-cols-2">
                        <Description text={r.description} />
                        <RequestFiles files={r.files} />
                    </div>
                </Section>
            </section>
        </div>
    );
}

function Section({ title, children }: { title: string; children: ReactNode }) {
    return (
        <div className="border-t border-black/10 px-4 py-4 sm:px-5 lg:px-6 print:break-inside-avoid">
            <h2 className="mb-3 text-xs font-bold tracking-wide text-ink-soft uppercase">{title}</h2>
            {children}
        </div>
    );
}
