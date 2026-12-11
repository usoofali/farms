<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { Pencil, Plus, Search, Truck, Wallet } from '@lucide/vue';
import { ref } from 'vue';
import InputError from '@/components/InputError.vue';
import DataTable, {
    type DataTableColumn,
} from '@/components/pfims/DataTable.vue';
import PageContainer from '@/components/pfims/PageContainer.vue';
import PageHeader from '@/components/pfims/PageHeader.vue';
import StatCard from '@/components/pfims/StatCard.vue';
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
import suppliersRoutes from '@/routes/suppliers';
import type { PaginatedData } from '@/types';

type SupplierRow = {
    id: number;
    name: string;
    contact_person: string | null;
    phone: string | null;
    email: string | null;
    address: string | null;
    category: string;
    category_label: string;
    is_active: boolean;
    notes: string | null;
    total_purchased: number;
    outstanding_payables: number;
};

const props = defineProps<{
    suppliers: PaginatedData<SupplierRow>;
    filters: {
        search: string;
        category: string | null;
        per_page: number;
    };
    categories: Array<{ value: string; label: string }>;
    summary: {
        total_suppliers: number;
        active_suppliers: number;
        total_owed_to_suppliers: number;
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Suppliers', href: suppliersRoutes.index() },
        ],
    },
});

const { can } = usePermission();

const search = ref(props.filters.search);
const categoryFilter = ref(props.filters.category ?? '');
const modalOpen = ref(false);
const editingSupplier = ref<SupplierRow | null>(null);

const form = useForm({
    name: '',
    contact_person: '',
    phone: '',
    email: '',
    address: '',
    category: props.categories[0]?.value ?? 'feed',
    is_active: true,
    notes: '',
});

const columns: DataTableColumn[] = [
    { key: 'name', label: 'Supplier' },
    { key: 'category_label', label: 'What They Supply' },
    { key: 'phone', label: 'Contact' },
    { key: 'total_purchased', label: 'Total Bought', align: 'right' },
    { key: 'outstanding_payables', label: 'Balance Owed', align: 'right' },
    { key: 'is_active', label: 'Status' },
    { key: 'actions', label: 'Actions', align: 'right' },
];

function applyFilters(): void {
    router.get(
        suppliersRoutes.index.url({
            query: {
                search: search.value || undefined,
                category: categoryFilter.value || undefined,
            },
        }),
        {},
        { preserveState: true, replace: true },
    );
}

function clearFilters(): void {
    search.value = '';
    categoryFilter.value = '';
    applyFilters();
}

function openCreateModal(): void {
    editingSupplier.value = null;
    form.reset();
    form.clearErrors();
    form.category = props.categories[0]?.value ?? 'feed';
    form.is_active = true;
    modalOpen.value = true;
}

function openEditModal(supplier: SupplierRow): void {
    editingSupplier.value = supplier;
    form.clearErrors();
    form.name = supplier.name;
    form.contact_person = supplier.contact_person ?? '';
    form.phone = supplier.phone ?? '';
    form.email = supplier.email ?? '';
    form.address = supplier.address ?? '';
    form.category = supplier.category;
    form.is_active = supplier.is_active;
    form.notes = supplier.notes ?? '';
    modalOpen.value = true;
}

function submitSupplier(): void {
    if (editingSupplier.value) {
        form.put(suppliersRoutes.update.url(editingSupplier.value.id), {
            preserveScroll: true,
            onSuccess: () => {
                modalOpen.value = false;
            },
        });
        return;
    }

    form.post(suppliersRoutes.store.url(), {
        preserveScroll: true,
        onSuccess: () => {
            modalOpen.value = false;
        },
    });
}

function formatMoney(amount: number): string {
    return `₦${amount.toLocaleString('en-NG', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
}
</script>

<template>
    <div>
        <Head title="Suppliers" />

        <PageContainer>
            <PageHeader
                title="Suppliers"
                subtitle="Vendors who supply chicks, feed, vaccines, and farm items."
            >
                <template #actions>
                    <Button
                        v-if="can('suppliers.manage')"
                        @click="openCreateModal"
                    >
                        <Plus class="size-4" />
                        Add Supplier
                    </Button>
                </template>
            </PageHeader>

            <div class="grid gap-4 sm:grid-cols-3">
                <StatCard
                    label="Total Suppliers"
                    :value="summary.total_suppliers"
                    :icon="Truck"
                />
                <StatCard
                    label="Active Suppliers"
                    :value="summary.active_suppliers"
                    tone="emerald"
                />
                <StatCard
                    label="Amount We Owe Suppliers"
                    :value="formatMoney(summary.total_owed_to_suppliers)"
                    :tone="
                        summary.total_owed_to_suppliers > 0 ? 'amber' : 'slate'
                    "
                    :icon="Wallet"
                />
            </div>

            <DataTable
                :columns="columns"
                :paginator="suppliers"
                empty-title="No suppliers yet"
                empty-message="Add your feed mills, hatcheries, and medicine vendors."
                :empty-icon="Truck"
            >
                <template #filters>
                    <form
                        class="flex flex-col gap-3 sm:flex-row sm:items-center"
                        @submit.prevent="applyFilters"
                    >
                        <div class="relative flex-1">
                            <Search
                                class="absolute top-2.5 left-3 size-4 text-muted-foreground"
                            />
                            <Input
                                v-model="search"
                                placeholder="Search supplier name, contact person, or phone..."
                                class="pl-9"
                            />
                        </div>
                        <select
                            v-model="categoryFilter"
                            class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                            @change="applyFilters"
                        >
                            <option value="">All Categories</option>
                            <option
                                v-for="c in categories"
                                :key="c.value"
                                :value="c.value"
                            >
                                {{ c.label }}
                            </option>
                        </select>
                        <Button type="submit" variant="secondary"
                            >Filter</Button
                        >
                        <Button
                            v-if="search || categoryFilter"
                            type="button"
                            variant="ghost"
                            @click="clearFilters"
                        >
                            Clear
                        </Button>
                    </form>
                </template>

                <template #cell-name="{ row }">
                    <div class="font-medium text-foreground">
                        {{ row.name }}
                    </div>
                    <div
                        v-if="row.address"
                        class="text-xs text-muted-foreground"
                    >
                        {{ row.address }}
                    </div>
                </template>

                <template #cell-phone="{ row }">
                    <div class="text-sm">
                        {{ row.contact_person || row.phone || '—' }}
                    </div>
                    <div
                        v-if="row.phone && row.contact_person"
                        class="text-xs text-muted-foreground"
                    >
                        {{ row.phone }}
                    </div>
                </template>

                <template #cell-total_purchased="{ row }">
                    {{ formatMoney(row.total_purchased) }}
                </template>

                <template #cell-outstanding_payables="{ row }">
                    <span
                        :class="
                            row.outstanding_payables > 0
                                ? 'font-semibold text-amber-700 dark:text-amber-300'
                                : 'text-muted-foreground'
                        "
                    >
                        {{ formatMoney(row.outstanding_payables) }}
                    </span>
                </template>

                <template #cell-is_active="{ row }">
                    <StatusBadge
                        :status="row.is_active ? 'active' : 'inactive'"
                    />
                </template>

                <template #cell-actions="{ row }">
                    <Button
                        v-if="can('suppliers.manage')"
                        variant="ghost"
                        size="sm"
                        @click="openEditModal(row)"
                    >
                        <Pencil class="size-4" />
                        Edit
                    </Button>
                </template>
            </DataTable>
        </PageContainer>

        <Dialog v-model:open="modalOpen">
            <DialogContent class="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>
                        {{
                            editingSupplier
                                ? 'Edit Supplier'
                                : 'Add New Supplier'
                        }}
                    </DialogTitle>
                    <DialogDescription>
                        Save supplier contact details for purchases and feed
                        deliveries.
                    </DialogDescription>
                </DialogHeader>

                <form class="space-y-4" @submit.prevent="submitSupplier">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="space-y-1.5 sm:col-span-2">
                            <Label for="supplier-name">Supplier Name</Label>
                            <Input
                                id="supplier-name"
                                v-model="form.name"
                                placeholder="e.g. Zaria Feed Mill Ltd"
                                required
                            />
                            <InputError :message="form.errors.name" />
                        </div>

                        <div class="space-y-1.5">
                            <Label for="supplier-category">Category</Label>
                            <select
                                id="supplier-category"
                                v-model="form.category"
                                class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
                            >
                                <option
                                    v-for="c in categories"
                                    :key="c.value"
                                    :value="c.value"
                                >
                                    {{ c.label }}
                                </option>
                            </select>
                            <InputError :message="form.errors.category" />
                        </div>

                        <div class="space-y-1.5">
                            <Label for="supplier-contact">Contact Person</Label>
                            <Input
                                id="supplier-contact"
                                v-model="form.contact_person"
                                placeholder="Sales rep name"
                            />
                            <InputError :message="form.errors.contact_person" />
                        </div>

                        <div class="space-y-1.5">
                            <Label for="supplier-phone">Phone Number</Label>
                            <Input
                                id="supplier-phone"
                                v-model="form.phone"
                                placeholder="080..."
                            />
                            <InputError :message="form.errors.phone" />
                        </div>

                        <div class="space-y-1.5">
                            <Label for="supplier-email">Email</Label>
                            <Input
                                id="supplier-email"
                                v-model="form.email"
                                type="email"
                                placeholder="supplier@example.com"
                            />
                            <InputError :message="form.errors.email" />
                        </div>

                        <div class="space-y-1.5 sm:col-span-2">
                            <Label for="supplier-address">Address</Label>
                            <Input
                                id="supplier-address"
                                v-model="form.address"
                                placeholder="Office or warehouse location"
                            />
                            <InputError :message="form.errors.address" />
                        </div>

                        <div class="space-y-1.5 sm:col-span-2">
                            <Label for="supplier-notes">Notes</Label>
                            <Input
                                id="supplier-notes"
                                v-model="form.notes"
                                placeholder="Optional notes"
                            />
                            <InputError :message="form.errors.notes" />
                        </div>

                        <div
                            v-if="editingSupplier"
                            class="flex items-center gap-2 sm:col-span-2"
                        >
                            <input
                                id="supplier-active"
                                v-model="form.is_active"
                                type="checkbox"
                                class="size-4 rounded border-input"
                            />
                            <Label for="supplier-active"
                                >Supplier is active</Label
                            >
                        </div>
                    </div>

                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            @click="modalOpen = false"
                        >
                            Cancel
                        </Button>
                        <Button type="submit" :disabled="form.processing">
                            {{
                                editingSupplier
                                    ? 'Save Changes'
                                    : 'Add Supplier'
                            }}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
