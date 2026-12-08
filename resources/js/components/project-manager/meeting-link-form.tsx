import { router } from '@inertiajs/react';
import { Loader2, Send } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { cx, inputClass } from '@/components/dashboard/ui';
import { PROJECTS_URL } from '@/components/project-manager/steps/step-ui';

/*
 * The meeting link of an online consultation, inside the booked consultation's card.
 * The Project Manager pastes the link (e.g. Google Meet) and sends it: it is saved and
 * emailed to the customer, and can be changed and sent again. It is not required
 * before recording the outcome.
 */
export default function MeetingLinkForm({ projectId, link: sent }: { projectId: number; link: string | null }) {
    const [link, setLink] = useState(sent ?? '');
    const [error, setError] = useState('');
    const [saving, setSaving] = useState(false);

    const send = () => {
        const text = link.trim();
        if (!text) return setError('Paste the meeting link.');
        if (!/^https:\/\/\S+$/i.test(text)) return setError('Enter a valid meeting link that starts with https://.');
        setError('');

        router.patch(
            `${PROJECTS_URL}/${projectId}/consultation/meeting-link`,
            { link: text },
            {
                preserveScroll: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
                onSuccess: () => toast.success('The meeting link was emailed to the customer.'),
                onError: (err) => setError(String(err.link ?? 'The meeting link was not sent.')),
            },
        );
    };

    return (
        <div className="grid gap-2">
            <label htmlFor="meeting-link" className="text-xs font-bold tracking-wide text-ink-soft uppercase">
                Meeting link
            </label>
            <div className="flex flex-col gap-2 sm:flex-row">
                <input
                    id="meeting-link"
                    type="url"
                    inputMode="url"
                    maxLength={500}
                    value={link}
                    onChange={(e) => {
                        setLink(e.target.value);
                        if (error) setError('');
                    }}
                    placeholder="https://meet.google.com/abc-defg-hij"
                    aria-invalid={!!error}
                    className={cx(inputClass, 'min-w-0 flex-1', error && 'border-red-500')}
                />
                <button
                    type="button"
                    onClick={send}
                    disabled={saving}
                    className="inline-flex items-center justify-center gap-1.5 rounded-lg bg-gold px-4 py-2 text-sm font-bold whitespace-nowrap text-white hover:bg-gold-dark disabled:opacity-60"
                >
                    {saving ? <Loader2 className="size-4 animate-spin" /> : <Send className="size-4" />}
                    {saving ? 'Sending…' : sent ? 'Send again' : 'Send link'}
                </button>
            </div>
            {error ? (
                <p className="text-xs text-red-600">{error}</p>
            ) : (
                <p className="text-xs text-ink-soft">
                    {sent ? (
                        <>
                            Sent to the customer:{' '}
                            <a href={sent} target="_blank" rel="noreferrer" className="font-semibold break-all text-gold-dark hover:underline">
                                {sent}
                            </a>
                        </>
                    ) : (
                        'Emailed to the customer when you send it. You can change it and send it again.'
                    )}
                </p>
            )}
        </div>
    );
}
