import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { cx } from '@/components/dashboard/ui';

/*
 * The "how this step works" lines of the request form, each placed beside the
 * action it explains (like the numbered lines of the QR Ph payment guide).
 *
 *  - StepHint: a gold line for something the customer does. `n` numbers it in
 *    the order of the step; leave it out when the number already sits beside
 *    the section title (StepNumber).
 *  - StepNote: a grey line for a panel that only shows results (preview, quotation).
 */

/** The gold number beside an action's title. */
export function StepNumber({ n }: { n: number }) {
    return (
        <span className="inline-flex size-5 shrink-0 items-center justify-center rounded-full bg-gold text-[11px] font-bold text-white" aria-hidden="true">
            {n}
        </span>
    );
}

export function StepHint({ n, className, children }: { n?: number; className?: string; children: ReactNode }) {
    return (
        <div className={cx('flex items-start gap-2 rounded-lg bg-gold/10 px-2.5 py-2 text-[11px] leading-relaxed text-ink', className)}>
            {n !== undefined && <StepNumber n={n} />}
            <p className={cx('min-w-0', n !== undefined && 'pt-px')}>{children}</p>
        </div>
    );
}

export function StepNote({ icon: Icon, className, children }: { icon: LucideIcon; className?: string; children: ReactNode }) {
    return (
        <div className={cx('flex items-start gap-2 rounded-lg bg-neutral-100 px-2.5 py-2 text-[11px] leading-relaxed text-ink-soft', className)}>
            <Icon className="mt-px size-3.5 shrink-0" aria-hidden="true" />
            <p className="min-w-0">{children}</p>
        </div>
    );
}
