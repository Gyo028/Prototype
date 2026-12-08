import LegalBlocks from '@/components/legal/legal-blocks';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { privacyPolicy, termsAndConditions } from '@/data/legal';
import type { LegalDocument } from '@/data/legal';

const TERMS_UPDATED = 'November 28, 2026';
const PRIVACY_UPDATED = 'November 28, 2026';

type LegalDialogProps = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    /** With it, an "I Agree" button; without it the pop-up is for reading only (agreeing is creating the account). */
    onAgree?: () => void;
};

function LegalDialog({
    title,
    updated,
    doc,
    open,
    onOpenChange,
    onAgree,
}: LegalDialogProps & { title: string; updated: string; doc: LegalDocument }) {
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="flex max-h-[85vh] flex-col gap-0 overflow-hidden p-0 sm:max-w-2xl">
                <DialogHeader className="border-b px-6 py-5 pr-12 text-left">
                    <DialogTitle className="text-xl text-ink">{title}</DialogTitle>
                    <DialogDescription>
                        GR3AT A's Event Styling Services &middot; Last updated {updated}
                    </DialogDescription>
                </DialogHeader>

                <div className="min-h-0 flex-1 space-y-5 overflow-y-auto px-6 py-5 text-sm leading-6 text-ink-soft text-justify">
                    {doc.intro.map((text, i) => (
                        <p key={i}>{text}</p>
                    ))}
                    {doc.sections.map((section, i) => (
                        <section key={section.title}>
                            <h3 className="mb-1 font-semibold text-ink">
                                {i + 1}. {section.title}
                            </h3>
                            <LegalBlocks blocks={section.blocks} size="dialog" />
                        </section>
                    ))}
                    <p className="border-t pt-4 text-center italic">{doc.closing}</p>
                </div>

                <DialogFooter className="gap-2 border-t px-6 py-4 sm:justify-end">
                    <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
                        Close
                    </Button>
                    {onAgree && (
                        <Button
                            type="button"
                            className="rounded-full bg-[#C99A2E] font-bold text-[#1F2023] hover:bg-[#D8AB3E]"
                            onClick={() => {
                                onAgree();
                                onOpenChange(false);
                            }}
                        >
                            I Agree
                        </Button>
                    )}
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

export function TermsDialog(props: LegalDialogProps) {
    return <LegalDialog title="Terms & Conditions" updated={TERMS_UPDATED} doc={termsAndConditions} {...props} />;
}

export function PrivacyDialog(props: LegalDialogProps) {
    return <LegalDialog title="Privacy Policy" updated={PRIVACY_UPDATED} doc={privacyPolicy} {...props} />;
}