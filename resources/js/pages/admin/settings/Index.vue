<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import ConfirmModal from '@/components/pfims/ConfirmModal.vue';
import PageContainer from '@/components/pfims/PageContainer.vue';
import PageHeader from '@/components/pfims/PageHeader.vue';
import SectionCard from '@/components/pfims/SectionCard.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useConfirm } from '@/composables/useConfirm';
import { dashboard } from '@/routes';
import adminRoutes from '@/routes/admin';

type SettingRow = {
    id: number;
    group: string;
    key: string;
    value: string | number;
    description: string | null;
};

const props = defineProps<{
    settings: SettingRow[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'System Settings', href: adminRoutes.settings.index() },
        ],
    },
});

const form = useForm({
    settings: props.settings.map((s) => ({
        key: s.key,
        value: s.value,
    })),
});

const {
    state: confirmState,
    confirm,
    submit: confirmSubmit,
    close: confirmClose,
} = useConfirm();

function formatKey(key: string): string {
    return key.replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase());
}

function requestSave(): void {
    confirm({
        title: 'Save System Settings',
        message: 'Apply these configuration changes across all farm modules?',
        confirmLabel: 'Save Settings',
        variant: 'primary',
        onConfirm: async () => {
            await new Promise<void>((resolve) => {
                form.put(adminRoutes.settings.update.url(), {
                    preserveScroll: true,
                    onFinish: () => resolve(),
                });
            });
        },
    });
}
</script>

<template>
    <Head title="System Settings" />

    <PageContainer narrow>
        <PageHeader
            title="System Settings"
            subtitle="Manage farm rules, crate size, and booking settings."
        />

        <SectionCard title="General Rules">
            <form class="space-y-5" @submit.prevent="requestSave">
                <div
                    v-for="(item, index) in settings"
                    :key="item.key"
                    class="grid gap-2 border-b border-border/60 pb-4 last:border-b-0 last:pb-0 sm:grid-cols-3 sm:items-center sm:gap-4"
                >
                    <div class="sm:col-span-2">
                        <Label :for="item.key" class="text-sm font-semibold">
                            {{ formatKey(item.key) }}
                        </Label>
                        <p
                            v-if="item.description"
                            class="mt-0.5 text-xs text-muted-foreground"
                        >
                            {{ item.description }}
                        </p>
                    </div>

                    <div>
                        <Input
                            :id="item.key"
                            v-model="form.settings[index].value"
                        />
                    </div>
                </div>

                <div class="flex justify-end border-t border-border/70 pt-4">
                    <Button type="submit" :disabled="form.processing">
                        {{ form.processing ? 'Saving...' : 'Save Settings' }}
                    </Button>
                </div>
            </form>
        </SectionCard>

        <ConfirmModal
            v-model:open="confirmState.open"
            :title="confirmState.title"
            :message="confirmState.message"
            :confirm-label="confirmState.confirmLabel"
            :variant="confirmState.variant"
            :loading="confirmState.loading"
            @confirm="confirmSubmit"
            @cancel="confirmClose"
        />
    </PageContainer>
</template>
