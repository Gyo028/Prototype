import { Head, useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import { useState } from 'react';
import { PrivacyDialog, TermsDialog } from '@/components/auth/legal-dialogs';
import PhMobileInput, { isPhMobile, toLocalMobile } from '@/components/auth/ph-mobile-input';
import VenueInput from '@/components/customer/venue-input';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';
import { login } from '@/routes';

/*
 * After "Continue with Google" with no account yet: the name and email come from Google,
 * and the customer adds what Google doesn't give (a Philippine mobile number, optional
 * company and address). Creating the account agrees to the terms. The account is then
 * made, already verified, and signed in (GoogleController::store). The same checks as
 * the register page.
 */

type Props = {
    google: { email: string; first_name: string; last_name: string };
    /** True when a Google key is set: the address field suggests places as they type. */
    addressSearch?: boolean;
};

type FinishForm = {
    first_name: string;
    last_name: string;
    contact_number: string;
    company_name: string;
    address: string;
};

type Field = keyof FinishForm;

const FIELD_ORDER: Field[] = ['first_name', 'last_name', 'contact_number', 'company_name', 'address'];
const FILL_OUT = 'Please fill out this field.';

function validate(data: FinishForm): Partial<Record<Field, string>> {
    const errors: Partial<Record<Field, string>> = {};

    for (const field of ['first_name', 'last_name', 'contact_number'] as Field[]) {
        if (data[field].trim() === '') errors[field] = FILL_OUT;
    }
    if (!errors.first_name && data.first_name.trim().length > 50) errors.first_name = 'Keep it to 50 characters or fewer.';
    if (!errors.last_name && data.last_name.trim().length > 50) errors.last_name = 'Keep it to 50 characters or fewer.';
    // contact_number holds the 10 digits after +63 (PhMobileInput).
    if (!errors.contact_number && !isPhMobile(data.contact_number)) {
        errors.contact_number = 'Enter the 10 digits of a Philippine mobile number, starting with 9.';
    }
    if (data.company_name.trim().length > 100) errors.company_name = 'Keep the company name to 100 characters or fewer.';
    if (data.address.trim().length > 255) errors.address = 'Keep the address to 255 characters or fewer.';

    return errors;
}

const fieldClass = 'h-11 rounded-lg border-black/15 bg-white focus-visible:border-[#C99A2E] focus-visible:ring-[#C99A2E]/30';
const errorFieldClass = 'border-red-500 focus-visible:border-red-500 focus-visible:ring-red-500/20';

function FieldMessage({ id, error, hint, className }: { id?: string; error?: string; hint?: ReactNode; className?: string }) {
    return (
        <p id={id} className={cn('min-h-5 text-sm leading-5', error ? 'text-red-600' : 'text-xs text-ink-soft', className)} role={error ? 'alert' : undefined}>
            {error ?? hint}
        </p>
    );
}

export default function GoogleFinish({ google, addressSearch = false }: Props) {
    const [termsOpen, setTermsOpen] = useState(false);
    const [privacyOpen, setPrivacyOpen] = useState(false);

    const { data, setData, post, transform, processing, errors, setError, clearErrors } = useForm<FinishForm>({
        first_name: google.first_name,
        last_name: google.last_name,
        contact_number: '',
        company_name: '',
        address: '',
    });

    const focusFirst = (failed: Partial<Record<string, string>>) => {
        const first = FIELD_ORDER.find((field) => failed[field]);
        if (first) document.getElementById(first)?.focus();
    };

    const change = (field: Field, value: string) => {
        setData(field, value);
        if (errors[field]) clearErrors(field);
    };

    const submit = (e: FormEvent) => {
        e.preventDefault();
        const failed = validate(data);

        if (Object.keys(failed).length > 0) {
            clearErrors();
            setError(failed as Record<Field, string>);
            focusFirst(failed);
            return;
        }

        // The server keeps 09XXXXXXXXX.
        transform((d) => ({ ...d, contact_number: toLocalMobile(d.contact_number) }));
        post('/auth/google/finish', { onError: (serverErrors) => focusFirst(serverErrors) });
    };

    const textField = (
        field: Field,
        label: string,
        opts: { required?: boolean; type?: string; autoComplete: string; placeholder: string; maxLength?: number; hint?: ReactNode; inputMode?: 'tel' | 'text'; autoFocus?: boolean },
    ) => (
        <div className="grid gap-2">
            <Label htmlFor={field} className="font-bold">
                {label} {opts.required ? <span className="text-red-600">*</span> : <span className="font-normal text-ink-soft">(optional)</span>}
            </Label>
            <Input
                id={field}
                name={field}
                type={opts.type ?? 'text'}
                inputMode={opts.inputMode}
                value={data[field]}
                onChange={(e) => change(field, e.target.value)}
                autoComplete={opts.autoComplete}
                placeholder={opts.placeholder}
                maxLength={opts.maxLength}
                autoFocus={opts.autoFocus}
                aria-invalid={errors[field] ? true : undefined}
                aria-describedby={`${field}-message`}
                className={cn(fieldClass, errors[field] && errorFieldClass)}
            />
            <FieldMessage id={`${field}-message`} error={errors[field]} hint={opts.hint} />
        </div>
    );

    return (
        <>
            <Head title="Finish your account" />
            <form onSubmit={submit} noValidate className="flex flex-col gap-5">
                <div className="rounded-lg bg-black/[0.04] px-3 py-2 text-center text-sm text-ink">
                    Signed in with Google as <span className="font-bold break-all">{google.email}</span>
                </div>

                <div className="grid gap-x-5 gap-y-3 sm:grid-cols-2">
                    {textField('first_name', 'First Name', { required: true, autoComplete: 'given-name', placeholder: 'Enter your first name', maxLength: 50 })}
                    {textField('last_name', 'Last Name', { required: true, autoComplete: 'family-name', placeholder: 'Enter your last name', maxLength: 50 })}
                    <div className="grid gap-2">
                        <Label htmlFor="contact_number" className="font-bold">
                            Contact Number <span className="text-red-600">*</span>
                        </Label>
                        <PhMobileInput
                            id="contact_number"
                            value={data.contact_number}
                            onChange={(digits) => change('contact_number', digits)}
                            hasError={!!errors.contact_number}
                            describedBy="contact_number-message"
                            autoFocus
                        />
                        <FieldMessage id="contact_number-message" error={errors.contact_number} hint="Philippine mobile only: the 10 digits after +63." />
                    </div>
                    {textField('company_name', 'Company / Organization', { autoComplete: 'organization', placeholder: 'Enter company name', maxLength: 100 })}
                    <div className="grid gap-2 sm:col-span-2">
                        <Label htmlFor="address" className="font-bold">
                            Address <span className="font-normal text-ink-soft">(optional)</span>
                        </Label>
                        <VenueInput
                            id="address"
                            endpoint="/places"
                            enabled={addressSearch}
                            hint={false}
                            inputClassName={cn(fieldClass, 'w-full border px-3 text-sm outline-none focus-visible:ring-[3px]', errors.address && errorFieldClass)}
                            placeholder="House no., street, city"
                            value={data.address}
                            location={null}
                            onChange={(address) => change('address', address)}
                            hasError={!!errors.address}
                        />
                        <FieldMessage id="address-message" error={errors.address} hint={addressSearch ? 'Start typing to pick from suggestions.' : undefined} />
                    </div>
                </div>

                <Button
                    type="submit"
                    className="mx-auto h-11 w-full rounded-full bg-[#C99A2E] font-bold tracking-wide text-[#1F2023] uppercase shadow-sm transition-[background-color,box-shadow] duration-300 hover:bg-[#D8AB3E] hover:shadow-[0_0_20px_rgba(201,154,46,0.55)] focus-visible:bg-[#D8AB3E] focus-visible:outline-none sm:w-1/2"
                    disabled={processing}
                >
                    {processing && <Spinner />}
                    Create Account
                </Button>
                {/* Creating the account is agreeing: no checkbox. The links open the full text to read. */}
                <p className="-mt-2 text-center text-xs text-ink-soft">
                    By creating an account, you agree to our{' '}
                    <button type="button" onClick={() => setTermsOpen(true)} className="font-bold text-[#C99A2E] underline hover:text-[#A67C1F]">
                        Terms &amp; Conditions
                    </button>{' '}
                    and{' '}
                    <button type="button" onClick={() => setPrivacyOpen(true)} className="font-bold text-[#C99A2E] underline hover:text-[#A67C1F]">
                        Privacy Policy
                    </button>
                    .
                </p>
                <TermsDialog open={termsOpen} onOpenChange={setTermsOpen} />
                <PrivacyDialog open={privacyOpen} onOpenChange={setPrivacyOpen} />

                <div className="text-center text-sm text-ink">
                    Not you?{' '}
                    <TextLink href={login()} className="font-bold text-[#C99A2E] underline decoration-[#C99A2E] hover:text-[#A67C1F]">
                        Back to log in
                    </TextLink>
                </div>
            </form>
        </>
    );
}

GoogleFinish.layout = {
    variant: 'register',
    title: 'Finish your account',
    description: 'Add your contact number to finish creating your account.',
};
