<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    AlertTriangle,
    ClipboardCheck,
    Egg,
    MinusCircle,
    Plus,
} from '@lucide/vue';
import { ref } from 'vue';
import InputError from '@/components/InputError.vue';
import DataTable, {
    type DataTableColumn,
} from '@/components/pfims/DataTable.vue';
import PageContainer from '@/components/pfims/PageContainer.vue';
import PageHeader from '@/components/pfims/PageHeader.vue';
import StatCard from '@/components/pfims/StatCard.vue';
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
import dailyLogRoutes from '@/routes/daily-log';
import eggsRoutes from '@/routes/eggs';
import type { FarmSummary, PaginatedData } from '@/types';

type EggRow = {
    id: number;
    production_date: string;
    farm_name: string;
    pen_name: string;
    batch_code: string;
    fresh_eggs: number;
    fresh_crates: number;
    fresh_loose: number;
    cracked_eggs: number;
    total_eggs: number;
    recorded_by: string;
};

type StockSummary = {
    fresh_eggs: number;
    fresh_crates: number;
    fresh_loose: number;
    cracked_eggs: number;
    cracked_crates: number;
    cracked_loose: number;
    today_eggs: number;
    today_crates: number;
    today_loose: number;
};

const props = defineProps<{
    productions: PaginatedData<EggRow>;
    stockSummary: StockSummary;
    farms: FarmSummary[];
    grades: Array<{ id: number; name: string; eggs_per_crate: number }>;
    writeOffTypes: Array<{ value: string; label: string }>;
    filters: {
        farm_id: number | null;
        per_page: number;
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Eggs & Store', href: eggsRoutes.index() },
        ],
    },
});

const { can } = usePermission();
const farmId = ref(
    props.filters.farm_id !== null ? String(props.filters.farm_id) : '',
);
const writeOffOpen = ref(false);

const writeOffForm = useForm({
    farm_id: props.farms[0]?.id ? String(props.farms[0].id) : '',
    egg_grade_id: props.grades[0]?.id ? String(props.grades[0].id) : '',
    movement_date: new Date().toISOString().slice(0, 10),
    type: 'damaged_writeoff',
    crates: 0,
    loose_eggs: 0,
    reason: '',
});

const columns: DataTableColumn[] = [
    { key: 'production_date', label: 'Date' },
    { key: 'farm_name', label: 'Farm' },
    { key: 'pen_name', label: 'Pen' },
    { key: 'batch_code', label: 'Batch' },
    { key: 'fresh_crates', label: 'Fresh Eggs', align: 'right' },
    { key: 'cracked_eggs', label: 'Cracked', align: 'right' },
    { key: 'total_eggs', label: 'Total Eggs', align: 'right' },
    { key: 'recorded_by', label: 'Recorded By' },
];

function applyFilters(): void {
    router.get(
        eggsRoutes.index.url(),
        {
            farm_id: farmId.value || undefined,
        },
        { preserveState: true, replace: true },
    );
}

function submitWriteOff(): void {
    writeOffForm.post(eggsRoutes.writeOff.url(), {
        preserveScroll: true,
        onSuccess: () => {
            writeOffOpen.value = false;
            writeOffForm.reset('crates', 'loose_eggs', 'reason');
        },
    });
}
</script>

<template>
    <Head title="Eggs & Store" />

    <PageContainer>
        <PageHeader
            title="Eggs & Egg Store"
            subtitle="See daily egg collections and how many crates are in the store right now."
        >
            <template #actions>
                <Button v-if="can('daily-log.create')" as-child size="sm">
                    <Link :href="dailyLogRoutes.create()">
                        <Plus class="size-4" />
                        Enter Daily Pen Log
                    </Link>
                </Button>
                <Button
                    v-if="can('eggs.correct')"
                    type="button"
                    variant="outline"
                    size="sm"
                    @click="writeOffOpen = true"
                >
                    <MinusCircle class="size-4" />
                    Record Store Breakage
                </Button>
            </template>
        </PageHeader>

        <div class="grid gap-4 sm:grid-cols-3">
            <StatCard
                label="Fresh Eggs in Store"
                :value="`${stockSummary.fresh_crates.toLocaleString()} crates`"
                :hint="`+ ${stockSummary.fresh_loose} pcs (${stockSummary.fresh_eggs.toLocaleString()} eggs)`"
                :icon="Egg"
                tone="emerald"
            />
            <StatCard
                label="Cracked / Damaged in Store"
                :value="`${stockSummary.cracked_crates.toLocaleString()} crates`"
                :hint="`+ ${stockSummary.cracked_loose} pcs (${stockSummary.cracked_eggs.toLocaleString()} eggs)`"
                :icon="AlertTriangle"
                tone="amber"
            />
            <StatCard
                label="Collected Today"
                :value="`${stockSummary.today_crates.toLocaleString()} crates`"
                :hint="`+ ${stockSummary.today_loose} pcs (${stockSummary.today_eggs.toLocaleString()} eggs)`"
                :icon="ClipboardCheck"
                tone="slate"
            />
        </div>

        <DataTable
            :columns="columns"
            :paginator="productions"
            empty-title="No egg records yet"
            empty-message="Daily egg collections will appear here once entered."
            :empty-icon="Egg"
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
                </div>
            </template>

            <template #cell-fresh_crates="{ row }">
                <span class="font-semibold text-foreground">
                    {{ row.fresh_crates.toLocaleString() }} crates
                </span>
                <span
                    v-if="row.fresh_loose > 0"
                    class="text-xs text-muted-foreground"
                >
                    + {{ row.fresh_loose }}
                </span>
            </template>

            <template #cell-cracked_eggs="{ row }">
                <span
                    :class="
                        row.cracked_eggs > 0
                            ? 'font-medium text-amber-700 dark:text-amber-400'
                            : 'text-muted-foreground'
                    "
                >
                    {{ row.cracked_eggs.toLocaleString() }}
                </span>
            </template>

            <template #cell-total_eggs="{ row }">
                <span class="font-medium text-foreground">
                    {{ row.total_eggs.toLocaleString() }}
                </span>
            </template>
        </DataTable>

        <Dialog v-model:open="writeOffOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>
                        Record Store Breakage / Correction
                    </DialogTitle>
                    <DialogDescription>
                        Remove eggs broken in the egg store or fix a store count
                        mistake.
                    </DialogDescription>
                </DialogHeader>

                <form class="space-y-4" @submit.prevent="submitWriteOff">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="space-y-2">
                            <Label for="wo_farm">Farm</Label>
                            <select
                                id="wo_farm"
                                v-model="writeOffForm.farm_id"
                                class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
                                required
                            >
                                <option
                                    v-for="f in farms"
                                    :key="f.id"
                                    :value="String(f.id)"
                                >
                                    {{ f.name }}
                                </option>
                            </select>
                        </div>
                        <div class="space-y-2">
                            <Label for="wo_grade">Egg Type</Label>
                            <select
                                id="wo_grade"
                                v-model="writeOffForm.egg_grade_id"
                                class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
                                required
                            >
                                <option
                                    v-for="g in grades"
                                    :key="g.id"
                                    :value="String(g.id)"
                                >
                                    {{ g.name }}
                                </option>
                            </select>
                        </div>
                        <div class="space-y-2">
                            <Label for="wo_type">Type</Label>
                            <select
                                id="wo_type"
                                v-model="writeOffForm.type"
                                class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
                            >
                                <option
                                    v-for="t in writeOffTypes"
                                    :key="t.value"
                                    :value="t.value"
                                >
                                    {{ t.label }}
                                </option>
                            </select>
                        </div>
                        <div class="space-y-2">
                            <Label for="wo_date">Date</Label>
                            <Input
                                id="wo_date"
                                v-model="writeOffForm.movement_date"
                                type="date"
                                required
                            />
                        </div>
                        <div class="space-y-2">
                            <Label for="wo_crates">Crates</Label>
                            <Input
                                id="wo_crates"
                                v-model.number="writeOffForm.crates"
                                type="number"
                                min="0"
                            />
                            <InputError :message="writeOffForm.errors.crates" />
                        </div>
                        <div class="space-y-2">
                            <Label for="wo_loose">Pieces (Single Eggs)</Label>
                            <Input
                                id="wo_loose"
                                v-model.number="writeOffForm.loose_eggs"
                                type="number"
                                min="0"
                            />
                        </div>
                    </div>

                    <div class="space-y-2">
                        <Label for="wo_reason">
                            Reason <span class="text-destructive">*</span>
                        </Label>
                        <Input
                            id="wo_reason"
                            v-model="writeOffForm.reason"
                            required
                            placeholder="e.g. Crate fell while stacking"
                        />
                        <InputError :message="writeOffForm.errors.reason" />
                    </div>

                    <DialogFooter class="gap-2 sm:gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            @click="writeOffOpen = false"
                        >
                            Cancel
                        </Button>
                        <Button
                            type="submit"
                            :disabled="writeOffForm.processing"
                        >
                            Save Change
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </PageContainer>
</template>
