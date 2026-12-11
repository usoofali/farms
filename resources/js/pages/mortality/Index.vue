<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { HeartPulse, Plus } from '@lucide/vue';
import { ref } from 'vue';
import InputError from '@/components/InputError.vue';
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
import batchesRoutes from '@/routes/batches';
import mortalityRoutes from '@/routes/mortality';
import type { FarmSummary, PaginatedData } from '@/types';

type MortalityRow = {
    id: number;
    record_date: string;
    batch_id: number;
    batch_code: string;
    farm_name: string;
    pen_name: string;
    type: string;
    type_label: string;
    quantity: number;
    reason: string | null;
    recorded_by: string;
};

const props = defineProps<{
    records: PaginatedData<MortalityRow>;
    farms: FarmSummary[];
    activeAllocations: Array<{
        id: number;
        label: string;
        current_population: number;
    }>;
    types: Array<{ value: string; label: string }>;
    filters: {
        type: string;
        farm_id: number | null;
        per_page: number;
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Mortality & Culling', href: mortalityRoutes.index() },
        ],
    },
});

const { can } = usePermission();

const typeFilter = ref(props.filters.type);
const farmId = ref(
    props.filters.farm_id !== null ? String(props.filters.farm_id) : '',
);
const modalOpen = ref(false);
const today = new Date().toISOString().slice(0, 10);

const form = useForm({
    flock_allocation_id: props.activeAllocations[0]?.id
        ? String(props.activeAllocations[0].id)
        : '',
    record_date: today,
    type: 'mortality',
    quantity: '',
    reason: '',
    notes: '',
});

const columns: DataTableColumn[] = [
    { key: 'record_date', label: 'Date' },
    { key: 'batch_code', label: 'Batch' },
    { key: 'farm_name', label: 'Farm' },
    { key: 'pen_name', label: 'Pen / Location' },
    { key: 'type', label: 'Type' },
    { key: 'quantity', label: 'Quantity', align: 'right' },
    { key: 'reason', label: 'Reason' },
    { key: 'recorded_by', label: 'Recorded By' },
];

function applyFilters(): void {
    router.get(
        mortalityRoutes.index.url(),
        {
            type: typeFilter.value || undefined,
            farm_id: farmId.value || undefined,
        },
        { preserveState: true, replace: true },
    );
}

function submitRecord(): void {
    form.post(mortalityRoutes.store.url(), {
        preserveScroll: true,
        onSuccess: () => {
            modalOpen.value = false;
            form.reset('quantity', 'reason', 'notes');
        },
    });
}
</script>

<template>
    <Head title="Mortality & Culling" />

    <PageContainer>
        <PageHeader
            title="Dead & Removed Birds"
            subtitle="Record dead or removed birds for each pen."
        >
            <template #actions>
                <Button
                    v-if="
                        can('mortality.create') && activeAllocations.length > 0
                    "
                    type="button"
                    @click="modalOpen = true"
                >
                    <Plus class="size-4" />
                    Record Dead / Removed Birds
                </Button>
            </template>
        </PageHeader>

        <DataTable
            :columns="columns"
            :paginator="records"
            empty-title="No records yet"
            empty-message="Dead and removed bird entries will show up here."
            :empty-icon="HeartPulse"
        >
            <template #filters>
                <div class="flex flex-wrap items-center gap-3">
                    <select
                        v-model="farmId"
                        aria-label="Filter by farm"
                        class="h-9 rounded-md border border-input bg-background px-3 text-sm shadow-xs outline-none focus:border-ring"
                        @change="applyFilters"
                    >
                        <option value="">All Accessible Farms</option>
                        <option
                            v-for="farm in farms"
                            :key="farm.id"
                            :value="String(farm.id)"
                        >
                            {{ farm.name }}
                        </option>
                    </select>
                    <select
                        v-model="typeFilter"
                        aria-label="Filter by type"
                        class="h-9 rounded-md border border-input bg-background px-3 text-sm shadow-xs outline-none focus:border-ring"
                        @change="applyFilters"
                    >
                        <option value="">All Types</option>
                        <option
                            v-for="t in types"
                            :key="t.value"
                            :value="t.value"
                        >
                            {{ t.label }}
                        </option>
                    </select>
                </div>
            </template>

            <template #cell-batch_code="{ row }">
                <Link
                    :href="batchesRoutes.show(row.batch_id)"
                    class="font-mono text-xs font-bold text-primary hover:underline"
                >
                    {{ row.batch_code }}
                </Link>
            </template>

            <template #cell-type="{ row }">
                <StatusBadge
                    :status="
                        row.type === 'culling'
                            ? 'under_development'
                            : 'rejected'
                    "
                    :label="row.type_label"
                />
            </template>

            <template #cell-quantity="{ row }">
                <span class="font-bold text-foreground">{{
                    row.quantity
                }}</span>
            </template>
        </DataTable>

        <Dialog v-model:open="modalOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Record Mortality / Culling</DialogTitle>
                    <DialogDescription>
                        Select the affected flock allocation. Live bird
                        populations update automatically.
                    </DialogDescription>
                </DialogHeader>

                <form class="space-y-4" @submit.prevent="submitRecord">
                    <div class="space-y-2">
                        <Label for="quick_alloc">Flock Allocation</Label>
                        <select
                            id="quick_alloc"
                            v-model="form.flock_allocation_id"
                            class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm shadow-xs outline-none focus:border-ring"
                            required
                        >
                            <option
                                v-for="alloc in activeAllocations"
                                :key="alloc.id"
                                :value="String(alloc.id)"
                            >
                                {{ alloc.label }}
                            </option>
                        </select>
                        <InputError
                            :message="form.errors.flock_allocation_id"
                        />
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="space-y-2">
                            <Label for="quick_date">Date</Label>
                            <Input
                                id="quick_date"
                                v-model="form.record_date"
                                type="date"
                                required
                            />
                            <InputError :message="form.errors.record_date" />
                        </div>
                        <div class="space-y-2">
                            <Label for="quick_type">Type</Label>
                            <select
                                id="quick_type"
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
                        </div>
                    </div>

                    <div class="space-y-2">
                        <Label for="quick_qty">Quantity</Label>
                        <Input
                            id="quick_qty"
                            v-model="form.quantity"
                            type="number"
                            min="1"
                            required
                        />
                        <InputError :message="form.errors.quantity" />
                    </div>

                    <div class="space-y-2">
                        <Label for="quick_reason">Reason / Observation</Label>
                        <Input
                            id="quick_reason"
                            v-model="form.reason"
                            placeholder="Optional"
                        />
                        <InputError :message="form.errors.reason" />
                    </div>

                    <DialogFooter class="gap-2 sm:gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            @click="modalOpen = false"
                        >
                            Cancel
                        </Button>
                        <Button type="submit" :disabled="form.processing">
                            {{ form.processing ? 'Saving...' : 'Save Record' }}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </PageContainer>
</template>
