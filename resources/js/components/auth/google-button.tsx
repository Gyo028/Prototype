import { useEffect, useRef, useState } from 'react';
import { PrivacyDialog, TermsDialog } from '@/components/auth/legal-dialogs';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';

function GoogleIcon() {
    return (
        <svg
            aria-hidden="true"
            viewBox="0 0 48 48"
            className="size-5"
            xmlns="http://www.w3.org/2000/svg"
        >
            <path
                fill="#EA4335"
                d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z"
            />
            <path
                fill="#4285F4"
                d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6c4.51-4.18 7.09-10.36 7.09-17.65z"
            />
            <path
                fill="#FBBC05"
                d="M10.53 28.59c-.48-1.45-.76-2.99-.76-4.59s.27-3.14.76-4.59l-7.98-6.19C.92 16.46 0 20.12 0 24c0 3.88.92 7.54 2.56 10.78l7.97-6.19z"
            />
            <path
                fill="#34A853"
                d="M24 48c6.48 0 11.93-2.13 15.89-5.81l-7.73-6c-2.15 1.45-4.92 2.3-8.16 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z"
            />
        </svg>
    );
}

export function OrDivider({ label = 'or' }: { label?: string }) {
    return (
        <div className="flex items-center gap-3 text-xs text-ink-soft">
            <span className="h-px flex-1 bg-black/15" />
            {label}
            <span className="h-px flex-1 bg-black/15" />
        </div>
    );
}

const POPUP = { width: 500, height: 640 };

/** A small window centered over this one; null when the browser blocks it. */
function openPopup(url: string): Window | null {
    const left = Math.max(0, window.screenX + (window.outerWidth - POPUP.width) / 2);
    const top = Math.max(0, window.screenY + (window.outerHeight - POPUP.height) / 2);

    return window.open(url, 'google-signin', `popup=yes,width=${POPUP.width},height=${POPUP.height},left=${Math.round(left)},top=${Math.round(top)}`);
}

/**
 * "Continue with Google". Google opens in a small window; this page waits, and when the
 * window reports back (resources/views/auth/google-popup.blade.php) it goes to the
 * dashboard, or back to the login page with the reason it failed. A blocked popup falls
 * back to a full-page redirect.
 *
 * `terms`: the line under the button saying that continuing agrees to the terms.
 */
export function GoogleButton({ className, terms = true }: { className?: string; terms?: boolean }) {
    const [waiting, setWaiting] = useState(false);
    const [termsOpen, setTermsOpen] = useState(false);
    const [privacyOpen, setPrivacyOpen] = useState(false);
    const popup = useRef<Window | null>(null);

    useEffect(() => {
        const onMessage = (e: MessageEvent) => {
            if (e.origin !== window.location.origin || e.data?.type !== 'google-signin' || typeof e.data.target !== 'string') return;
            popup.current = null;
            // A full page visit: the session changed (signed in), so the page loads fresh.
            window.location.assign(e.data.target);
        };
        window.addEventListener('message', onMessage);

        // The window closed without finishing (the customer closed it): stop waiting.
        const watch = window.setInterval(() => {
            if (popup.current?.closed) {
                popup.current = null;
                setWaiting(false);
            }
        }, 500);

        return () => {
            window.removeEventListener('message', onMessage);
            window.clearInterval(watch);
        };
    }, []);

    const start = () => {
        // Already open behind this window: bring it to the front.
        if (popup.current && !popup.current.closed) {
            popup.current.focus();
            return;
        }

        const win = openPopup('/auth/google/redirect?popup=1');
        if (!win) {
            // Blocked: the whole page goes to Google and back instead (a full visit, not Inertia).
            window.location.assign('/auth/google/redirect');
            return;
        }
        popup.current = win;
        win.focus();
        setWaiting(true);
    };

    const legal = 'font-bold text-[#C99A2E] underline hover:text-[#A67C1F]';

    return (
        <div className="grid gap-2">
            <Button
                type="button"
                variant="outline"
                className={cn('h-11 w-full gap-3 border-black/15 bg-white font-normal text-ink-soft hover:bg-cream', className)}
                onClick={start}
            >
                {waiting ? <Spinner /> : <GoogleIcon />}
                {waiting ? 'Waiting for Google…' : 'Continue with Google'}
            </Button>
            <p className="text-center text-xs text-ink-soft" aria-live="polite">
                {waiting ? (
                    'Finish signing in in the Google window. Click the button to bring it back.'
                ) : terms ? (
                    <>
                        Continuing with Google agrees to our{' '}
                        <button type="button" onClick={() => setTermsOpen(true)} className={legal}>
                            Terms &amp; Conditions
                        </button>{' '}
                        and{' '}
                        <button type="button" onClick={() => setPrivacyOpen(true)} className={legal}>
                            Privacy Policy
                        </button>
                        .
                    </>
                ) : null}
            </p>
            {terms && (
                <>
                    <TermsDialog open={termsOpen} onOpenChange={setTermsOpen} />
                    <PrivacyDialog open={privacyOpen} onOpenChange={setPrivacyOpen} />
                </>
            )}
        </div>
    );
}
