<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Pencil, Plus, Search, Trash2, Warehouse } from '@lucide/vue';
import { ref } from 'vue';
import ConfirmModal from '@/components/pfims/ConfirmModal.vue';
import DataTable, {
    type DataTableColumn,
} from '@/components/pfims/DataTable.vue';
import PageContainer from '@/components/pfims/PageContainer.vue';
import PageHeader from '@/components/pfims/PageHeader.vue';
import StatusBadge from '@/components/pfims/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useConfirm } from '@/composables/useConfirm';
import { usePermission } from '@/composables/usePermission';
import { dashboard } from '@/routes';
import pensRoutes from '@/routes/pens';
import type { FarmSummary, PaginatedData } from '@/types';

type PenRow = {
    id: number;
    farm_id: number;
    farm_name: string | null;
    farm_code: string | null;
    code: string;
    name: string;
    type: string;
    type_label: string;
    capacity: number;
    current_population: number;
    available_capacity: number;
    occupancy_pct: number;
    status: string;
};

const props = defineProps<{
    pens: PaginatedData<PenRow>;
    farms: FarmSummary[];
    filters: {
        search: string;
        farm_id: number | null;
        status: string;
        per_page: number;
    };
    statuses: Array<{ value: string; label: string }>;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Pens', href: pensRoutes.index() },
        ],
    },
});

const { can } = usePermission();
const {
    state: confirmState,
    confirm,
    submit: confirmSubmit,
    close: confirmClose,
} = useConfirm();

const search = ref(props.filters.search);
const farmId = ref(
    props.filters.farm_id !== null ? String(props.filters.farm_id) : '',
);
const status = ref(props.filters.status);

const columns: DataTableColumn[] = [
    { key: 'code', label: 'Code' },
    { key: 'name', label: 'Pen Name' },
    { key: 'farm_name', label: 'Farm' },
    { key: 'type_label', label: 'Type' },
    { key: 'capacity', label: 'Capacity', align: 'right' },
    { key: 'current_population', label: 'Live Birds', align: 'right' },
    { key: 'status', label: 'Status' },
    { key: 'actions', label: 'Actions', align: 'right' },
];

function applyFilters(): void {
    router.get(
        pensRoutes.index.url(),
        {
            search: search.value || undefined,
            farm_id: farmId.value || undefined,
            status: status.value || undefined,
        },
        { preserveState: true, replace: true },
    );
}

function resetFilters(): void {
    search.value = '';
    farmId.value = '';
    status.value = '';
    applyFilters();
}

function requestDelete(pen: PenRow): void {
    confirm({
        title: 'Delete Pen',
        message: `Are you sure you want to delete "${pen.name}" (${pen.code})?`,
        confirmLabel: 'Delete Pen',
        variant: 'danger',
        onConfirm: async () => {
            await new Promise<void>((resolve) => {
                router.delete(pensRoutes.destroy.url(pen.id), {
                    preserveScroll: true,
                    onFinish: () => resolve(),
                });
            });
        },
    });
}
</script>

<template>
    <Head title="Pens" />

    <PageContainer>
        <PageHeader
            title="Poultry Pens"
            subtitle="Manage poultry pens and how many birds each pen can hold."
        >
            <template #actions>
                <Button v-if="can('pens.create')" as-child>
                    <Link :href="pensRoutes.create()">
                        <Plus class="size-4" />
                        Add Pen
                    </Link>
                </Button>
            </template>
        </PageHeader>

        <DataTable
            :columns="columns"
            :paginator="pens"
            empty-title="No pens found"
            empty-message="No pens match your search, or no pens have been added yet."
            :empty-icon="Warehouse"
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
                            placeholder="Search by pen name or code..."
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
                        v-model="status"
                        aria-label="Filter by status"
                        class="h-9 rounded-md border border-input bg-background px-3 text-sm shadow-xs outline-none focus:border-ring"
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
                <Button v-if="can('pens.create')" as-child size="sm">
                    <Link :href="pensRoutes.create()">
                        <Plus class="size-4" />
                        Add Pen
                    </Link>
                </Button>
            </template>

            <template #cell-code="{ row }">
                <span class="font-mono text-xs font-bold text-primary">{{
                    row.code
                }}</span>
            </template>

            <template #cell-name="{ row }">
                <span class="font-semibold text-foreground">{{
                    row.name
                }}</span>
            </template>

            <template #cell-capacity="{ row }">
                {{ row.capacity.toLocaleString() }}
            </template>

            <template #cell-current_population="{ row }">
                <div class="space-y-0.5">
                    <span class="font-medium">{{
                        row.current_population.toLocaleString()
                    }}</span>
                    <span class="block text-[11px] text-muted-foreground">
                        {{ row.occupancy_pct }}% used
                    </span>
                </div>
            </template>

            <template #cell-status="{ row }">
                <StatusBadge :status="row.status" />
            </template>

            <template #cell-actions="{ row }">
                <div class="flex items-center justify-end gap-1.5">
                    <Button
                        v-if="can('pens.update')"
                        as-child
                        variant="ghost"
                        size="icon-sm"
                        title="Edit pen"
                    >
                        <Link :href="pensRoutes.edit(row.id)">
                            <Pencil class="size-4" />
                        </Link>
                    </Button>
                    <Button
                        v-if="can('pens.delete')"
                        type="button"
                        variant="ghost"
                        size="icon-sm"
                        class="text-destructive hover:text-destructive"
                        title="Delete pen"
                        @click="requestDelete(row)"
                    >
                        <Trash2 class="size-4" />
                    </Button>
                </div>
            </template>
        </DataTable>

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
