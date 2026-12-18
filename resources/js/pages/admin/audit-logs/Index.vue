<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { History, Search } from '@lucide/vue';
import { ref } from 'vue';
import DataTable, {
    type DataTableColumn,
} from '@/components/pfims/DataTable.vue';
import PageContainer from '@/components/pfims/PageContainer.vue';
import PageHeader from '@/components/pfims/PageHeader.vue';
import StatusBadge from '@/components/pfims/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { dashboard } from '@/routes';
import adminRoutes from '@/routes/admin';
import type { FarmSummary, PaginatedData } from '@/types';

type AuditRow = {
    id: number;
    action: string;
    auditable_type: string;
    auditable_id: number | null;
    user_name: string;
    farm_name: string | null;
    old_values: Record<string, unknown> | null;
    new_values: Record<string, unknown> | null;
    reason: string | null;
    ip_address: string | null;
    created_at: string;
};

const props = defineProps<{
    logs: PaginatedData<AuditRow>;
    farms: FarmSummary[];
    actions: string[];
    filters: {
        search: string;
        action: string;
        farm_id: number | null;
        per_page: number;
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Audit Logs', href: adminRoutes.auditLogs.index() },
        ],
    },
});

const search = ref(props.filters.search);
const action = ref(props.filters.action);
const farmId = ref(
    props.filters.farm_id !== null ? String(props.filters.farm_id) : '',
);

const columns: DataTableColumn[] = [
    { key: 'created_at', label: 'Timestamp' },
    { key: 'user_name', label: 'Actor' },
    { key: 'action', label: 'Action' },
    { key: 'auditable_type', label: 'Record' },
    { key: 'farm_name', label: 'Farm' },
    { key: 'reason', label: 'Notes / Changes' },
];

function applyFilters(): void {
    router.get(
        adminRoutes.auditLogs.index.url(),
        {
            search: search.value || undefined,
            action: action.value || undefined,
            farm_id: farmId.value || undefined,
        },
        { preserveState: true, replace: true },
    );
}

function resetFilters(): void {
    search.value = '';
    action.value = '';
    farmId.value = '';
    applyFilters();
}
</script>

<template>
    <Head title="Audit Logs" />

    <PageContainer>
        <PageHeader
            title="Activity Log"
            subtitle="History of who changed what in the system."
        />

        <DataTable
            :columns="columns"
            :paginator="logs"
            empty-title="No activity found"
            empty-message="No activity matches your search."
            :empty-icon="History"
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
                            placeholder="Search by user, record type, or reason..."
                            class="pl-9"
                        />
                    </div>
                    <select
                        v-model="action"
                        aria-label="Filter by action"
                        class="h-9 rounded-md border border-input bg-background px-3 text-sm shadow-xs outline-none focus:border-ring"
                        @change="applyFilters"
                    >
                        <option value="">All Actions</option>
                        <option v-for="act in actions" :key="act" :value="act">
                            {{ act }}
                        </option>
                    </select>
                    <select
                        v-model="farmId"
                        aria-label="Filter by farm"
                        class="h-9 rounded-md border border-input bg-background px-3 text-sm shadow-xs outline-none focus:border-ring"
                        @change="applyFilters"
                    >
                        <option value="">All Farms</option>
                        <option
                            v-for="f in farms"
                            :key="f.id"
                            :value="String(f.id)"
                        >
                            {{ f.name }}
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

            <template #cell-created_at="{ row }">
                <span class="font-mono text-xs text-muted-foreground">
                    {{ row.created_at }}
                </span>
            </template>

            <template #cell-action="{ row }">
                <StatusBadge :status="row.action" />
            </template>

            <template #cell-auditable_type="{ row }">
                <span class="font-medium text-foreground">
                    {{ row.auditable_type }}
                    <template v-if="row.auditable_id"
                        >#{{ row.auditable_id }}</template
                    >
                </span>
            </template>

            <template #cell-reason="{ row }">
                <div class="max-w-[240px] space-y-1 text-xs">
                    <p
                        v-if="row.reason"
                        class="truncate font-medium text-foreground"
                        :title="row.reason"
                    >
                        {{ row.reason }}
                    </p>
                    <p
                        v-if="row.new_values"
                        class="truncate font-mono text-[11px] text-muted-foreground"
                    >
                        {{ JSON.stringify(row.new_values) }}
                    </p>
                </div>
            </template>
        </DataTable>
    </PageContainer>
</template>
