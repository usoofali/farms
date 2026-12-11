<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { Contact, Pencil, Plus, Search, Wallet } from '@lucide/vue';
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
import customersRoutes from '@/routes/customers';
import type { PaginatedData } from '@/types';

type CustomerRow = {
    id: number;
    name: string;
    phone: string | null;
    email: string | null;
    address: string | null;
    customer_type: string;
    customer_type_label: string;
    credit_limit: number | null;
    is_active: boolean;
    notes: string | null;
    open_bookings_count: number;
    total_sales_amount: number;
    outstanding_balance: number;
};

const props = defineProps<{
    customers: PaginatedData<CustomerRow>;
    filters: {
        search: string;
        customer_type: string | null;
        per_page: number;
    };
    customerTypes: Array<{ value: string; label: string }>;
    summary: {
        total_customers: number;
        active_customers: number;
        total_owed: number;
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Customers', href: customersRoutes.index() },
        ],
    },
});

const { can } = usePermission();

const search = ref(props.filters.search);
const customerTypeFilter = ref(props.filters.customer_type ?? '');

const modalOpen = ref(false);
const editingCustomer = ref<CustomerRow | null>(null);

const form = useForm({
    name: '',
    phone: '',
    email: '',
    address: '',
    customer_type: props.customerTypes[0]?.value ?? 'wholesale',
    credit_limit: '',
    is_active: true,
    notes: '',
});

const columns: DataTableColumn[] = [
    { key: 'name', label: 'Customer' },
    { key: 'customer_type_label', label: 'Type' },
    { key: 'phone', label: 'Phone / Email' },
    { key: 'open_bookings_count', label: 'Open Bookings', align: 'right' },
    { key: 'total_sales_amount', label: 'Total Bought', align: 'right' },
    { key: 'outstanding_balance', label: 'Amount Owed', align: 'right' },
    { key: 'is_active', label: 'Status' },
    { key: 'actions', label: 'Actions', align: 'right' },
];

function applyFilters(): void {
    router.get(
        customersRoutes.index.url({
            query: {
                search: search.value || undefined,
                customer_type: customerTypeFilter.value || undefined,
            },
        }),
        {},
        { preserveState: true, replace: true },
    );
}

function clearFilters(): void {
    search.value = '';
    customerTypeFilter.value = '';
    applyFilters();
}

function openCreateModal(): void {
    editingCustomer.value = null;
    form.reset();
    form.clearErrors();
    form.customer_type = props.customerTypes[0]?.value ?? 'wholesale';
    form.is_active = true;
    modalOpen.value = true;
}

function openEditModal(customer: CustomerRow): void {
    editingCustomer.value = customer;
    form.clearErrors();
    form.name = customer.name;
    form.phone = customer.phone ?? '';
    form.email = customer.email ?? '';
    form.address = customer.address ?? '';
    form.customer_type = customer.customer_type;
    form.credit_limit =
        customer.credit_limit !== null ? String(customer.credit_limit) : '';
    form.is_active = customer.is_active;
    form.notes = customer.notes ?? '';
    modalOpen.value = true;
}

function submitCustomer(): void {
    if (editingCustomer.value) {
        form.put(customersRoutes.update.url(editingCustomer.value.id), {
            preserveScroll: true,
            onSuccess: () => {
                modalOpen.value = false;
            },
        });
        return;
    }

    form.post(customersRoutes.store.url(), {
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
        <Head title="Customers" />

        <PageContainer>
            <PageHeader
                title="Customers"
                subtitle="People and businesses who buy eggs or birds from your farms."
            >
                <template #actions>
                    <Button
                        v-if="can('customers.manage')"
                        @click="openCreateModal"
                    >
                        <Plus class="size-4" />
                        Add Customer
                    </Button>
                </template>
            </PageHeader>

            <div class="grid gap-4 sm:grid-cols-3">
                <StatCard
                    label="Total Customers"
                    :value="summary.total_customers"
                    :icon="Contact"
                />
                <StatCard
                    label="Active Customers"
                    :value="summary.active_customers"
                    tone="emerald"
                />
                <StatCard
                    label="Total Owed by Customers"
                    :value="formatMoney(summary.total_owed)"
                    :tone="summary.total_owed > 0 ? 'amber' : 'slate'"
                    :icon="Wallet"
                />
            </div>

            <DataTable
                :columns="columns"
                :paginator="customers"
                empty-title="No customers yet"
                empty-message="Add your wholesale buyers, shops, and regular walk-in customers."
                :empty-icon="Contact"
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
                                placeholder="Search by name, phone, or email..."
                                class="pl-9"
                            />
                        </div>
                        <select
                            v-model="customerTypeFilter"
                            class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                            @change="applyFilters"
                        >
                            <option value="">All Customer Types</option>
                            <option
                                v-for="t in customerTypes"
                                :key="t.value"
                                :value="t.value"
                            >
                                {{ t.label }}
                            </option>
                        </select>
                        <Button type="submit" variant="secondary"
                            >Filter</Button
                        >
                        <Button
                            v-if="search || customerTypeFilter"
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
                    <div class="text-sm">{{ row.phone || '—' }}</div>
                    <div v-if="row.email" class="text-xs text-muted-foreground">
                        {{ row.email }}
                    </div>
                </template>

                <template #cell-total_sales_amount="{ row }">
                    {{ formatMoney(row.total_sales_amount) }}
                </template>

                <template #cell-outstanding_balance="{ row }">
                    <span
                        :class="
                            row.outstanding_balance > 0
                                ? 'font-semibold text-amber-700 dark:text-amber-300'
                                : 'text-muted-foreground'
                        "
                    >
                        {{ formatMoney(row.outstanding_balance) }}
                    </span>
                </template>

                <template #cell-is_active="{ row }">
                    <StatusBadge
                        :status="row.is_active ? 'active' : 'inactive'"
                    />
                </template>

                <template #cell-actions="{ row }">
                    <Button
                        v-if="can('customers.manage')"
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
                            editingCustomer
                                ? 'Edit Customer'
                                : 'Add New Customer'
                        }}
                    </DialogTitle>
                    <DialogDescription>
                        Save customer contact details and credit limit.
                    </DialogDescription>
                </DialogHeader>

                <form class="space-y-4" @submit.prevent="submitCustomer">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="space-y-1.5 sm:col-span-2">
                            <Label for="customer-name">Customer Name</Label>
                            <Input
                                id="customer-name"
                                v-model="form.name"
                                placeholder="e.g. Alhaji Bello Egg Depot"
                                required
                            />
                            <InputError :message="form.errors.name" />
                        </div>

                        <div class="space-y-1.5">
                            <Label for="customer-type">Customer Type</Label>
                            <select
                                id="customer-type"
                                v-model="form.customer_type"
                                class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
                            >
                                <option
                                    v-for="t in customerTypes"
                                    :key="t.value"
                                    :value="t.value"
                                >
                                    {{ t.label }}
                                </option>
                            </select>
                            <InputError :message="form.errors.customer_type" />
                        </div>

                        <div class="space-y-1.5">
                            <Label for="customer-phone">Phone Number</Label>
                            <Input
                                id="customer-phone"
                                v-model="form.phone"
                                placeholder="080..."
                            />
                            <InputError :message="form.errors.phone" />
                        </div>

                        <div class="space-y-1.5">
                            <Label for="customer-email">Email Address</Label>
                            <Input
                                id="customer-email"
                                v-model="form.email"
                                type="email"
                                placeholder="customer@example.com"
                            />
                            <InputError :message="form.errors.email" />
                        </div>

                        <div class="space-y-1.5">
                            <Label for="customer-credit">
                                Credit Limit (₦)
                            </Label>
                            <Input
                                id="customer-credit"
                                v-model="form.credit_limit"
                                type="number"
                                step="0.01"
                                min="0"
                                placeholder="Optional limit"
                            />
                            <InputError :message="form.errors.credit_limit" />
                        </div>

                        <div class="space-y-1.5 sm:col-span-2">
                            <Label for="customer-address">Address / Town</Label>
                            <Input
                                id="customer-address"
                                v-model="form.address"
                                placeholder="Market, town, or delivery address"
                            />
                            <InputError :message="form.errors.address" />
                        </div>

                        <div class="space-y-1.5 sm:col-span-2">
                            <Label for="customer-notes">Notes</Label>
                            <Input
                                id="customer-notes"
                                v-model="form.notes"
                                placeholder="Optional notes about orders or pickup"
                            />
                            <InputError :message="form.errors.notes" />
                        </div>

                        <div
                            v-if="editingCustomer"
                            class="flex items-center gap-2 sm:col-span-2"
                        >
                            <input
                                id="customer-active"
                                v-model="form.is_active"
                                type="checkbox"
                                class="size-4 rounded border-input"
                            />
                            <Label for="customer-active"
                                >Customer is active</Label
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
                                editingCustomer
                                    ? 'Save Changes'
                                    : 'Add Customer'
                            }}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
