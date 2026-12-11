<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Bird, MapPin, Pencil, Plus, Trash2, Warehouse } from '@lucide/vue';
import ConfirmModal from '@/components/pfims/ConfirmModal.vue';
import DataTable, {
    type DataTableColumn,
} from '@/components/pfims/DataTable.vue';
import PageContainer from '@/components/pfims/PageContainer.vue';
import PageHeader from '@/components/pfims/PageHeader.vue';
import SectionCard from '@/components/pfims/SectionCard.vue';
import StatCard from '@/components/pfims/StatCard.vue';
import StatusBadge from '@/components/pfims/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { useConfirm } from '@/composables/useConfirm';
import { usePermission } from '@/composables/usePermission';
import { dashboard } from '@/routes';
import farmsRoutes from '@/routes/farms';
import pensRoutes from '@/routes/pens';
import type { PaginatedData } from '@/types';

type PenRow = {
    id: number;
    code: string;
    name: string;
    type: string;
    capacity: number;
    current_population: number;
    status: string;
};

const props = defineProps<{
    farm: {
        id: number;
        code: string;
        name: string;
        location: string;
        address: string | null;
        latitude: string | null;
        longitude: string | null;
        phone: string | null;
        status: string;
        established_year: number | null;
        notes: string | null;
        total_capacity: number;
        current_population: number;
    };
    pens: PaginatedData<PenRow>;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Farms', href: farmsRoutes.index() },
            { title: 'Farm Details', href: '#' },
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

const columns: DataTableColumn[] = [
    { key: 'code', label: 'Code' },
    { key: 'name', label: 'Pen Name' },
    { key: 'type', label: 'Type' },
    { key: 'capacity', label: 'Capacity', align: 'right' },
    { key: 'current_population', label: 'Current Birds', align: 'right' },
    { key: 'status', label: 'Status' },
    { key: 'actions', label: 'Actions', align: 'right' },
];

function requestDeleteFarm(): void {
    confirm({
        title: 'Delete Farm',
        message: `Are you sure you want to delete "${props.farm.name}"? This action cannot be undone.`,
        confirmLabel: 'Delete Farm',
        variant: 'danger',
        onConfirm: async () => {
            await new Promise<void>((resolve) => {
                router.delete(farmsRoutes.destroy.url(props.farm.id), {
                    onFinish: () => resolve(),
                });
            });
        },
    });
}
</script>

<template>
    <Head :title="farm.name" />

    <PageContainer>
        <PageHeader
            :title="`${farm.name} (${farm.code})`"
            :subtitle="farm.location"
        >
            <template #actions>
                <Button v-if="can('pens.create')" as-child size="sm">
                    <Link
                        :href="
                            pensRoutes.create({ query: { farm_id: farm.id } })
                        "
                    >
                        <Plus class="size-4" />
                        Add Pen
                    </Link>
                </Button>
                <Button
                    v-if="can('farms.update')"
                    as-child
                    variant="outline"
                    size="sm"
                >
                    <Link :href="farmsRoutes.edit(farm.id)">
                        <Pencil class="size-4" />
                        Edit Farm
                    </Link>
                </Button>
                <Button
                    v-if="can('farms.delete')"
                    type="button"
                    variant="destructive"
                    size="sm"
                    @click="requestDeleteFarm"
                >
                    <Trash2 class="size-4" />
                    Delete
                </Button>
            </template>
        </PageHeader>

        <div class="grid gap-4 sm:grid-cols-3">
            <StatCard
                label="Registered Pens"
                :value="pens.total"
                :icon="Warehouse"
                tone="emerald"
            />
            <StatCard
                label="Total Pen Capacity"
                :value="farm.total_capacity.toLocaleString()"
                hint="Maximum bird capacity"
                :icon="Bird"
                tone="amber"
            />
            <StatCard
                label="Coordinates"
                :value="
                    farm.latitude && farm.longitude
                        ? `${farm.latitude}, ${farm.longitude}`
                        : 'Not set'
                "
                :hint="
                    farm.established_year
                        ? `Established ${farm.established_year}`
                        : undefined
                "
                :icon="MapPin"
                tone="slate"
            />
        </div>

        <SectionCard title="Location Information">
            <dl class="grid gap-4 text-sm sm:grid-cols-3">
                <div>
                    <dt class="text-xs font-medium text-muted-foreground">
                        Status
                    </dt>
                    <dd class="mt-1"><StatusBadge :status="farm.status" /></dd>
                </div>
                <div>
                    <dt class="text-xs font-medium text-muted-foreground">
                        Phone
                    </dt>
                    <dd class="mt-1 font-medium text-foreground">
                        {{ farm.phone || '—' }}
                    </dd>
                </div>
                <div>
                    <dt class="text-xs font-medium text-muted-foreground">
                        Address
                    </dt>
                    <dd class="mt-1 font-medium text-foreground">
                        {{ farm.address || '—' }}
                    </dd>
                </div>
                <div v-if="farm.notes" class="sm:col-span-3">
                    <dt class="text-xs font-medium text-muted-foreground">
                        Notes
                    </dt>
                    <dd class="mt-1 text-foreground">{{ farm.notes }}</dd>
                </div>
            </dl>
        </SectionCard>

        <DataTable
            :columns="columns"
            :paginator="pens"
            empty-title="No pens registered"
            empty-message="Register the poultry housing pens belonging to this farm."
            :empty-icon="Warehouse"
        >
            <template #empty-action>
                <Button v-if="can('pens.create')" as-child size="sm">
                    <Link
                        :href="
                            pensRoutes.create({ query: { farm_id: farm.id } })
                        "
                    >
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

            <template #cell-type="{ row }">
                <span class="capitalize">{{ row.type }}</span>
            </template>

            <template #cell-capacity="{ row }">
                {{ row.capacity.toLocaleString() }}
            </template>

            <template #cell-current_population="{ row }">
                {{ row.current_population.toLocaleString() }}
            </template>

            <template #cell-status="{ row }">
                <StatusBadge :status="row.status" />
            </template>

            <template #cell-actions="{ row }">
                <div class="flex justify-end">
                    <Button
                        v-if="can('pens.update')"
                        as-child
                        variant="ghost"
                        size="icon-sm"
                    >
                        <Link :href="pensRoutes.edit(row.id)">
                            <Pencil class="size-4" />
                        </Link>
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
