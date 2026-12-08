import { cn } from '@/lib/utils';

/*
 * A Philippine mobile number: the flag and "+63" are fixed in front, and the customer types
 * the 10 digits starting with 9 ("917 123 4567"). Pasting "0917…" or "+63 917…" is cleaned
 * up. The value is the 10 digits; toLocalMobile() turns it into 09XXXXXXXXX, the way the
 * server keeps it (Customer::normalizeMobile).
 */

/** "+63 917-123 4567", "09171234567" or "9171234567" -> "9171234567" (at most 10 digits). */
export function toMobileDigits(raw: string): string {
    let digits = raw.replace(/\D/g, '');
    if (digits.startsWith('63')) digits = digits.slice(2);
    else if (digits.startsWith('0')) digits = digits.slice(1);
    return digits.slice(0, 10);
}

/** "9171234567" -> "09171234567"; empty stays empty. */
export const toLocalMobile = (digits: string) => (digits ? `0${digits}` : '');

/** Ten digits starting with 9. */
export const isPhMobile = (digits: string) => /^9\d{9}$/.test(digits);

/** "9171234567" -> "917 123 4567" while typing. */
const spaced = (digits: string) => [digits.slice(0, 3), digits.slice(3, 6), digits.slice(6)].filter(Boolean).join(' ');

/** The Philippine flag, drawn here so it shows on every device (Windows has no flag emoji). */
function PhFlag() {
    return (
        <svg viewBox="0 0 30 15" className="h-3.5 w-7 shrink-0 rounded-[2px] shadow-[0_0_0_0.5px_rgba(0,0,0,0.15)]" aria-hidden="true">
            <rect width="30" height="7.5" fill="#0038A8" />
            <rect y="7.5" width="30" height="7.5" fill="#CE1126" />
            <polygon points="0,0 13,7.5 0,15" fill="#FFFFFF" />
            <circle cx="4.5" cy="7.5" r="1.6" fill="#FCD116" />
            <circle cx="1.4" cy="2" r="0.6" fill="#FCD116" />
            <circle cx="1.4" cy="13" r="0.6" fill="#FCD116" />
            <circle cx="10" cy="7.5" r="0.6" fill="#FCD116" />
        </svg>
    );
}

export default function PhMobileInput({
    id,
    value,
    onChange,
    hasError,
    className,
    describedBy,
    autoFocus,
    tabIndex,
}: {
    id: string;
    /** The 10 digits, e.g. "9171234567". */
    value: string;
    onChange: (digits: string) => void;
    hasError?: boolean;
    className?: string;
    describedBy?: string;
    autoFocus?: boolean;
    tabIndex?: number;
}) {
    return (
        <div
            className={cn(
                'flex h-11 items-center overflow-hidden rounded-lg border border-black/15 bg-white focus-within:border-[#C99A2E] focus-within:ring-[3px] focus-within:ring-[#C99A2E]/30',
                hasError && 'border-red-500 focus-within:border-red-500 focus-within:ring-red-500/20',
                className,
            )}
        >
            <span className="flex h-full shrink-0 items-center gap-2 border-r border-black/15 bg-black/[0.03] px-3 text-sm font-bold text-ink-soft">
                <PhFlag />
                +63
            </span>
            <input
                id={id}
                name={id}
                type="tel"
                inputMode="numeric"
                autoComplete="tel-national"
                placeholder="917 123 4567"
                value={spaced(value)}
                onChange={(e) => onChange(toMobileDigits(e.target.value))}
                autoFocus={autoFocus}
                tabIndex={tabIndex}
                aria-invalid={hasError ? true : undefined}
                aria-describedby={describedBy}
                className="h-full min-w-0 flex-1 bg-transparent px-3 text-base outline-none placeholder:text-muted-foreground md:text-sm"
            />
        </div>
    );
}
