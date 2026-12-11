<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import PageContainer from '@/components/pfims/PageContainer.vue';
import PageHeader from '@/components/pfims/PageHeader.vue';
import SectionCard from '@/components/pfims/SectionCard.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { dashboard } from '@/routes';
import pensRoutes from '@/routes/pens';
import type { FarmSummary } from '@/types';

const props = defineProps<{
    farms: FarmSummary[];
    types: Array<{ value: string; label: string }>;
    statuses: Array<{ value: string; label: string }>;
    defaultFarmId: number | null;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Pens', href: pensRoutes.index() },
            { title: 'Create Pen', href: pensRoutes.create() },
        ],
    },
});

const form = useForm({
    farm_id: props.defaultFarmId
        ? String(props.defaultFarmId)
        : props.farms[0]?.id
          ? String(props.farms[0].id)
          : '',
    code: '',
    name: '',
    type: 'layer',
    capacity: '2800',
    status: 'active',
    notes: '',
});

function submit(): void {
    form.post(pensRoutes.store.url());
}
</script>

<template>
    <Head title="Create Pen" />

    <PageContainer narrow>
        <PageHeader
            title="Add New Pen"
            subtitle="Add a poultry pen and set how many birds it can hold."
        >
            <template #actions>
                <Button as-child variant="outline">
                    <Link :href="pensRoutes.index()">Back to Pens</Link>
                </Button>
            </template>
        </PageHeader>

        <SectionCard title="Pen Details">
            <form class="space-y-5" @submit.prevent="submit">
                <div class="grid gap-5 sm:grid-cols-2">
                    <div class="space-y-2 sm:col-span-2">
                        <Label for="farm_id"
                            >Farm Location
                            <span class="text-destructive">*</span></Label
                        >
                        <select
                            id="farm_id"
                            v-model="form.farm_id"
                            class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm shadow-xs outline-none focus:border-ring"
                            required
                        >
                            <option value="" disabled>Select farm</option>
                            <option
                                v-for="farm in farms"
                                :key="farm.id"
                                :value="String(farm.id)"
                            >
                                {{ farm.name }} ({{ farm.code }})
                            </option>
                        </select>
                        <InputError :message="form.errors.farm_id" />
                    </div>

                    <div class="space-y-2">
                        <Label for="code"
                            >Pen Code
                            <span class="text-destructive">*</span></Label
                        >
                        <Input
                            id="code"
                            v-model="form.code"
                            placeholder="e.g. PEN-3"
                            required
                        />
                        <InputError :message="form.errors.code" />
                    </div>

                    <div class="space-y-2">
                        <Label for="name"
                            >Pen Name
                            <span class="text-destructive">*</span></Label
                        >
                        <Input
                            id="name"
                            v-model="form.name"
                            placeholder="e.g. Anka Layer Pen 3"
                            required
                        />
                        <InputError :message="form.errors.name" />
                    </div>

                    <div class="space-y-2">
                        <Label for="type"
                            >Pen Type
                            <span class="text-destructive">*</span></Label
                        >
                        <select
                            id="type"
                            v-model="form.type"
                            class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm shadow-xs outline-none focus:border-ring"
                        >
                            <option
                                v-for="t in types"
                                :key="t.value"
                                :value="t.value"
                            >
                                {{ t.label }}
                            </option>
                        </select>
                        <InputError :message="form.errors.type" />
                    </div>

                    <div class="space-y-2">
                        <Label for="capacity"
                            >Capacity (Birds)
                            <span class="text-destructive">*</span></Label
                        >
                        <Input
                            id="capacity"
                            v-model="form.capacity"
                            type="number"
                            min="1"
                            required
                        />
                        <InputError :message="form.errors.capacity" />
                    </div>

                    <div class="space-y-2">
                        <Label for="status"
                            >Status
                            <span class="text-destructive">*</span></Label
                        >
                        <select
                            id="status"
                            v-model="form.status"
                            class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm shadow-xs outline-none focus:border-ring"
                        >
                            <option
                                v-for="s in statuses"
                                :key="s.value"
                                :value="s.value"
                            >
                                {{ s.label }}
                            </option>
                        </select>
                        <InputError :message="form.errors.status" />
                    </div>

                    <div class="space-y-2 sm:col-span-2">
                        <Label for="notes">Notes</Label>
                        <textarea
                            id="notes"
                            v-model="form.notes"
                            rows="3"
                            class="w-full rounded-md border border-input bg-background px-3 py-2 text-sm shadow-xs outline-none focus:border-ring"
                        />
                        <InputError :message="form.errors.notes" />
                    </div>
                </div>

                <div
                    class="flex items-center justify-end gap-3 border-t border-border/70 pt-4"
                >
                    <Button as-child type="button" variant="outline">
                        <Link :href="pensRoutes.index()">Cancel</Link>
                    </Button>
                    <Button type="submit" :disabled="form.processing">
                        {{ form.processing ? 'Saving...' : 'Create Pen' }}
                    </Button>
                </div>
            </form>
        </SectionCard>
    </PageContainer>
</template>
