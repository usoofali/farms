<script setup lang="ts">
import { AlertTriangle, ShieldAlert } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import type { ConfirmVariant } from '@/composables/useConfirm';

type Props = {
    open: boolean;
    title: string;
    message: string;
    confirmLabel?: string;
    cancelLabel?: string;
    variant?: ConfirmVariant;
    loading?: boolean;
    requireReason?: boolean;
    reasonLabel?: string;
    reasonPlaceholder?: string;
    reason?: string;
    reasonError?: string;
};

const props = withDefaults(defineProps<Props>(), {
    confirmLabel: 'Confirm',
    cancelLabel: 'Cancel',
    variant: 'danger',
    loading: false,
    requireReason: false,
    reasonLabel: 'Reason',
    reasonPlaceholder: 'Enter reason...',
    reason: '',
    reasonError: '',
});

const emit = defineEmits<{
    'update:open': [value: boolean];
    'update:reason': [value: string];
    confirm: [];
    cancel: [];
}>();
</script>

<template>
    <Dialog
        :open="open"
        @update:open="(val) => !loading && emit('update:open', val)"
    >
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <div class="flex items-start gap-3">
                    <div
                        class="flex size-10 shrink-0 items-center justify-center rounded-full"
                        :class="{
                            'bg-destructive/15 text-destructive':
                                props.variant === 'danger',
                            'bg-amber-100 text-amber-700 dark:bg-amber-950/60 dark:text-amber-300':
                                props.variant === 'warning',
                            'bg-primary/15 text-primary':
                                props.variant === 'primary',
                        }"
                    >
                        <ShieldAlert
                            v-if="props.variant === 'danger'"
                            class="size-5"
                        />
                        <AlertTriangle v-else class="size-5" />
                    </div>
                    <div class="space-y-1">
                        <DialogTitle>{{ title }}</DialogTitle>
                        <DialogDescription
                            class="text-sm text-muted-foreground"
                        >
                            {{ message }}
                        </DialogDescription>
                    </div>
                </div>
            </DialogHeader>

            <div v-if="requireReason" class="space-y-2 pt-2">
                <label class="block text-sm font-medium text-foreground">
                    {{ reasonLabel }} <span class="text-destructive">*</span>
                </label>
                <textarea
                    :value="reason"
                    rows="3"
                    :placeholder="reasonPlaceholder"
                    class="w-full rounded-lg border border-input bg-background px-3 py-2 text-sm text-foreground shadow-xs outline-none focus:border-ring focus:ring-2 focus:ring-ring/30"
                    @input="
                        emit(
                            'update:reason',
                            ($event.target as HTMLTextAreaElement).value,
                        )
                    "
                />
                <p
                    v-if="reasonError"
                    class="text-xs font-medium text-destructive"
                >
                    {{ reasonError }}
                </p>
            </div>

            <DialogFooter class="mt-2 gap-2 sm:gap-2">
                <Button
                    type="button"
                    variant="outline"
                    :disabled="loading"
                    @click="emit('cancel')"
                >
                    {{ cancelLabel }}
                </Button>
                <Button
                    type="button"
                    :variant="
                        props.variant === 'danger'
                            ? 'destructive'
                            : props.variant === 'warning'
                              ? 'accent'
                              : 'default'
                    "
                    :disabled="loading"
                    @click="emit('confirm')"
                >
                    {{ loading ? 'Processing...' : confirmLabel }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
