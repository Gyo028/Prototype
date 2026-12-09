import { router } from '@inertiajs/react';
import { useEffect } from 'react';
import { toast } from 'sonner';
import type { FlashMailWarning, FlashToast } from '@/types/ui';

export function useFlashToast(): void {
    useEffect(() => {
        return router.on('flash', (event) => {
            const flash = (event as CustomEvent).detail?.flash;
            const data = flash?.toast as FlashToast | undefined;
            const mailWarning = flash?.mailWarning as FlashMailWarning | undefined;

            if (data) {
                toast[data.type](data.message);
            }

            // An action was saved but its email did not go out: stays until it is dismissed.
            if (mailWarning) {
                toast.warning(mailWarning.title, { description: mailWarning.description, duration: Infinity, closeButton: true, richColors: true });
            }
        });
    }, []);
}
