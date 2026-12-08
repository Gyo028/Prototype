import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import { PageHeader, Panel, Switch } from '@/components/dashboard/ui';
import TechnicalAdminLayout from '@/layouts/technical-admin-layout';

/*
 * Technical Admin > Demo Mode: one switch that lets the Project Manager record
 * outcomes before the booked start time.
 */

export default function DemoMode({ on }: { on: boolean }) {
    const [saving, setSaving] = useState(false);

    const toggle = (value: boolean) => {
        setSaving(true);
        router.patch('/technical-admin/demo-mode', { on: value }, { preserveScroll: true, onFinish: () => setSaving(false) });
    };

    return (
        <TechnicalAdminLayout>
            <Head title="Demo Mode" />
            <PageHeader title="Demo Mode" description="Lift the start-time rules for a demonstration" />

            <Panel className="max-w-2xl">
                <div className="flex items-start gap-4">
                    <div className="flex-1">
                        <p className="text-base font-bold text-ink">Record outcomes before the booked time</p>
                        <p className="mt-1 text-sm text-ink-soft">
                            When this is on, the Project Manager can record a consultation outcome and an ocular visit's site assessment
                            right away, even if the booking is on a later date. All other rules stay the same.
                        </p>
                    </div>
                    <div className={saving ? 'pointer-events-none opacity-60' : undefined}>
                        <Switch checked={on} onChange={toggle} label="Demo mode" />
                    </div>
                </div>
            </Panel>
        </TechnicalAdminLayout>
    );
}
