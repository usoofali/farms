<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { Plus, Stethoscope } from '@lucide/vue';
import { ref } from 'vue';
import DataTable, {
    type DataTableColumn,
} from '@/components/pfims/DataTable.vue';
import PageContainer from '@/components/pfims/PageContainer.vue';
import PageHeader from '@/components/pfims/PageHeader.vue';
import StatusBadge from '@/components/pfims/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { usePermission } from '@/composables/usePermission';
import { dashboard } from '@/routes';
import healthRoutes from '@/routes/health';
import type { FarmSummary, PaginatedData } from '@/types';

type HealthRow = {
    id: number;
    record_date: string;
    farm_name: string;
    batch_code: string;
    pen_name: string;
    type: string;
    type_label: string;
    title: string;
    medication_name: string | null;
    dosage: string | null;
    cost: number;
    vet_name: string | null;
    recorded_by: string;
};

const props = defineProps<{
    records: PaginatedData<HealthRow>;
    farms: FarmSummary[];
    batches: Array<{ id: number; batch_code: string; origin_farm_id: number }>;
    pens: Array<{ id: number; farm_id: number; name: string }>;
    types: Array<{ value: string; label: string }>;
    filters: {
        farm_id: number | null;
        per_page: number;
    };
    today: string;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Health & Drugs', href: healthRoutes.records.index() },
        ],
    },
});

const { can } = usePermission();

const farmId = ref(
    props.filters.farm_id !== null ? String(props.filters.farm_id) : '',
);
const modalOpen = ref(false);

const form = useForm({
    poultry_batch_id: props.batches[0]?.id ? String(props.batches[0].id) : '',
    pen_id: '',
    record_date: props.today,
    type: 'medication',
    title: '',
    medication_name: '',
    dosage: '',
    cost: '',
    vet_name: '',
    notes: '',
});

const columns: DataTableColumn[] = [
    { key: 'record_date', label: 'Date' },
    { key: 'title', label: 'Details' },
    { key: 'batch_code', label: 'Batch' },
    { key: 'pen_name', label: 'Pen' },
    { key: 'type', label: 'Type' },
    { key: 'cost', label: 'Cost', align: 'right' },
    { key: 'recorded_by', label: 'Recorded By' },
];

function applyFilters(): void {
    router.get(
        healthRoutes.records.index.url(),
        { farm_id: farmId.value || undefined },
        { preserveState: true, replace: true },
    );
}

function submitRecord(): void {
    form.post(healthRoutes.records.store.url(), {
        preserveScroll: true,
        onSuccess: () => {
            modalOpen.value = false;
            form.reset(
                'title',
                'medication_name',
                'dosage',
                'cost',
                'vet_name',
                'notes',
            );
        },
    });
}
</script>

<template>
    <Head title="Health & Drugs" />

    <PageContainer>
        <PageHeader
            title="Health & Drugs Log"
            subtitle="Record medicines, vitamins, vet visits, and health notes for your birds."
        >
            <template #actions>
                <Button
                    v-if="can('health.create') && batches.length > 0"
                    type="button"
                    @click="modalOpen = true"
                >
                    <Plus class="size-4" />
                    Add Health / Drugs Note
                </Button>
            </template>
        </PageHeader>

        <DataTable
            :columns="columns"
            :paginator="records"
            empty-title="No health records yet"
            empty-message="Drugs, treatments, and vet visits will show up here."
            :empty-icon="Stethoscope"
        >
            <template #filters>
                <select
                    v-model="farmId"
                    aria-label="Filter by farm"
                    class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                    @change="applyFilters"
                >
                    <option value="">All Accessible Farms</option>
                    <option
                        v-for="f in farms"
                        :key="f.id"
                        :value="String(f.id)"
                    >
                        {{ f.name }}
                    </option>
                </select>
            </template>

            <template #cell-title="{ row }">
                <span class="font-semibold text-foreground">{{
                    row.title
                }}</span>
                <span
                    v-if="row.medication_name"
                    class="block text-xs text-muted-foreground"
                >
                    {{ row.medication_name }}
                    <template v-if="row.dosage">({{ row.dosage }})</template>
                </span>
            </template>

            <template #cell-type="{ row }">
                <StatusBadge status="active" :label="row.type_label" />
            </template>

            <template #cell-cost="{ row }">
                <span>₦{{ row.cost.toLocaleString() }}</span>
            </template>
        </DataTable>

        <Dialog v-model:open="modalOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Add Health / Drugs Note</DialogTitle>
                    <DialogDescription>
                        Record medicine, vitamins, or a vet check for a bird
                        batch.
                    </DialogDescription>
                </DialogHeader>
                <form class="space-y-4" @submit.prevent="submitRecord">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="space-y-2">
                            <Label for="hr_batch">Bird Batch</Label>
                            <select
                                id="hr_batch"
                                v-model="form.poultry_batch_id"
                                class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
                                required
                            >
                                <option
                                    v-for="b in batches"
                                    :key="b.id"
                                    :value="String(b.id)"
                                >
                                    {{ b.batch_code }}
                                </option>
                            </select>
                        </div>
                        <div class="space-y-2">
                            <Label for="hr_date">Date</Label>
                            <Input
                                id="hr_date"
                                v-model="form.record_date"
                                type="date"
                                required
                            />
                        </div>
                        <div class="space-y-2">
                            <Label for="hr_type">Type</Label>
                            <select
                                id="hr_type"
                                v-model="form.type"
                                class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
                            >
                                <option
                                    v-for="t in types"
                                    :key="t.value"
                                    :value="t.value"
                                >
                                    {{ t.label }}
                                </option>
                            </select>
                        </div>
                        <div class="space-y-2">
                            <Label for="hr_cost">Cost (₦)</Label>
                            <Input
                                id="hr_cost"
                                v-model="form.cost"
                                type="number"
                                step="0.01"
                                min="0"
                            />
                        </div>
                    </div>
                    <div class="space-y-2">
                        <Label for="hr_title"
                            >Title / Summary
                            <span class="text-destructive">*</span></Label
                        >
                        <Input
                            id="hr_title"
                            v-model="form.title"
                            required
                            placeholder="e.g. Vitamin boost after transfer"
                        />
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="space-y-2">
                            <Label for="hr_med">Drug / Vitamin Name</Label>
                            <Input id="hr_med" v-model="form.medication_name" />
                        </div>
                        <div class="space-y-2">
                            <Label for="hr_dosage">How Much Given</Label>
                            <Input id="hr_dosage" v-model="form.dosage" />
                        </div>
                    </div>
                    <DialogFooter class="gap-2 sm:gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            @click="modalOpen = false"
                            >Cancel</Button
                        >
                        <Button type="submit" :disabled="form.processing"
                            >Save Note</Button
                        >
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </PageContainer>
</template>
