import { router, usePage } from '@inertiajs/react';
import { Loader2 } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import DatePicker from '@/components/customer/date-picker';
import { addDaysISO, formatDate, isSunday } from '@/components/customer/project-types';
import type { DeadlineCalendar as CalendarData } from '@/data/project-manager/projects';

/*
 * The proposal deadline calendar: the customer's date picker, with the chosen Design
 * Specialist's other proposal deadlines as dots (the tooltip names the projects) and the
 * event date outlined. Days before the minimum, Sundays, holidays and the event onward
 * can't be picked; the same rules are checked on the server (DesignDeadlines).
 */

/** Loads the calendar of one designer (the optional prop deadlineCalendar) when the designer changes. */
export function useDeadlineCalendar(designerId: number | null) {
    const { deadlineCalendar } = usePage<{ deadlineCalendar?: CalendarData }>().props;
    const [loadedFor, setLoadedFor] = useState<number | null>(null);
    const [loading, setLoading] = useState(false);

    useEffect(() => {
        if (designerId === null || designerId === loadedFor) return;
        router.reload({
            only: ['deadlineCalendar'],
            data: { designer: designerId },
            onStart: () => setLoading(true),
            onFinish: () => {
                setLoading(false);
                setLoadedFor(designerId);
            },
        });
    }, [designerId, loadedFor]);

    return { calendar: designerId !== null && loadedFor === designerId ? deadlineCalendar : undefined, loading };
}

type Props = {
    value: string;
    onChange: (date: string) => void;
    calendar: CalendarData | undefined;
    loading: boolean;
    /** A revision allows an earlier date (2 days instead of 3). */
    revision: boolean;
    eventDate: string;
    /** For the legend: "Bianca's other deadlines". */
    designerName: string | null;
    hasError?: boolean;
};

export default function DeadlineCalendar({ value, onChange, calendar, loading, revision, eventDate, designerName, hasError }: Props) {
    const min = calendar ? (revision ? calendar.revisionEarliest : calendar.earliest) : '';
    const days = revision ? 2 : 3;

    // Sundays and holidays, with their reason, between the first and the last day allowed.
    // Holidays get their own colour in the calendar (holidayDates).
    const { closed, holidays } = useMemo(() => {
        const out: Record<string, string> = {};
        const off: Record<string, string> = {};
        if (!calendar || !min) return { closed: out, holidays: off };
        for (let d = min; d <= calendar.latest; d = addDaysISO(d, 1)) {
            if (calendar.holidays[d]) off[d] = `Closed for ${calendar.holidays[d]}.`;
            else if (isSunday(d)) out[d] = 'No deadlines on Sundays.';
        }
        return { closed: out, holidays: off };
    }, [calendar, min]);

    // Their other deadlines: "Also due: PRJ-S-26-0012, PRJ-C-26-0003"
    const markers = useMemo(
        () => Object.fromEntries(Object.entries(calendar?.busy ?? {}).map(([d, codes]) => [d, `Also due: ${codes.join(', ')}`])),
        [calendar],
    );

    if (!calendar) {
        return (
            <div className="flex min-h-64 items-center justify-center gap-2 rounded-xl border border-black/15 bg-white text-sm text-ink-soft">
                {loading ? <Loader2 className="size-4 animate-spin" /> : null}
                {loading ? 'Loading the deadlines…' : 'Pick a Design Specialist first.'}
            </div>
        );
    }

    const first = designerName?.split(' ')[0];
    const alsoDue = value ? calendar.busy[value] : undefined;

    return (
        <div className="grid gap-1.5">
            <DatePicker
                value={value}
                onChange={onChange}
                minDate={min}
                maxDate={calendar.latest}
                disabledDates={[]}
                unavailableDates={closed}
                holidayDates={holidays}
                tooSoonText={`Give the Design Specialist at least ${days} days.`}
                afterMaxText={`The deadline must be before the event (${formatDate(eventDate)}).`}
                markers={markers}
                markerLabel={first ? `${first}'s other deadlines` : 'Other deadlines'}
                eventDate={eventDate}
                hint={`At least ${days} days from today, Monday to Saturday except holidays, and before the event.`}
                hasError={hasError}
            />
            {alsoDue && <p className="rounded-lg bg-sky-50 px-2.5 py-1.5 text-xs text-sky-900">Also due that day: {alsoDue.join(', ')}</p>}
        </div>
    );
}
