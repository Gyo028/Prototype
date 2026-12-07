import { Link } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';
import { BILLING_URL, BillLinkCard } from '@/components/project-manager/billing/billing-parts';
import { StepIntro } from '@/components/project-manager/steps/step-ui';
import type { StepProps } from '@/components/project-manager/steps/step-ui';

/*
 * Contract > Payments: the bills issued after the contract (the final bill and any
 * additional charges), each linking to its page in Billing & Payments, where payments are
 * verified or recorded, charges added and disputes handled.
 *
 * Fabrication starts once the contract is verified; the project can be completed even
 * while the final bill is still unpaid, since completion and payment are tracked separately.
 */
export default function PaymentsStep({ project, usingSample }: StepProps) {
    const bills = (project.billCards ?? []).filter((b) => b.kind !== 'reservation_fee');

    return (
        <>
            <StepIntro title="Payments">The final bill and any additional charges. Open a bill to verify its payment or record cash or cheque.</StepIntro>

            <div className="grid gap-3">
                {bills.length > 0 ? (
                    bills.map((b) => <BillLinkCard key={b.id} bill={b} />)
                ) : (
                    <p className="rounded-xl border border-dashed border-black/15 p-4 text-sm text-ink-soft">
                        {usingSample ? 'Bills show here with the real data.' : 'The final bill is issued when the customer signs the contract.'}
                    </p>
                )}
                {!usingSample && (
                    <Link
                        href={`${BILLING_URL}/projects/${project.id}`}
                        className="inline-flex w-full items-center justify-center gap-1.5 rounded-lg border border-gold bg-white px-4 py-2 text-sm font-bold text-ink hover:bg-gold/10 sm:w-auto sm:justify-self-end"
                    >
                        Open in Billing &amp; Payments <ArrowRight className="size-4" />
                    </Link>
                )}
            </div>
        </>
    );
}
