import { Check, X } from 'lucide-react';
import { cn } from '@/lib/utils';

/*
 * Live feedback while creating a password, in one line. Only the length is required
 * (8 characters, the server's rule: AppServiceProvider). Once it is met, the line names
 * one missing extra at a time (an uppercase letter, a number, a symbol); each one adds a bar.
 */

export const MIN_PASSWORD = 8;

const EXTRAS: { tip: string; test: (p: string) => boolean }[] = [
    { tip: 'an uppercase letter', test: (p) => /[a-z]/.test(p) && /[A-Z]/.test(p) },
    { tip: 'a number', test: (p) => /\d/.test(p) },
    { tip: 'a symbol', test: (p) => /[^A-Za-z0-9]/.test(p) },
];

const LEVELS = [
    { label: 'Too short', bar: 'bg-red-500', text: 'text-red-600' },
    { label: 'Weak', bar: 'bg-red-500', text: 'text-red-600' },
    { label: 'Fair', bar: 'bg-amber-500', text: 'text-amber-700' },
    { label: 'Good', bar: 'bg-[#C99A2E]', text: 'text-[#8A6D0B]' },
    { label: 'Strong', bar: 'bg-green-600', text: 'text-green-700' },
];

/** The bars and the message keep a fixed height, so the field beside it stays level while typing. */
const LINE = 'min-h-[1.125rem] text-xs leading-[1.125rem]';

export function PasswordStrength({ password }: { password: string }) {
    const long = password.length >= MIN_PASSWORD;
    const missing = EXTRAS.filter((e) => !e.test(password));
    // Below the minimum it is "Too short" whatever else it has; then 1 to 4 bars.
    const level = long ? 1 + EXTRAS.length - missing.length : 0;
    const { label, bar, text } = LEVELS[level];

    return (
        <div className="grid gap-1.5" aria-live="polite">
            <div className="grid h-1 grid-cols-4 gap-1" aria-hidden="true">
                {[1, 2, 3, 4].map((n) => (
                    <span key={n} className={cn('rounded-full', password && n <= Math.max(level, 1) ? bar : 'bg-black/10')} />
                ))}
            </div>
            <p className={LINE}>
                {!password ? (
                    <span className="text-ink-soft">At least {MIN_PASSWORD} characters.</span>
                ) : (
                    <>
                        <span className={cn('font-bold', text)}>{label}</span>
                        <span className="text-ink-soft">
                            {' · '}
                            {!long
                                ? `${password.length}/${MIN_PASSWORD} characters`
                                : missing.length
                                  ? `add ${missing[0].tip} to make it stronger`
                                  : 'nice one'}
                        </span>
                    </>
                )}
            </p>
        </div>
    );
}

/** Under Confirm Password, while typing: whether the two match. Lines up with the meter beside it. */
export function PasswordMatch({ password, confirmation }: { password: string; confirmation: string }) {
    const same = password === confirmation;

    return (
        <div className="grid gap-1.5" aria-live="polite">
            <div className="h-1" aria-hidden="true" />
            <p className={cn(LINE, 'flex items-center gap-1 font-bold', same ? 'text-green-700' : 'text-red-600')}>
                {confirmation && (
                    <>
                        {same ? <Check className="size-3.5" /> : <X className="size-3.5" />}
                        {same ? 'Passwords match' : "Passwords don't match yet"}
                    </>
                )}
            </p>
        </div>
    );
}
