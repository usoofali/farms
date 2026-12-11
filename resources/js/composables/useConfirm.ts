import { reactive } from 'vue';

export type ConfirmVariant = 'danger' | 'warning' | 'primary';

export type ConfirmOptions = {
    title: string;
    message: string;
    confirmLabel?: string;
    cancelLabel?: string;
    variant?: ConfirmVariant;
    requireReason?: boolean;
    reasonLabel?: string;
    reasonPlaceholder?: string;
    onConfirm: (reason: string) => Promise<void> | void;
};

export function useConfirm() {
    const state = reactive<{
        open: boolean;
        loading: boolean;
        title: string;
        message: string;
        confirmLabel: string;
        cancelLabel: string;
        variant: ConfirmVariant;
        requireReason: boolean;
        reasonLabel: string;
        reasonPlaceholder: string;
        reason: string;
        reasonError: string;
        handler: ((reason: string) => Promise<void> | void) | null;
    }>({
        open: false,
        loading: false,
        title: 'Confirm Action',
        message: '',
        confirmLabel: 'Confirm',
        cancelLabel: 'Cancel',
        variant: 'danger',
        requireReason: false,
        reasonLabel: 'Reason',
        reasonPlaceholder: 'Enter reason for this action...',
        reason: '',
        reasonError: '',
        handler: null,
    });

    function confirm(options: ConfirmOptions): void {
        state.title = options.title;
        state.message = options.message;
        state.confirmLabel = options.confirmLabel ?? 'Confirm';
        state.cancelLabel = options.cancelLabel ?? 'Cancel';
        state.variant = options.variant ?? 'danger';
        state.requireReason = options.requireReason ?? false;
        state.reasonLabel = options.reasonLabel ?? 'Reason';
        state.reasonPlaceholder =
            options.reasonPlaceholder ?? 'Enter reason for this action...';
        state.reason = '';
        state.reasonError = '';
        state.loading = false;
        state.handler = options.onConfirm;
        state.open = true;
    }

    async function submit(): Promise<void> {
        if (state.requireReason && state.reason.trim() === '') {
            state.reasonError = 'Please provide a reason to continue.';
            return;
        }

        if (!state.handler) {
            state.open = false;
            return;
        }

        state.reasonError = '';
        state.loading = true;

        try {
            await state.handler(state.reason.trim());
            state.open = false;
        } finally {
            state.loading = false;
        }
    }

    function close(): void {
        if (state.loading) {
            return;
        }
        state.open = false;
    }

    return {
        state,
        confirm,
        submit,
        close,
    };
}
