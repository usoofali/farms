<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Pencil, Plus, Search, ShieldCheck, Trash2 } from '@lucide/vue';
import { ref } from 'vue';
import Heading from '@/components/Heading.vue';
import ConfirmModal from '@/components/pfims/ConfirmModal.vue';
import DataTable, {
    type DataTableColumn,
} from '@/components/pfims/DataTable.vue';
import StatusBadge from '@/components/pfims/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useConfirm } from '@/composables/useConfirm';
import { usePermission } from '@/composables/usePermission';
import { dashboard } from '@/routes';
import adminRoutes from '@/routes/admin';
import type { PaginatedData } from '@/types';

type RoleRow = {
    id: number;
    name: string;
    permissions_count: number;
    users_count: number;
    is_protected: boolean;
};

const props = defineProps<{
    roles: PaginatedData<RoleRow>;
    filters: {
        search: string;
        per_page: number;
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Roles & Permissions', href: adminRoutes.roles.index() },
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

const columns: DataTableColumn[] = [
    { key: 'name', label: 'Role Name' },
    { key: 'permissions_count', label: 'Permissions', align: 'center' },
    { key: 'users_count', label: 'Assigned Users', align: 'center' },
    { key: 'protection', label: 'Type' },
    { key: 'actions', label: 'Actions', align: 'right' },
];

function applyFilters(): void {
    router.get(
        adminRoutes.roles.index.url(),
        { search: search.value || undefined },
        { preserveState: true, replace: true },
    );
}

function resetFilters(): void {
    search.value = '';
    applyFilters();
}

function requestDelete(role: RoleRow): void {
    confirm({
        title: 'Delete Role',
        message: `Are you sure you want to delete the "${role.name}" role?`,
        confirmLabel: 'Delete Role',
        variant: 'danger',
        onConfirm: async () => {
            await new Promise<void>((resolve) => {
                router.delete(adminRoutes.roles.destroy.url(Number(role.id)), {
                    preserveScroll: true,
                    onFinish: () => resolve(),
                });
            });
        },
    });
}
</script>

<template>
    <Head title="Roles & Permissions" />

    <div class="space-y-6">
        <div
            class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
        >
            <Heading
                variant="small"
                title="Roles & Permissions"
                description="Create custom roles and control module-level permissions dynamically."
            />
            <Button v-if="can('roles.create')" as-child size="sm">
                <Link :href="adminRoutes.roles.create()">
                    <Plus class="size-4" />
                    Create Role
                </Link>
            </Button>
        </div>

        <DataTable
            :columns="columns"
            :paginator="roles"
            empty-title="No roles found"
            empty-message="No roles match your search criteria."
            :empty-icon="ShieldCheck"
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
                            placeholder="Search by role name..."
                            class="pl-9"
                        />
                    </div>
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

            <template #cell-name="{ row }">
                <span class="font-semibold text-foreground capitalize">
                    {{ row.name.replace(/-/g, ' ') }}
                </span>
                <span class="block font-mono text-xs text-muted-foreground">
                    {{ row.name }}
                </span>
            </template>

            <template #cell-protection="{ row }">
                <StatusBadge
                    :status="row.is_protected ? 'approved' : 'active'"
                    :label="row.is_protected ? 'Main Admin Role' : 'Editable'"
                />
            </template>

            <template #cell-actions="{ row }">
                <div class="flex items-center justify-end gap-1.5">
                    <Button
                        v-if="can('roles.update')"
                        as-child
                        variant="ghost"
                        size="icon-sm"
                        title="Edit role permissions"
                    >
                        <Link :href="adminRoutes.roles.edit(Number(row.id))">
                            <Pencil class="size-4" />
                        </Link>
                    </Button>
                    <Button
                        v-if="can('roles.delete') && !row.is_protected"
                        type="button"
                        variant="ghost"
                        size="icon-sm"
                        class="text-destructive hover:text-destructive"
                        title="Delete role"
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
    </div>
</template>
