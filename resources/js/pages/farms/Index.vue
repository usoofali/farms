<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Building2, Eye, Pencil, Plus, Search, Trash2 } from '@lucide/vue';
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
import farmsRoutes from '@/routes/farms';
import type { PaginatedData } from '@/types';

type FarmRow = {
    id: number;
    code: string;
    name: string;
    location: string;
    phone: string | null;
    status: string;
    established_year: number | null;
    pens_count: number;
    total_capacity: number;
    current_population: number;
};

const props = defineProps<{
    farms: PaginatedData<FarmRow>;
    filters: {
        search: string;
        status: string;
        per_page: number;
    };
    statuses: Array<{ value: string; label: string }>;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Farms', href: farmsRoutes.index() },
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
const status = ref(props.filters.status);

const columns: DataTableColumn[] = [
    { key: 'code', label: 'Code' },
    { key: 'name', label: 'Farm Name' },
    { key: 'location', label: 'Location' },
    { key: 'pens_count', label: 'Pens', align: 'center' },
    { key: 'total_capacity', label: 'Capacity', align: 'right' },
    { key: 'status', label: 'Status' },
    { key: 'actions', label: 'Actions', align: 'right' },
];

function applyFilters(): void {
    router.get(
        farmsRoutes.index.url(),
        {
            search: search.value || undefined,
            status: status.value || undefined,
        },
        { preserveState: true, replace: true },
    );
}

function resetFilters(): void {
    search.value = '';
    status.value = '';
    applyFilters();
}

function requestDelete(farm: FarmRow): void {
    confirm({
        title: 'Delete Farm',
        message: `Are you sure you want to delete "${farm.name}"? All empty pens under this farm will also be removed.`,
        confirmLabel: 'Delete Farm',
        variant: 'danger',
        onConfirm: async () => {
            await new Promise<void>((resolve) => {
                router.delete(farmsRoutes.destroy.url(farm.id), {
                    preserveScroll: true,
                    onFinish: () => resolve(),
                });
            });
        },
    });
}
</script>

<template>
    <Head title="Farms" />

    <PageContainer>
        <PageHeader
            title="Farms"
            subtitle="Manage your farm locations and total bird space."
        >
            <template #actions>
                <Button v-if="can('farms.create')" as-child>
                    <Link :href="farmsRoutes.create()">
                        <Plus class="size-4" />
                        Add Farm
                    </Link>
                </Button>
            </template>
        </PageHeader>

        <DataTable
            :columns="columns"
            :paginator="farms"
            empty-title="No farms found"
            empty-message="No farms match your search."
            :empty-icon="Building2"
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
                            placeholder="Search by farm name, code, or location..."
                            class="pl-9"
                        />
                    </div>
                    <select
                        v-model="status"
                        aria-label="Filter by status"
                        class="h-9 rounded-md border border-input bg-background px-3 text-sm text-foreground shadow-xs outline-none focus:border-ring"
                        @change="applyFilters"
                    >
                        <option value="">All Statuses</option>
                        <option
                            v-for="item in statuses"
                            :key="item.value"
                            :value="item.value"
                        >
                            {{ item.label }}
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
                <Button v-if="can('farms.create')" as-child size="sm">
                    <Link :href="farmsRoutes.create()">
                        <Plus class="size-4" />
                        Create First Farm
                    </Link>
                </Button>
            </template>

            <template #cell-code="{ row }">
                <span class="font-mono text-xs font-bold text-primary">
                    {{ row.code }}
                </span>
            </template>

            <template #cell-name="{ row }">
                <Link
                    :href="farmsRoutes.show(row.id)"
                    class="font-semibold text-foreground hover:text-primary hover:underline"
                >
                    {{ row.name }}
                </Link>
            </template>

            <template #cell-total_capacity="{ row }">
                <span class="font-medium">{{
                    row.total_capacity.toLocaleString()
                }}</span>
            </template>

            <template #cell-status="{ row }">
                <StatusBadge :status="row.status" />
            </template>

            <template #cell-actions="{ row }">
                <div class="flex items-center justify-end gap-1.5">
                    <Button
                        as-child
                        variant="ghost"
                        size="icon-sm"
                        title="View farm"
                    >
                        <Link :href="farmsRoutes.show(row.id)">
                            <Eye class="size-4" />
                        </Link>
                    </Button>
                    <Button
                        v-if="can('farms.update')"
                        as-child
                        variant="ghost"
                        size="icon-sm"
                        title="Edit farm"
                    >
                        <Link :href="farmsRoutes.edit(row.id)">
                            <Pencil class="size-4" />
                        </Link>
                    </Button>
                    <Button
                        v-if="can('farms.delete')"
                        type="button"
                        variant="ghost"
                        size="icon-sm"
                        class="text-destructive hover:text-destructive"
                        title="Delete farm"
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
