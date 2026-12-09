import { router } from '@inertiajs/react';
import { CheckCircle2, Copy, Loader2, Lock, Pencil, RotateCw, Send } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { cx, inputClass } from '@/components/dashboard/ui';
import { formatDateTime } from '@/components/project-manager/request-details';
import { PROJECTS_URL } from '@/components/project-manager/steps/step-ui';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';

/*
 * The meeting link of an online consultation, inside the booked consultation's card.
 * The Project Manager pastes the link (e.g. Google Meet) and sends it: it is saved and
 * emailed to the customer. It is not required before recording the outcome.
 *
 * Once sent, the link is read-only so nothing goes out by accident:
 *   - "Change link" opens the field again; a new link is sent only after a confirmation
 *     that shows the old and the new link, and only when it differs from the one sent;
 *   - "Resend the same link" (when the customer did not get it) also asks first.
 */

const linkPattern = /^https:\/\/\S+$/i;

type Confirm = { kind: 'change' | 'resend'; link: string } | null;

export default function MeetingLinkForm({ projectId, link: sent, sentAt }: { projectId: number; link: string | null; sentAt: string | null }) {
    const [editing, setEditing] = useState(!sent);
    const [link, setLink] = useState(sent ?? '');
    const [error, setError] = useState('');
    const [saving, setSaving] = useState(false);
    const [confirm, setConfirm] = useState<Confirm>(null);

    const check = (text: string) => {
        if (!text) return 'Paste the meeting link.';
        if (!linkPattern.test(text)) return 'Enter a valid meeting link that starts with https://.';
        if (sent && text === sent) return 'This is the same link you already sent.';
        return '';
    };

    const submit = (text: string, resend: boolean) =>
        router.patch(
            `${PROJECTS_URL}/${projectId}/consultation/meeting-link`,
            { link: text, resend },
            {
                preserveScroll: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
                onSuccess: () => {
                    setConfirm(null);
                    setEditing(false);
                    setError('');
                    toast.success(resend ? 'The meeting link was emailed again.' : 'The meeting link was emailed to the customer.');
                },
                onError: (err) => {
                    setConfirm(null);
                    setError(String(err.link ?? 'The meeting link was not sent.'));
                },
            },
        );

    const send = () => {
        const text = link.trim();
        const problem = check(text);
        if (problem) return setError(problem);
        setError('');
        // The first link goes out right away; a replacement asks first.
        if (sent) setConfirm({ kind: 'change', link: text });
        else submit(text, false);
    };

    const cancelEdit = () => {
        setLink(sent ?? '');
        setError('');
        setEditing(false);
    };

    const copy = () => {
        if (!sent) return;
        navigator.clipboard?.writeText(sent).then(
            () => toast.success('Link copied.'),
            () => toast.error('The link could not be copied.'),
        );
    };

    const secondary =
        'inline-flex items-center justify-center gap-1.5 rounded-lg border border-black/15 bg-white px-3.5 py-2 text-sm font-bold whitespace-nowrap text-ink hover:bg-black/[0.03] disabled:opacity-50';
    const primary =
        'inline-flex items-center justify-center gap-1.5 rounded-lg bg-gold px-4 py-2 text-sm font-bold whitespace-nowrap text-white hover:bg-gold-dark disabled:opacity-60';

    return (
        <div className="grid gap-2">
            <label htmlFor="meeting-link" className="text-xs font-bold tracking-wide text-ink-soft uppercase">
                Meeting link
            </label>

            {sent && !editing ? (
                <>
                    <div className="flex flex-col gap-2 sm:flex-row">
                        <div
                            id="meeting-link"
                            className="flex min-w-0 flex-1 items-center gap-2 rounded-lg border border-black/10 bg-black/[0.03] px-3 py-2 text-sm text-ink"
                        >
                            <Lock className="size-4 shrink-0 text-ink-soft" aria-hidden />
                            <a href={sent} target="_blank" rel="noreferrer" className="min-w-0 truncate hover:underline" title={sent}>
                                {sent}
                            </a>
                        </div>
                        <div className="flex gap-2">
                            <button type="button" onClick={copy} className={cx(secondary, 'flex-1 sm:flex-none')}>
                                <Copy className="size-4" /> Copy
                            </button>
                            <button type="button" onClick={() => setEditing(true)} className={cx(secondary, 'flex-1 sm:flex-none')}>
                                <Pencil className="size-4" /> Change link
                            </button>
                        </div>
                    </div>
                    {error ? (
                        <p className="text-xs text-red-600">{error}</p>
                    ) : (
                        <p className="flex items-center gap-1.5 text-xs text-green-700">
                            <CheckCircle2 className="size-3.5 shrink-0" />
                            {sentAt ? `Emailed to the customer on ${formatDateTime(sentAt)}` : 'Emailed to the customer'}
                        </p>
                    )}
                    <p className="text-xs text-ink-soft">
                        Customer didn't get it?{' '}
                        <button
                            type="button"
                            onClick={() => setConfirm({ kind: 'resend', link: sent })}
                            className="font-semibold text-gold-dark hover:underline"
                        >
                            Resend the same link
                        </button>
                    </p>
                </>
            ) : (
                <>
                    <div className="flex flex-col gap-2 sm:flex-row">
                        <input
                            id="meeting-link"
                            type="url"
                            inputMode="url"
                            maxLength={500}
                            value={link}
                            autoFocus={!!sent}
                            onChange={(e) => {
                                setLink(e.target.value);
                                if (error) setError('');
                            }}
                            placeholder="https://meet.google.com/abc-defg-hij"
                            aria-invalid={!!error}
                            className={cx(inputClass, 'min-w-0 flex-1', error && 'border-red-500')}
                        />
                        <div className="flex gap-2">
                            {sent && (
                                <button type="button" onClick={cancelEdit} disabled={saving} className={cx(secondary, 'flex-1 sm:flex-none')}>
                                    Cancel
                                </button>
                            )}
                            <button type="button" onClick={send} disabled={saving} className={cx(primary, 'flex-1 sm:flex-none')}>
                                {saving ? <Loader2 className="size-4 animate-spin" /> : <Send className="size-4" />}
                                {saving ? 'Sending…' : sent ? 'Send new link' : 'Send link'}
                            </button>
                        </div>
                    </div>
                    {error ? (
                        <p className="text-xs text-red-600">{error}</p>
                    ) : (
                        <p className="text-xs text-ink-soft">
                            {sent
                                ? 'The customer gets a new email with this link, and it replaces the old one.'
                                : 'Emailed to the customer when you send it.'}
                        </p>
                    )}
                </>
            )}

            <Dialog open={confirm !== null} onOpenChange={(open) => !open && !saving && setConfirm(null)}>
                <DialogContent className="gap-0 overflow-hidden p-0 sm:max-w-md">
                    <DialogHeader className="border-b border-black/10 px-5 py-4 pr-12 text-left">
                        <DialogTitle>{confirm?.kind === 'resend' ? 'Send the same link again?' : 'Send a new meeting link?'}</DialogTitle>
                        <DialogDescription>
                            {confirm?.kind === 'resend'
                                ? 'The customer gets another email with the link they already have.'
                                : "The customer already has a link. They'll get a second email, and the new link replaces the old one on their project page."}
                        </DialogDescription>
                    </DialogHeader>

                    <div className="px-5 py-4">
                        {confirm?.kind === 'change' ? (
                            <dl className="grid grid-cols-[auto_minmax(0,1fr)] gap-x-3 gap-y-1.5 rounded-lg bg-black/[0.03] px-3 py-2.5 text-sm">
                                <dt className="text-ink-soft">Old</dt>
                                <dd className="truncate text-ink-soft line-through" title={sent ?? ''}>
                                    {sent}
                                </dd>
                                <dt className="text-ink-soft">New</dt>
                                <dd className="truncate font-semibold text-ink" title={confirm.link}>
                                    {confirm.link}
                                </dd>
                            </dl>
                        ) : (
                            <p className="truncate rounded-lg bg-black/[0.03] px-3 py-2.5 text-sm text-ink" title={confirm?.link}>
                                {confirm?.link}
                            </p>
                        )}
                    </div>

                    <DialogFooter className="gap-2 border-t border-black/10 px-5 py-3 sm:gap-2">
                        <button type="button" onClick={() => setConfirm(null)} disabled={saving} className={secondary}>
                            Cancel
                        </button>
                        <button
                            type="button"
                            onClick={() => confirm && submit(confirm.link, confirm.kind === 'resend')}
                            disabled={saving}
                            className={primary}
                        >
                            {saving ? (
                                <Loader2 className="size-4 animate-spin" />
                            ) : confirm?.kind === 'resend' ? (
                                <RotateCw className="size-4" />
                            ) : (
                                <Send className="size-4" />
                            )}
                            {saving ? 'Sending…' : confirm?.kind === 'resend' ? 'Send again' : 'Send new link'}
                        </button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </div>
    );
}
