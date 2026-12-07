import { Head, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { initials } from '@/components/dashboard/app-shell';
import { Field, GoldButton, inputClass, PageHeader, Panel } from '@/components/dashboard/ui';
import RoleLayout from '@/layouts/role-layout';

type Props = {
    profile: {
        firstName: string;
        lastName: string;
        email: string;
        contactNumber: string | null;
        position: string | null;
        /** Owner and Technical Admin accounts have none, so there's no contact number to keep. */
        hasEmployeeRecord: boolean;
    };
    updateUrl: string;
};

/**
 * My Profile for every staff role, laid out like the customer's. The name and contact number
 * are the ones printed on work orders and contracts; the sign-in email is shown only.
 */
export default function StaffProfile({ profile, updateUrl }: Props) {
    const { data, setData, patch, processing, errors } = useForm({
        first_name: profile.firstName,
        last_name: profile.lastName,
        contact_number: profile.contactNumber ?? '',
    });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        patch(updateUrl, { preserveScroll: true });
    };

    const name = `${profile.firstName} ${profile.lastName}`.trim();

    return (
        <RoleLayout>
            <Head title="My Profile" />

            <div className="max-w-3xl">
                <PageHeader title="My Profile" description="Your details, as they appear to customers and on work orders." />

                <form onSubmit={submit} noValidate>
                    <Panel className="space-y-5 p-5 md:p-7">
                        <div className="flex items-center gap-3">
                            <span className="flex size-12 shrink-0 items-center justify-center rounded-full bg-gold text-sm font-bold text-white">{initials(name || 'U')}</span>
                            <div className="min-w-0">
                                <p className="truncate font-bold text-ink">{name || 'Your name'}</p>
                                {profile.position && <p className="text-sm text-ink-soft">{profile.position}</p>}
                            </div>
                        </div>

                        <div className="border-t border-black/10" />

                        <h2 className="text-base font-bold text-ink">Account</h2>

                        <div className="grid gap-5 sm:grid-cols-2">
                            <Field label="First Name" htmlFor="first_name" required error={errors.first_name}>
                                <input
                                    id="first_name"
                                    className={inputClass}
                                    value={data.first_name}
                                    onChange={(e) => setData('first_name', e.target.value)}
                                    maxLength={50}
                                    autoComplete="given-name"
                                />
                            </Field>
                            <Field label="Last Name" htmlFor="last_name" required error={errors.last_name}>
                                <input
                                    id="last_name"
                                    className={inputClass}
                                    value={data.last_name}
                                    onChange={(e) => setData('last_name', e.target.value)}
                                    maxLength={50}
                                    autoComplete="family-name"
                                />
                            </Field>
                        </div>

                        <Field label="Email Address" htmlFor="email">
                            <input id="email" type="email" className={inputClass} value={profile.email} disabled readOnly />
                            <p className="text-xs text-ink-soft">Your sign-in email. The Technical Administrator can change it.</p>
                        </Field>

                        {profile.hasEmployeeRecord && (
                            <>
                                <div className="border-t border-black/10" />
                                <h2 className="text-base font-bold text-ink">Contact details</h2>
                                <Field label="Contact Number" htmlFor="contact_number" required error={errors.contact_number}>
                                    <input
                                        id="contact_number"
                                        type="tel"
                                        inputMode="tel"
                                        className={inputClass}
                                        value={data.contact_number}
                                        onChange={(e) => setData('contact_number', e.target.value)}
                                        maxLength={20}
                                        placeholder="09XXXXXXXXX"
                                        autoComplete="tel"
                                    />
                                    {!errors.contact_number && <p className="text-xs text-ink-soft">09XXXXXXXXX or +639XXXXXXXXX. Shown on work orders and contracts.</p>}
                                </Field>
                            </>
                        )}

                        <div className="flex justify-end">
                            <GoldButton type="submit" disabled={processing} className="min-h-11 w-full px-6 sm:w-auto">
                                Save profile
                            </GoldButton>
                        </div>
                    </Panel>
                </form>
            </div>
        </RoleLayout>
    );
}
