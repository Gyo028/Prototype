import { Check, Loader2, MapPin } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { KeyboardEvent } from 'react';
import { cx, inputClass } from '@/components/dashboard/ui';

/*
 * The venue field with place suggestions (Google Places, through the server: VenuePlaces).
 *
 * After 3 letters and a short pause in typing it lists up to five places in the Philippines;
 * picking one fills in its full address and keeps its map location (place id and
 * coordinates). Typing over a picked place forgets that location, so a venue typed by hand
 * is saved as text only. Without suggestions (no key, or the daily quota is used up) it is
 * a plain text box.
 *
 * One session token covers the typing and the pick, so Google counts them as one session.
 */

export type VenueLocation = { placeId: string; latitude: number; longitude: number } | null;

type Suggestion = { placeId: string; name: string; address: string };

/** Waits this long after the last key before asking, so each venue costs a few calls. */
const PAUSE_MS = 400;
const MIN_LETTERS = 3;

/**
 * A session token Google accepts: up to 36 URL-safe characters. Built from getRandomValues,
 * which works on plain http:// pages too (randomUUID needs https or localhost).
 */
const newSession = () => {
    const bytes = new Uint8Array(24);
    crypto.getRandomValues(bytes);
    return Array.from(bytes, (b) => 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789-_'[b % 64]).join('').slice(0, 32);
};

/** "SMX Convention Center, Seashell Lane, Pasay" without repeating the name when the address starts with it. */
const joinPlace = (name: string, address: string) => (!address ? name : !name || address.startsWith(name) ? address : `${name}, ${address}`);

export default function VenueInput({
    id,
    value,
    location,
    onChange,
    enabled,
    placeholder,
    hasError,
    endpoint = '/customer/venues',
    inputClassName,
    hint = true,
}: {
    id: string;
    value: string;
    location: VenueLocation;
    /** The text, and the map location when a suggestion was picked (null when typed by hand). */
    onChange: (venue: string, location: VenueLocation) => void;
    /** False when the server has no Google key: a plain text box. */
    enabled: boolean;
    placeholder: string;
    hasError?: boolean;
    /** Where the suggestions come from: '/customer/venues' when logged in, '/places' for visitors (the register page). */
    endpoint?: string;
    /** In place of the dashboard's input style (e.g. the register page's taller fields). */
    inputClassName?: string;
    /** The line under the field; off when the page has its own. */
    hint?: boolean;
}) {
    const [suggestions, setSuggestions] = useState<Suggestion[]>([]);
    const [open, setOpen] = useState(false);
    const [active, setActive] = useState(-1);
    const [loading, setLoading] = useState(false);
    const [picking, setPicking] = useState(false);
    const session = useRef(newSession());
    const timer = useRef<ReturnType<typeof setTimeout> | null>(null);
    const latest = useRef('');

    useEffect(() => () => {
        if (timer.current) clearTimeout(timer.current);
    }, []);

    const search = (text: string) => {
        if (timer.current) clearTimeout(timer.current);
        const q = text.trim();
        latest.current = q;
        if (!enabled || q.length < MIN_LETTERS) {
            setSuggestions([]);
            setOpen(false);
            return;
        }

        timer.current = setTimeout(async () => {
            setLoading(true);
            try {
                const res = await fetch(`${endpoint}?${new URLSearchParams({ q, session: session.current })}`, {
                    headers: { Accept: 'application/json' },
                    credentials: 'same-origin',
                });
                const data = res.ok ? ((await res.json()) as { suggestions: Suggestion[] }) : { suggestions: [] };
                // Only the answer for the latest text counts.
                if (latest.current !== q) return;
                setSuggestions(data.suggestions);
                setActive(-1);
                setOpen(data.suggestions.length > 0);
            } catch {
                setSuggestions([]);
                setOpen(false);
            } finally {
                setLoading(false);
            }
        }, PAUSE_MS);
    };

    const pick = async (s: Suggestion) => {
        setOpen(false);
        setPicking(true);
        // Fill in what the suggestion shows right away; the full address and coordinates follow.
        onChange(joinPlace(s.name, s.address), null);
        try {
            const res = await fetch(`${endpoint}/${encodeURIComponent(s.placeId)}?${new URLSearchParams({ session: session.current })}`, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });
            if (res.ok) {
                const { place } = (await res.json()) as { place: { placeId: string; name: string; address: string; latitude: number; longitude: number } };
                onChange(joinPlace(place.name, place.address).slice(0, 255), { placeId: place.placeId, latitude: place.latitude, longitude: place.longitude });
            }
        } catch {
            // Keeps the text without a map location.
        } finally {
            setPicking(false);
            // The session ends with the pick; the next search starts a new one.
            session.current = newSession();
        }
    };

    const onKeyDown = (e: KeyboardEvent<HTMLInputElement>) => {
        if (!open || suggestions.length === 0) return;
        if (e.key === 'ArrowDown') {
            e.preventDefault();
            setActive((i) => (i + 1) % suggestions.length);
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            setActive((i) => (i <= 0 ? suggestions.length - 1 : i - 1));
        } else if (e.key === 'Enter' && active >= 0) {
            e.preventDefault();
            pick(suggestions[active]);
        } else if (e.key === 'Escape') {
            setOpen(false);
        }
    };

    const listId = `${id}-suggestions`;

    return (
        <div>
            {/* The icon and the suggestion list are placed against the input alone, not the hint under it. */}
            <div className="relative">
                {enabled && (
                    <span className="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-ink-soft">
                        {loading || picking ? (
                            <Loader2 className="size-4 animate-spin" />
                        ) : location ? (
                            <Check className="size-4 text-green-600" aria-label="Location found on the map" />
                        ) : (
                            <MapPin className="size-4" />
                        )}
                    </span>
                )}
                <input
                    id={id}
                    data-error={hasError ? '' : undefined}
                    className={cx(inputClassName ?? inputClass, enabled && 'pl-9')}
                    maxLength={255}
                    placeholder={placeholder}
                    autoComplete="off"
                    role={enabled ? 'combobox' : undefined}
                    aria-expanded={enabled ? open : undefined}
                    aria-controls={enabled ? listId : undefined}
                    aria-autocomplete={enabled ? 'list' : undefined}
                    aria-activedescendant={open && active >= 0 ? `${listId}-${active}` : undefined}
                    value={value}
                    onChange={(e) => {
                        // Typing over a picked place forgets its map location.
                        onChange(e.target.value, null);
                        search(e.target.value);
                    }}
                    onKeyDown={onKeyDown}
                    onFocus={() => suggestions.length > 0 && !location && setOpen(true)}
                    // Later than the click on a suggestion, so the click still lands.
                    onBlur={() => setTimeout(() => setOpen(false), 150)}
                />

                {open && (
                    <ul id={listId} role="listbox" className="absolute z-20 mt-1 w-full overflow-hidden rounded-lg border border-black/15 bg-white shadow-lg">
                        {suggestions.map((s, i) => (
                            <li
                                key={s.placeId}
                                id={`${listId}-${i}`}
                                role="option"
                                aria-selected={i === active}
                                onMouseDown={(e) => e.preventDefault()}
                                onClick={() => pick(s)}
                                onMouseEnter={() => setActive(i)}
                                className={cx('flex cursor-pointer items-start gap-2 px-3 py-2', i === active ? 'bg-gold/10' : 'bg-white')}
                            >
                                <MapPin className="mt-0.5 size-4 shrink-0 text-gold-dark" />
                                <span className="min-w-0">
                                    <span className="block truncate text-sm font-bold text-ink">{s.name}</span>
                                    {s.address && <span className="block truncate text-xs text-ink-soft">{s.address}</span>}
                                </span>
                            </li>
                        ))}
                        {/* Required when Google results are shown without a Google map. */}
                        <li aria-hidden className="border-t border-black/10 px-3 py-1.5 text-right text-[10px] text-ink-soft">
                            Powered by Google
                        </li>
                    </ul>
                )}
            </div>

            {enabled && hint && (
                <span className="mt-1 block text-[11px] text-ink-soft">
                    {location ? 'Found on the map.' : 'Start typing to pick from suggestions, or type the address yourself.'}
                </span>
            )}
        </div>
    );
}
