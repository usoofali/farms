<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { Check, Plus, Syringe } from '@lucide/vue';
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
import healthRoutes from '@/routes/health';
import type { FarmSummary, PaginatedData } from '@/types';

type VaccinationRow = {
    id: number;
    farm_id: number;
    farm_name: string;
    batch_id: number;
    batch_code: string;
    batch_population: number;
    vaccine_name: string;
    scheduled_date: string;
    administered_date: string | null;
    status: string;
    status_label: string;
    birds_vaccinated: number | null;
    administered_by: string | null;
};

const props = defineProps<{
    records: PaginatedData<VaccinationRow>;
    farms: FarmSummary[];
    vaccineItems: Array<{
        id: number;
        farm_id: number;
        name: string;
        base_unit: string;
        current_stock: string;
    }>;
    statuses: Array<{ value: string; label: string }>;
    filters: {
        status: string;
        farm_id: number | null;
        per_page: number;
    };
    today: string;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Vaccines', href: healthRoutes.vaccinations.index() },
        ],
    },
});

const { can } = usePermission();

const statusFilter = ref(props.filters.status);
const farmId = ref(
    props.filters.farm_id !== null ? String(props.filters.farm_id) : '',
);
const activeVaccination = ref<VaccinationRow | null>(null);
const scheduleOpen = ref(false);

const completeForm = useForm({
    administered_date: props.today,
    birds_vaccinated: '',
    administered_by: '',
    inventory_item_id: '',
    quantity_used: '',
    inventory_unit: 'dose',
    observations: '',
});

const scheduleForm = useForm({
    name: '',
    vaccine_name: '',
    target_age_days: '',
    administration_method: 'Drinking Water',
    dosage_notes: '',
});

const columns: DataTableColumn[] = [
    { key: 'scheduled_date', label: 'Due Date' },
    { key: 'vaccine_name', label: 'Vaccine' },
    { key: 'batch_code', label: 'Batch' },
    { key: 'farm_name', label: 'Farm' },
    { key: 'status', label: 'Status' },
    { key: 'actions', label: 'Actions', align: 'right' },
];

function applyFilters(): void {
    router.get(
        healthRoutes.vaccinations.index.url(),
        {
            status: statusFilter.value || undefined,
            farm_id: farmId.value || undefined,
        },
        { preserveState: true, replace: true },
    );
}

function openCompleteModal(row: VaccinationRow): void {
    activeVaccination.value = row;
    completeForm.administered_date = props.today;
    completeForm.birds_vaccinated = String(row.batch_population);
    completeForm.administered_by = '';
    completeForm.inventory_item_id = '';
    completeForm.quantity_used = '';
    completeForm.observations = '';
}

function submitComplete(): void {
    if (!activeVaccination.value) {
        return;
    }

    completeForm.post(
        healthRoutes.vaccinations.complete.url(activeVaccination.value.id),
        {
            preserveScroll: true,
            onSuccess: () => {
                activeVaccination.value = null;
            },
        },
    );
}

function submitSchedule(): void {
    scheduleForm.post(healthRoutes.vaccinations.schedules.store.url(), {
        preserveScroll: true,
        onSuccess: () => {
            scheduleOpen.value = false;
            scheduleForm.reset();
        },
    });
}
</script>

<template>
    <Head title="Vaccines" />

    <PageContainer>
        <PageHeader
            title="Bird Vaccines"
            subtitle="See upcoming, overdue, and finished vaccinations for every batch."
        >
            <template #actions>
                <Button
                    v-if="can('vaccinations.create')"
                    type="button"
                    variant="outline"
                    size="sm"
                    @click="scheduleOpen = true"
                >
                    <Plus class="size-4" />
                    Add Vaccine Rule
                </Button>
            </template>
        </PageHeader>

        <DataTable
            :columns="columns"
            :paginator="records"
            empty-title="No vaccine tasks yet"
            empty-message="Vaccination dates are automatically created when you add a new bird batch."
            :empty-icon="Syringe"
        >
            <template #filters>
                <div class="flex flex-wrap items-center gap-3">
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
                    <select
                        v-model="statusFilter"
                        aria-label="Filter by status"
                        class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                        @change="applyFilters"
                    >
                        <option value="">All Statuses</option>
                        <option
                            v-for="s in statuses"
                            :key="s.value"
                            :value="s.value"
                        >
                            {{ s.label }}
                        </option>
                    </select>
                </div>
            </template>

            <template #cell-vaccine_name="{ row }">
                <span class="font-semibold text-foreground">{{
                    row.vaccine_name
                }}</span>
                <span
                    v-if="row.administered_date"
                    class="block text-xs text-muted-foreground"
                >
                    Given on {{ row.administered_date }} by
                    {{ row.administered_by }}
                </span>
            </template>

            <template #cell-status="{ row }">
                <StatusBadge
                    :status="
                        row.status === 'completed'
                            ? 'approved'
                            : row.status === 'overdue'
                              ? 'rejected'
                              : 'pending'
                    "
                    :label="row.status_label"
                />
            </template>

            <template #cell-actions="{ row }">
                <div class="flex justify-end">
                    <Button
                        v-if="
                            row.status !== 'completed' &&
                            can('vaccinations.complete')
                        "
                        type="button"
                        size="sm"
                        @click="openCompleteModal(row)"
                    >
                        <Check class="size-3.5" />
                        Mark Done
                    </Button>
                </div>
            </template>
        </DataTable>

        <!-- COMPLETE MODAL -->
        <Dialog
            :open="activeVaccination !== null"
            @update:open="(v) => !v && (activeVaccination = null)"
        >
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Mark Vaccine Done</DialogTitle>
                    <DialogDescription>
                        {{ activeVaccination?.vaccine_name }} for batch
                        {{ activeVaccination?.batch_code }}
                    </DialogDescription>
                </DialogHeader>

                <form class="space-y-4" @submit.prevent="submitComplete">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="space-y-2">
                            <Label for="vac_date">Date Given</Label>
                            <Input
                                id="vac_date"
                                v-model="completeForm.administered_date"
                                type="date"
                                required
                            />
                        </div>
                        <div class="space-y-2">
                            <Label for="vac_birds">Birds Vaccinated</Label>
                            <Input
                                id="vac_birds"
                                v-model="completeForm.birds_vaccinated"
                                type="number"
                                min="1"
                                required
                            />
                        </div>
                    </div>
                    <div class="space-y-2">
                        <Label for="vac_by"
                            >Who Gave the Vaccine?
                            <span class="text-destructive">*</span></Label
                        >
                        <Input
                            id="vac_by"
                            v-model="completeForm.administered_by"
                            required
                            placeholder="e.g. Dr. Musa / Farm Supervisor"
                        />
                        <InputError
                            :message="completeForm.errors.administered_by"
                        />
                    </div>
                    <div class="space-y-2">
                        <Label for="vac_notes">Notes</Label>
                        <Input
                            id="vac_notes"
                            v-model="completeForm.observations"
                            placeholder="Optional"
                        />
                    </div>

                    <DialogFooter class="gap-2 sm:gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            @click="activeVaccination = null"
                            >Cancel</Button
                        >
                        <Button
                            type="submit"
                            :disabled="completeForm.processing"
                            >Save</Button
                        >
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <!-- ADD SCHEDULE TEMPLATE MODAL -->
        <Dialog v-model:open="scheduleOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Add Vaccine Rule</DialogTitle>
                    <DialogDescription>
                        New bird batches will automatically schedule this
                        vaccine at the chosen age.
                    </DialogDescription>
                </DialogHeader>
                <form class="space-y-4" @submit.prevent="submitSchedule">
                    <div class="space-y-2">
                        <Label for="sched_name">Schedule Title</Label>
                        <Input
                            id="sched_name"
                            v-model="scheduleForm.name"
                            required
                            placeholder="e.g. Lasota Booster (Week 8)"
                        />
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="space-y-2">
                            <Label for="sched_vac">Vaccine Name</Label>
                            <Input
                                id="sched_vac"
                                v-model="scheduleForm.vaccine_name"
                                required
                            />
                        </div>
                        <div class="space-y-2">
                            <Label for="sched_age">Bird Age (Days)</Label>
                            <Input
                                id="sched_age"
                                v-model="scheduleForm.target_age_days"
                                type="number"
                                min="0"
                                required
                            />
                        </div>
                    </div>
                    <div class="space-y-2">
                        <Label for="sched_method">How It Is Given</Label>
                        <Input
                            id="sched_method"
                            v-model="scheduleForm.administration_method"
                        />
                    </div>
                    <DialogFooter class="gap-2 sm:gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            @click="scheduleOpen = false"
                            >Cancel</Button
                        >
                        <Button
                            type="submit"
                            :disabled="scheduleForm.processing"
                            >Save Rule</Button
                        >
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </PageContainer>
</template>
