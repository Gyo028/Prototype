import { useForm } from '@inertiajs/react';
import { Pencil, UserRound } from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { useState } from 'react';
import PhMobileInput, { isPhMobile, toLocalMobile } from '@/components/auth/ph-mobile-input';
import VenueInput from '@/components/customer/venue-input';
import { cx, inputClass } from '@/components/dashboard/ui';
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';

/*
 * "Welcome to GR3AT A's": the one step a new Google account needs before its first service
 * request. It opens by itself on the first visit to the dashboard, and again from "Finish
 * setup". The name and email from Google are shown with "Edit name"; the Philippine mobile
 * number is required; company and address are optional. Saving goes through My Profile's
 * update (PATCH /customer/profile), which comes back to the dashboard with requests unlocked.
 */

export type ProfileSetup = {
    firstName: string;
    lastName: string;
    email: string;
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

const initials = (first: string, last: string) => `${first.trim()[0] ?? ''}${last.trim()[0] ?? ''}`.toUpperCase() || '?';

function Field({ id, label, required, error, children }: { id: string; label: string; required?: boolean; error?: string; children: ReactNode }) {
    return (
        <div className="grid content-start gap-1.5">
            <label htmlFor={id} className="text-sm font-bold text-ink">
                {label} {required ? <span className="text-red-600">*</span> : <span className="font-normal text-ink-soft">(optional)</span>}
            </label>
            {children}
            {error && (
                <p id={`${id}-message`} className="text-xs font-bold text-red-600">
                    {error}
                </p>
            )}
        </div>
    );
}

export default function ProfileSetupDialog({ setup, open, onOpenChange }: { setup: ProfileSetup; open: boolean; onOpenChange: (open: boolean) => void }) {
    const { data, setData, patch, transform, processing, errors, setError, clearErrors } = useForm<SetupForm>({
        first_name: setup.firstName,
        last_name: setup.lastName,
        contact_number: '',
        company_name: setup.companyName,
        address: setup.address,
    });

    // The name fields open by themselves when Google gave no full name.
    const [editName, setEditName] = useState(!setup.firstName || !setup.lastName);
    const showName = editName || !!errors.first_name || !!errors.last_name;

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
            if (found.first_name || found.last_name) setEditName(true);
            window.setTimeout(() => document.getElementById(Object.keys(found)[0])?.focus(), 0);
            return;
        }

        // The server keeps 09XXXXXXXXX.
        transform((d) => ({ ...d, contact_number: toLocalMobile(d.contact_number) }));
        patch('/customer/profile', { preserveScroll: true, onSuccess: () => onOpenChange(false) });
    };

    const fullName = `${data.first_name} ${data.last_name}`.trim();

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[calc(100dvh-2rem)] gap-0 overflow-y-auto p-0 sm:max-w-lg">
                <div className="flex items-center gap-3 border-b border-black/10 bg-cream px-5 py-4 pr-12 sm:px-6">
                    <span aria-hidden className="flex size-11 shrink-0 items-center justify-center rounded-full bg-gold font-bold text-white">
                        {initials(data.first_name, data.last_name)}
                    </span>
                    <div className="min-w-0">
                        <DialogTitle className="text-lg font-bold text-ink">Welcome to GR3AT A&apos;s{data.first_name.trim() ? `, ${data.first_name.trim()}` : ''}!</DialogTitle>
                        <DialogDescription className="text-sm text-ink-soft">One last thing before your first request</DialogDescription>
                    </div>
                </div>

                <form onSubmit={submit} noValidate>
                    <div className="grid gap-4 px-5 py-4 sm:px-6">
                        {showName ? (
                            <div className="grid gap-4 sm:grid-cols-2">
                                <Field id="first_name" label="First Name" required error={errors.first_name}>
                                    <input id="first_name" value={data.first_name} onChange={(e) => change('first_name', e.target.value)} maxLength={50} autoComplete="given-name" className={cx(inputClass, errors.first_name && errorInput)} />
                                </Field>
                                <Field id="last_name" label="Last Name" required error={errors.last_name}>
                                    <input id="last_name" value={data.last_name} onChange={(e) => change('last_name', e.target.value)} maxLength={50} autoComplete="family-name" className={cx(inputClass, errors.last_name && errorInput)} />
                                </Field>
                            </div>
                        ) : (
                            <div className="flex items-center justify-between gap-3 rounded-lg bg-black/[0.04] px-3 py-2 text-sm">
                                <span className="flex min-w-0 items-center gap-2 text-ink-soft">
                                    <UserRound className="size-4 shrink-0" />
                                    <span className="truncate">
                                        <span className="font-bold text-ink">{fullName}</span> · {setup.email}
                                    </span>
                                </span>
                                <button type="button" onClick={() => setEditName(true)} className="inline-flex shrink-0 items-center gap-1 font-bold text-gold-dark hover:underline">
                                    <Pencil className="size-3.5" /> Edit name
                                </button>
                            </div>
                        )}

                        <Field id="contact_number" label="Contact Number" required error={errors.contact_number}>
                            <PhMobileInput
                                id="contact_number"
                                value={data.contact_number}
                                onChange={(digits) => change('contact_number', digits)}
                                hasError={!!errors.contact_number}
                                describedBy="contact_number-message"
                                className="h-10"
                                autoFocus
                            />
                            {!errors.contact_number && <p className="text-xs text-ink-soft">So our Project Manager can reach you about your requests.</p>}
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

                        <Field id="address" label="Address" error={errors.address}>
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
                    </div>

                    <div className="flex flex-col-reverse gap-2 border-t border-black/10 px-5 py-3 sm:flex-row sm:items-center sm:justify-between sm:px-6">
                        <button type="button" onClick={() => onOpenChange(false)} className="min-h-10 rounded-lg px-3 text-sm font-bold text-ink-soft hover:bg-black/5">
                            I&apos;ll do this later
                        </button>
                        <button
                            type="submit"
                            disabled={processing}
                            className="inline-flex min-h-10 items-center justify-center gap-2 rounded-lg bg-gold px-6 text-sm font-bold text-white transition hover:bg-gold-dark disabled:opacity-60"
                        >
                            {processing && <Spinner />}
                            Save and start
                        </button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}
