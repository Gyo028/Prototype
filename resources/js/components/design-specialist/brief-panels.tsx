import { Download, Eye, FileText, Image as ImageIcon, Info, MapPin, MessagesSquare, Video } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import PhotoViewer from '@/components/customer/photo-viewer';
import { budgetLabel, formatDate, formatTime, formatWhen, requestedNote } from '@/components/customer/project-types';
import { Block, Description, LayoutAndQuotation, Pairs, RequestFiles } from '@/components/customer/request-details';
import { Pill } from '@/components/dashboard/ui';
import type { PillTone } from '@/components/dashboard/ui';
import type { ConsultationData, OcularVisitData, OutcomeFile, RequestDetailsData } from '@/components/design-specialist/types';
import VenueLink from '@/components/venue-link';

/*
 * Design Specialist > project > Project specifications: everything needed to make the design, in
 * the project's order (Request details, Consultation, Ocular visit). View-only.
 * Each one arrives only when its tab is first opened (see project-page).
 */

/** "Nov 20, 2026 · 2:00 PM" from an ISO time. */
const stamp = (iso: string | null) =>
    iso
        ? new Date(iso).toLocaleString('en-US', { month: 'short', day: 'numeric', year: 'numeric', hour: 'numeric', minute: '2-digit' })
        : null;

function Section({ title, aside, children }: { title: string; aside?: ReactNode; children: ReactNode }) {
    return (
        <section className="rounded-xl border border-black/10 p-4 sm:p-5">
            <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                <h3 className="font-bold text-ink">{title}</h3>
                {aside}
            </div>
            {children}
        </section>
    );
}

function Empty({ children }: { children: ReactNode }) {
    return (
        <p className="flex items-start gap-2 rounded-xl border border-dashed border-black/15 p-4 text-sm text-ink-soft">
            <Info className="mt-0.5 size-4 shrink-0" />
            <span>{children}</span>
        </p>
    );
}

/** The writing a reviewer or the PM recorded, keeping its line breaks. */
function Notes({ text }: { text: string | null }) {
    return text ? <p className="text-sm whitespace-pre-line text-ink">{text}</p> : <p className="text-sm text-ink-soft">Nothing was written.</p>;
}

/* ---------------- Request details ---------------- */

export function RequestDetailsPanel({ data }: { data: RequestDetailsData }) {
    const r = data.request;
    const custom = r.requestType === 'custom';

    const rows: [string, ReactNode, string | null][] = [
        [custom ? 'Project' : 'Event type', custom ? (r.projectTitle ?? r.title) : (r.eventType ?? '—'), null],
        [custom ? 'Dates' : 'Date and time', formatWhen(r), custom ? requestedNote(r, 'date') : requestedNote(r, 'date', 'time')],
        ['Venue', <VenueLink venue={r.venue} mapUrl={r.venueMap} />, requestedNote(r, 'venue')],
        ...(r.guests ? ([['Guests', String(r.guests), requestedNote(r, 'guests')]] as [string, ReactNode, string | null][]) : []),
        ['Budget', budgetLabel(r.budgetMin, r.budgetMax), requestedNote(r, 'budget')],
        ...(!custom
            ? ([['Services', r.services.length ? r.services.map((s) => s.name).join(', ') : 'None', null]] as [string, ReactNode, string | null][])
            : []),
    ];

    return (
        <div className="grid gap-4">
            <Section title="Event details" aside={<span className="text-xs text-ink-soft">As agreed at the consultation</span>}>
                <Pairs rows={rows} columns={3} />
                <div className="mt-4">
                    <Block title="Customer's description">
                        <Description text={r.description} />
                    </Block>
                </div>
            </Section>

            {!custom && (
                <Section title="Customer's preliminary layout">
                    <div className="grid gap-4">
                        <LayoutAndQuotation request={r} layout={data.layout} staff />
                    </div>
                </Section>
            )}

            <Section title={`Reference files · ${r.files.length}`}>
                <RequestFiles files={r.files} />
            </Section>
        </div>
    );
}

/* ---------------- Consultation ---------------- */

const DECISION_TONES: Record<string, PillTone> = { Proceed: 'green', 'On hold': 'yellow', 'Do not proceed': 'red' };

export function ConsultationPanel({ data }: { data: ConsultationData }) {
    if (!data) return <Empty>No consultation has been recorded yet. Its summary shows here once the Project Manager records it.</Empty>;

    const how =
        data.mode === 'online'
            ? 'Online'
            : data.mode === 'face_to_face'
              ? `Face to face${data.place ? ` · ${data.place}` : ''}`
              : null;

    return (
        <Section
            title="Consultation summary"
            aside={
                data.decision && (
                    <Pill tone={DECISION_TONES[data.decision] ?? 'gray'} className="whitespace-nowrap">
                        {data.decision}
                    </Pill>
                )
            }
        >
            <p className="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-ink-soft">
                <span className="inline-flex items-center gap-1.5">
                    <MessagesSquare className="size-3.5" /> {formatDate(data.date)} · {formatTime(data.startTime)} – {formatTime(data.endTime)}
                </span>
                {how && (
                    <span className="inline-flex items-center gap-1.5">
                        {data.mode === 'online' ? <Video className="size-3.5" /> : <MapPin className="size-3.5" />} {how}
                    </span>
                )}
                <span>
                    Recorded by {data.recordedBy}
                    {stamp(data.recordedAt) && ` · ${stamp(data.recordedAt)}`}
                </span>
            </p>

            <div className="mt-4 grid gap-4">
                <Block title="What was discussed">
                    <Notes text={data.summary} />
                </Block>
                {data.additionalNotes && (
                    <Block title="Special requests or changes">
                        <Notes text={data.additionalNotes} />
                    </Block>
                )}
                {data.notesFile && (
                    <Block title="Consultation notes file">
                        <FileLine file={data.notesFile} />
                    </Block>
                )}
                <Pairs
                    rows={[
                        ['Ocular visit', data.ocularVisitRequired === null ? '—' : data.ocularVisitRequired ? 'Required' : 'Not needed'],
                        ['Customer decision', data.decision ?? '—'],
                    ]}
                />
            </div>
        </Section>
    );
}

/* ---------------- Ocular visit ---------------- */

function FileLine({ file }: { file: OutcomeFile }) {
    return (
        <div className="flex items-center gap-3 rounded-lg border border-black/10 px-3 py-2 text-sm">
            <FileText className="size-4 shrink-0 text-gold-dark" />
            <span className="min-w-0 flex-1 truncate text-ink" title={file.name}>
                {file.name}
            </span>
            {file.viewable && (
                <a href={file.url} target="_blank" rel="noopener" className="inline-flex items-center gap-1 text-xs font-bold text-gold-dark hover:underline">
                    <Eye className="size-3.5" /> View
                </a>
            )}
            <a href={`${file.url}?download=1`} className="inline-flex items-center gap-1 text-xs font-bold text-gold-dark hover:underline">
                <Download className="size-3.5" /> Download
            </a>
        </div>
    );
}

export function OcularVisitPanel({ data }: { data: OcularVisitData }) {
    const [photo, setPhoto] = useState<number | null>(null);

    if (!data.required) return <Empty>No ocular visit needed (decided at the consultation).</Empty>;

    const v = data.visit;
    if (!v) {
        return (
            <Empty>
                The ocular visit hasn&apos;t been recorded yet
                {data.bookedFor ? ` (booked for ${formatDate(data.bookedFor)})` : ''}. The site assessment shows here once the Project Manager
                records it.
            </Empty>
        );
    }

    return (
        <div className="grid gap-4">
            <Section title="Ocular visit summary" aside={<Pill tone="gray">Held</Pill>}>
                <p className="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-ink-soft">
                    <span className="inline-flex items-center gap-1.5">
                        <MapPin className="size-3.5" /> {formatDate(v.date)} · at the venue
                    </span>
                    <span>
                        Recorded by {v.recordedBy}
                        {stamp(v.recordedAt) && ` · ${stamp(v.recordedAt)}`}
                    </span>
                </p>

                <div className="mt-4 grid gap-4">
                    <Block title="Findings">
                        <Notes text={v.findings} />
                    </Block>
                    <Block title="Site assessment report">
                        {v.report ? <FileLine file={v.report} /> : <p className="text-sm text-ink-soft">No report was uploaded.</p>}
                    </Block>
                    {v.attachments.length > 0 && (
                        <Block title="Other files">
                            <div className="grid gap-2">
                                {v.attachments.map((f) => (
                                    <FileLine key={f.id} file={f} />
                                ))}
                            </div>
                        </Block>
                    )}
                </div>
            </Section>

            <Section title={`Venue photos · ${v.photos.length}`}>
                {v.photos.length === 0 ? (
                    <p className="inline-flex items-center gap-1.5 text-sm text-ink-soft">
                        <ImageIcon className="size-4" /> No venue photos were uploaded.
                    </p>
                ) : (
                    <ul className="grid grid-cols-3 gap-2 sm:grid-cols-4 lg:grid-cols-6">
                        {v.photos.map((p, i) => (
                            <li key={p.id}>
                                <button
                                    type="button"
                                    onClick={() => setPhoto(i)}
                                    className="block w-full overflow-hidden rounded-lg border border-black/10 focus-visible:ring-2 focus-visible:ring-gold"
                                    aria-label={`Open ${p.name}`}
                                >
                                    <img src={p.url} alt={p.name} loading="lazy" className="aspect-square w-full bg-black/5 object-cover" />
                                </button>
                            </li>
                        ))}
                    </ul>
                )}
            </Section>

            <PhotoViewer photos={v.photos} index={photo} onIndex={setPhoto} caption={`Ocular visit on ${formatDate(v.date)}`} />
        </div>
    );
}
