<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { Pencil, Plus, Search, UserCheck, Users, UserX } from '@lucide/vue';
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
import adminRoutes from '@/routes/admin';
import type { FarmSummary, PaginatedData } from '@/types';

type UserRow = {
    id: number;
    name: string;
    email: string;
    phone: string | null;
    job_title: string | null;
    is_active: boolean;
    last_login_at: string | null;
    roles: string[];
    direct_permissions_count: number;
    farms: FarmSummary[];
};

const props = defineProps<{
    users: PaginatedData<UserRow>;
    roles: string[];
    filters: {
        search: string;
        role: string;
        status: string;
        per_page: number;
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Users', href: adminRoutes.users.index() },
        ],
    },
});

const page = usePage();
const { can } = usePermission();
const {
    state: confirmState,
    confirm,
    submit: confirmSubmit,
    close: confirmClose,
} = useConfirm();

const search = ref(props.filters.search);
const role = ref(props.filters.role);
const status = ref(props.filters.status);

const columns: DataTableColumn[] = [
    { key: 'name', label: 'Staff Member' },
    { key: 'roles', label: 'Roles & Overrides' },
    { key: 'farms', label: 'Assigned Farms' },
    { key: 'status', label: 'Status' },
    { key: 'last_login_at', label: 'Last Login' },
    { key: 'actions', label: 'Actions', align: 'right' },
];

function applyFilters(): void {
    router.get(
        adminRoutes.users.index.url(),
        {
            search: search.value || undefined,
            role: role.value || undefined,
            status: status.value || undefined,
        },
        { preserveState: true, replace: true },
    );
}

function resetFilters(): void {
    search.value = '';
    role.value = '';
    status.value = '';
    applyFilters();
}

function requestToggleActive(managedUser: UserRow): void {
    const deactivating = managedUser.is_active;

    confirm({
        title: deactivating
            ? 'Deactivate User Account'
            : 'Reactivate User Account',
        message: deactivating
            ? `Deactivate "${managedUser.name}"? They will immediately lose access to the system.`
            : `Reactivate "${managedUser.name}" so they can sign in again?`,
        confirmLabel: deactivating
            ? 'Deactivate Account'
            : 'Reactivate Account',
        variant: deactivating ? 'danger' : 'primary',
        requireReason: deactivating,
        reasonLabel: 'Deactivation Reason',
        reasonPlaceholder: 'Explain why this account is being deactivated...',
        onConfirm: async (reason) => {
            await new Promise<void>((resolve) => {
                router.post(
                    adminRoutes.users.toggleActive.url(managedUser.id),
                    { reason: reason || null },
                    {
                        preserveScroll: true,
                        onFinish: () => resolve(),
                    },
                );
            });
        },
    });
}
</script>

<template>
    <Head title="Users" />

    <PageContainer>
        <PageHeader
            title="Staff & Users"
            subtitle="Manage staff accounts, roles, extra permissions, and assigned farms."
        >
            <template #actions>
                <Button v-if="can('users.create')" as-child>
                    <Link :href="adminRoutes.users.create()">
                        <Plus class="size-4" />
                        Add User
                    </Link>
                </Button>
            </template>
        </PageHeader>

        <DataTable
            :columns="columns"
            :paginator="users"
            empty-title="No users found"
            empty-message="No staff accounts match your current filters."
            :empty-icon="Users"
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
                            placeholder="Search by name, email, or job title..."
                            class="pl-9"
                        />
                    </div>
                    <select
                        v-model="role"
                        aria-label="Filter by role"
                        class="h-9 rounded-md border border-input bg-background px-3 text-sm shadow-xs outline-none focus:border-ring"
                        @change="applyFilters"
                    >
                        <option value="">All Roles</option>
                        <option v-for="r in roles" :key="r" :value="r">
                            {{ r }}
                        </option>
                    </select>
                    <select
                        v-model="status"
                        aria-label="Filter by status"
                        class="h-9 rounded-md border border-input bg-background px-3 text-sm shadow-xs outline-none focus:border-ring"
                        @change="applyFilters"
                    >
                        <option value="">All Statuses</option>
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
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

            <template #cell-name="{ row }">
                <div>
                    <p class="font-semibold text-foreground">{{ row.name }}</p>
                    <p class="text-xs text-muted-foreground">{{ row.email }}</p>
                    <p
                        v-if="row.job_title"
                        class="text-[11px] text-muted-foreground"
                    >
                        {{ row.job_title }}
                    </p>
                </div>
            </template>

            <template #cell-roles="{ row }">
                <div class="flex flex-wrap items-center gap-1.5">
                    <span
                        v-for="r in row.roles"
                        :key="r"
                        class="rounded-md bg-secondary px-2 py-0.5 text-xs font-medium text-secondary-foreground"
                    >
                        {{ r }}
                    </span>
                    <span
                        v-if="row.direct_permissions_count > 0"
                        class="rounded-md bg-amber-100 px-2 py-0.5 text-[11px] font-semibold text-amber-800 dark:bg-amber-950/60 dark:text-amber-300"
                    >
                        +{{ row.direct_permissions_count }} direct
                    </span>
                </div>
            </template>

            <template #cell-farms="{ row }">
                <div v-if="row.farms.length > 0" class="flex flex-wrap gap-1">
                    <span
                        v-for="farm in row.farms"
                        :key="farm.id"
                        class="rounded-md border border-border px-2 py-0.5 text-xs font-medium"
                    >
                        {{ farm.code }}
                    </span>
                </div>
                <span v-else class="text-xs text-muted-foreground"
                    >None / Global</span
                >
            </template>

            <template #cell-status="{ row }">
                <StatusBadge :status="row.is_active ? 'active' : 'inactive'" />
            </template>

            <template #cell-last_login_at="{ row }">
                <span class="text-xs text-muted-foreground">
                    {{ row.last_login_at ?? 'Never' }}
                </span>
            </template>

            <template #cell-actions="{ row }">
                <div class="flex items-center justify-end gap-1.5">
                    <Button
                        v-if="can('users.update')"
                        as-child
                        variant="ghost"
                        size="icon-sm"
                        title="Edit user"
                    >
                        <Link :href="adminRoutes.users.edit(row.id)">
                            <Pencil class="size-4" />
                        </Link>
                    </Button>
                    <Button
                        v-if="
                            can('users.deactivate') &&
                            row.id !== page.props.auth.user.id
                        "
                        type="button"
                        variant="ghost"
                        size="icon-sm"
                        :class="
                            row.is_active
                                ? 'text-destructive hover:text-destructive'
                                : 'text-emerald-600 hover:text-emerald-700'
                        "
                        :title="
                            row.is_active ? 'Deactivate user' : 'Activate user'
                        "
                        @click="requestToggleActive(row)"
                    >
                        <UserX v-if="row.is_active" class="size-4" />
                        <UserCheck v-else class="size-4" />
                    </Button>
                </div>
            </template>
        </DataTable>

        <ConfirmModal
            v-model:open="confirmState.open"
            v-model:reason="confirmState.reason"
            :title="confirmState.title"
            :message="confirmState.message"
            :confirm-label="confirmState.confirmLabel"
            :variant="confirmState.variant"
            :loading="confirmState.loading"
            :require-reason="confirmState.requireReason"
            :reason-label="confirmState.reasonLabel"
            :reason-placeholder="confirmState.reasonPlaceholder"
            :reason-error="confirmState.reasonError"
            @confirm="confirmSubmit"
            @cancel="confirmClose"
        />
    </PageContainer>
</template>
