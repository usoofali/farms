<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Bird, Eye, Plus, Search } from '@lucide/vue';
import { ref } from 'vue';
import DataTable, {
    type DataTableColumn,
} from '@/components/pfims/DataTable.vue';
import PageContainer from '@/components/pfims/PageContainer.vue';
import PageHeader from '@/components/pfims/PageHeader.vue';
import StatusBadge from '@/components/pfims/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { usePermission } from '@/composables/usePermission';
import { dashboard } from '@/routes';
import batchesRoutes from '@/routes/batches';
import type { FarmSummary, PaginatedData } from '@/types';

type BatchRow = {
    id: number;
    batch_code: string;
    origin_farm_name: string;
    origin_farm_code: string;
    supplier_name: string;
    breed: string;
    arrival_date: string;
    age_weeks: number;
    age_label: string;
    initial_quantity: number;
    current_population: number;
    survival_pct: number;
    stage: string;
    stage_label: string;
};

const props = defineProps<{
    batches: PaginatedData<BatchRow>;
    farms: FarmSummary[];
    stages: Array<{ value: string; label: string }>;
    filters: {
        search: string;
        stage: string;
        farm_id: number | null;
        per_page: number;
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Poultry Batches', href: batchesRoutes.index() },
        ],
    },
});

const { can } = usePermission();

const search = ref(props.filters.search);
const stage = ref(props.filters.stage);
const farmId = ref(
    props.filters.farm_id !== null ? String(props.filters.farm_id) : '',
);

const columns: DataTableColumn[] = [
    { key: 'batch_code', label: 'Batch Code' },
    { key: 'origin_farm_name', label: 'Origin Farm' },
    { key: 'age_label', label: 'Flock Age' },
    { key: 'current_population', label: 'Live / Initial', align: 'right' },
    { key: 'survival_pct', label: 'Survival', align: 'right' },
    { key: 'stage', label: 'Stage' },
    { key: 'actions', label: 'Actions', align: 'right' },
];

function applyFilters(): void {
    router.get(
        batchesRoutes.index.url(),
        {
            search: search.value || undefined,
            stage: stage.value || undefined,
            farm_id: farmId.value || undefined,
        },
        { preserveState: true, replace: true },
    );
}

function resetFilters(): void {
    search.value = '';
    stage.value = '';
    farmId.value = '';
    applyFilters();
}
</script>

<template>
    <Head title="Poultry Batches" />

    <PageContainer>
        <PageHeader
            title="Bird Batches"
            subtitle="See your bird batches, their age in weeks, live bird counts, and current stage."
        >
            <template #actions>
                <Button v-if="can('batches.create')" as-child>
                    <Link :href="batchesRoutes.create()">
                        <Plus class="size-4" />
                        Register Batch
                    </Link>
                </Button>
            </template>
        </PageHeader>

        <DataTable
            :columns="columns"
            :paginator="batches"
            empty-title="No bird batches yet"
            empty-message="Add a new batch of chicks or pullets to start tracking your birds."
            :empty-icon="Bird"
        >
            <template #filters>
                <form
                    class="flex flex-col gap-3 sm:flex-row sm:items-center"
                    @submit.prevent="applyFilters"
                >
                    <div class="relative flex-1">
                        <Search
                            class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                        />
                        <Input
                            v-model="search"
                            type="search"
                            placeholder="Search by batch code or breed..."
                            class="pl-9"
                        />
                    </div>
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
                        v-model="stage"
                        aria-label="Filter by stage"
                        class="h-9 rounded-md border border-input bg-background px-3 text-sm shadow-xs outline-none focus:border-ring"
                        @change="applyFilters"
                    >
                        <option value="">All Stages</option>
                        <option
                            v-for="s in stages"
                            :key="s.value"
                            :value="s.value"
                        >
                            {{ s.label }}
                        </option>
                    </select>
                    <div class="flex items-center gap-2">
                        <Button type="submit" size="sm">Filter</Button>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            @click="resetFilters"
                        >
                            Reset
                        </Button>
                    </div>
                </form>
            </template>

            <template #empty-action>
                <Button v-if="can('batches.create')" as-child size="sm">
                    <Link :href="batchesRoutes.create()">
                        <Plus class="size-4" />
                        Register First Batch
                    </Link>
                </Button>
            </template>

            <template #cell-batch_code="{ row }">
                <Link
                    :href="batchesRoutes.show(row.id)"
                    class="font-mono text-xs font-bold text-primary hover:underline"
                >
                    {{ row.batch_code }}
                </Link>
                <span class="block text-xs text-muted-foreground">
                    {{ row.breed }} · Arrived {{ row.arrival_date }}
                </span>
            </template>

            <template #cell-age_label="{ row }">
                <span class="font-semibold text-foreground">{{
                    row.age_label
                }}</span>
                <span class="block text-xs text-muted-foreground"
                    >{{ row.age_weeks }} weeks</span
                >
            </template>

            <template #cell-current_population="{ row }">
                <span class="font-semibold text-foreground">{{
                    row.current_population.toLocaleString()
                }}</span>
                <span class="block text-xs text-muted-foreground"
                    >of {{ row.initial_quantity.toLocaleString() }}</span
                >
            </template>

            <template #cell-survival_pct="{ row }">
                <span class="font-semibold text-foreground"
                    >{{ row.survival_pct }}%</span
                >
            </template>

            <template #cell-stage="{ row }">
                <StatusBadge :status="row.stage" :label="row.stage_label" />
            </template>

            <template #cell-actions="{ row }">
                <div class="flex justify-end">
                    <Button
                        as-child
                        variant="ghost"
                        size="icon-sm"
                        title="Inspect batch traceability"
                    >
                        <Link :href="batchesRoutes.show(row.id)">
                            <Eye class="size-4" />
                        </Link>
                    </Button>
                </div>
            </template>
        </DataTable>
    </PageContainer>
</template>
