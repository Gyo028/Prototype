import { useForm } from '@inertiajs/react';
import { IdCard } from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import PhMobileInput, { isPhMobile, toLocalMobile } from '@/components/auth/ph-mobile-input';
import VenueInput from '@/components/customer/venue-input';
import { cx, inputClass } from '@/components/dashboard/ui';
import { Spinner } from '@/components/ui/spinner';

/*
 * Dashboard > "Finish setting up your account", for a customer without a contact number
 * yet (an account made with "Continue with Google"). A Philippine mobile number is
 * required; company and address are optional. The name fields show only when Google
 * gave no full name. Saving goes through My Profile's update (PATCH /customer/profile),
 * which comes back to the dashboard with Request New Service unlocked.
 */

export type ProfileSetup = {
    firstName: string;
    lastName: string;
    companyName: string;
    address: string;
    addressSearch: boolean;
};

type SetupForm = {
    first_name: string;
    last_name: string;
    contact_number: string;
    company_name: string;
    address: string;
};

const FILL_OUT = 'Please fill out this field.';
const errorInput = 'border-red-500 focus:border-red-500 focus:ring-red-500/20';

function Field({ id, label, required, error, hint, className, children }: { id: string; label: string; required?: boolean; error?: string; hint?: string; className?: string; children: ReactNode }) {
    return (
        <div className={cx('grid content-start gap-1.5', className)}>
            <label htmlFor={id} className="text-sm font-bold text-ink">
                {label} {required ? <span className="text-red-600">*</span> : <span className="font-normal text-ink-soft">(optional)</span>}
            </label>
            {children}
            {(error || hint) && (
                <p id={`${id}-message`} className={cx('text-xs', error ? 'font-bold text-red-600' : 'text-ink-soft')}>
                    {error ?? hint}
                </p>
            )}
        </div>
    );
}

export default function ProfileSetupCard({ setup }: { setup: ProfileSetup }) {
    // Asked only when Google gave no full name; otherwise sent as it is.
    const askName = !setup.firstName || !setup.lastName;

    const { data, setData, patch, transform, processing, errors, setError, clearErrors } = useForm<SetupForm>({
        first_name: setup.firstName,
        last_name: setup.lastName,
        contact_number: '',
        company_name: setup.companyName,
        address: setup.address,
    });

    const change = (field: keyof SetupForm, value: string) => {
        setData(field, value);
        clearErrors(field);
    };

    const submit = (e: FormEvent) => {
        e.preventDefault();

        const found: Partial<Record<keyof SetupForm, string>> = {};
        if (!data.first_name.trim()) found.first_name = FILL_OUT;
        if (!data.last_name.trim()) found.last_name = FILL_OUT;
        if (!data.contact_number) found.contact_number = FILL_OUT;
        else if (!isPhMobile(data.contact_number)) found.contact_number = 'Enter the 10 digits of a Philippine mobile number, starting with 9.';

        if (Object.keys(found).length) {
            setError(found);
            document.getElementById(Object.keys(found)[0])?.focus();
            return;
        }

        // The server keeps 09XXXXXXXXX.
        transform((d) => ({ ...d, contact_number: toLocalMobile(d.contact_number) }));
        patch('/customer/profile', { preserveScroll: true });
    };

    return (
        <section aria-labelledby="setup-title" className="rounded-2xl border-2 border-gold bg-cream p-5 md:p-6">
            <h2 id="setup-title" className="flex items-center gap-2 text-lg font-bold text-ink">
                <IdCard className="size-5 text-gold-dark" /> Finish setting up your account
            </h2>
            <p className="mt-1 text-sm text-ink-soft">We need a contact number before you can request a service, so we can reach you about it.</p>

            <form onSubmit={submit} noValidate className="mt-4 grid gap-4 sm:grid-cols-2">
                {askName && (
                    <>
                        <Field id="first_name" label="First Name" required error={errors.first_name}>
                            <input id="first_name" value={data.first_name} onChange={(e) => change('first_name', e.target.value)} maxLength={50} autoComplete="given-name" className={cx(inputClass, errors.first_name && errorInput)} />
                        </Field>
                        <Field id="last_name" label="Last Name" required error={errors.last_name}>
                            <input id="last_name" value={data.last_name} onChange={(e) => change('last_name', e.target.value)} maxLength={50} autoComplete="family-name" className={cx(inputClass, errors.last_name && errorInput)} />
                        </Field>
                    </>
                )}
                <Field id="contact_number" label="Contact Number" required error={errors.contact_number} hint="Philippine mobile only: the 10 digits after +63.">
                    <PhMobileInput
                        id="contact_number"
                        value={data.contact_number}
                        onChange={(digits) => change('contact_number', digits)}
                        hasError={!!errors.contact_number}
                        describedBy="contact_number-message"
                        className="h-10"
                        autoFocus
                    />
                </Field>
                <Field id="company_name" label="Company / Organization" error={errors.company_name}>
                    <input
                        id="company_name"
                        value={data.company_name}
                        onChange={(e) => change('company_name', e.target.value)}
                        maxLength={100}
                        autoComplete="organization"
                        placeholder="Enter company name"
                        className={cx(inputClass, errors.company_name && errorInput)}
                    />
                </Field>
                <Field id="address" label="Address" error={errors.address} hint={setup.addressSearch ? 'Start typing to pick from suggestions.' : undefined} className="sm:col-span-2">
                    <VenueInput
                        id="address"
                        enabled={setup.addressSearch}
                        hint={false}
                        placeholder="House no., street, city"
                        value={data.address}
                        location={null}
                        onChange={(address) => change('address', address)}
                        hasError={!!errors.address}
                    />
                </Field>
                <div className="flex justify-end sm:col-span-2">
                    <button
                        type="submit"
                        disabled={processing}
                        className="inline-flex min-h-11 items-center justify-center gap-2 rounded-lg bg-gold px-6 text-sm font-bold text-white transition hover:bg-gold-dark disabled:opacity-60 md:min-h-10"
                    >
                        {processing && <Spinner />}
                        Save and continue
                    </button>
                </div>
            </form>
        </section>
    );
}
