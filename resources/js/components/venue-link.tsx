import { cx } from '@/components/dashboard/ui';

/** A Google Maps search for a venue typed by hand (the backend sends the exact place when it has one). */
function searchUrl(venue: string) {
    return `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(venue)}`;
}

/** The venue as a link that opens Google Maps in a new tab. */
export default function VenueLink({ venue, mapUrl, className }: { venue: string; mapUrl?: string | null; className?: string }) {
    if (!venue.trim()) return <>{venue}</>;

    return (
        <a
            href={mapUrl ?? searchUrl(venue)}
            target="_blank"
            rel="noopener noreferrer"
            title="Open in Google Maps"
            className={cx('underline decoration-black/25 underline-offset-2 transition hover:text-gold-dark hover:decoration-current', className)}
        >
            {venue}
        </a>
    );
}
