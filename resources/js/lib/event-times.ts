/*
 * The start and end time of a standard event (HH:MM), the same rules as the server
 * (App\Support\EventTimes):
 *
 *  - an event runs at least MIN_EVENT_HOURS;
 *  - it may run past midnight: an end time at or before the start time is on the next
 *    day (6:00 PM – 2:00 AM), and ends by 2:00 AM at the latest. The event keeps one
 *    event date, the day it starts.
 */

export const MIN_EVENT_HOURS = 6;

/** The latest an event that runs past midnight can end, on the next day. */
export const LATEST_END = '02:00';

export const toMinutes = (time: string) => Number(time.slice(0, 2)) * 60 + Number(time.slice(3, 5));

/** True when the end time is on the next day. */
export const pastMidnight = (start: string, end: string) => toMinutes(end) <= toMinutes(start);

/** How long the event runs, in minutes. */
export function eventMinutes(start: string, end: string) {
    const minutes = toMinutes(end) - toMinutes(start);
    return minutes <= 0 ? minutes + 24 * 60 : minutes;
}

/** Why the times don't work, or null when they do. */
export function eventTimeProblem(start: string, end: string): string | null {
    if (pastMidnight(start, end) && toMinutes(end) > toMinutes(LATEST_END)) return 'An event that runs past midnight must end by 2:00 AM.';
    if (eventMinutes(start, end) < MIN_EVENT_HOURS * 60) return `The event must run at least ${MIN_EVENT_HOURS} hours.`;
    return null;
}

/** "8 hours", "6 hours 30 minutes". */
export function durationLabel(start: string, end: string) {
    const minutes = eventMinutes(start, end);
    const hours = Math.floor(minutes / 60);
    const rest = minutes % 60;
    return `${hours} hour${hours === 1 ? '' : 's'}${rest ? ` ${rest} minutes` : ''}`;
}
