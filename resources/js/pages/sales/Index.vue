<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Eye, FileText, Plus, Receipt, Search, Wallet } from '@lucide/vue';
import { ref } from 'vue';
import DataTable, {
    type DataTableColumn,
} from '@/components/pfims/DataTable.vue';
import PageContainer from '@/components/pfims/PageContainer.vue';
import PageHeader from '@/components/pfims/PageHeader.vue';
import StatCard from '@/components/pfims/StatCard.vue';
import StatusBadge from '@/components/pfims/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { usePermission } from '@/composables/usePermission';
import { dashboard } from '@/routes';
import salesRoutes from '@/routes/sales';
import type { FarmSummary, PaginatedData } from '@/types';

type SaleRow = {
    id: number;
    invoice_number: string;
    sale_date: string;
    farm_name: string;
    customer_name: string;
    booking_reference: string | null;
    total_amount: number;
    amount_paid: number;
    balance_due: number;
    payment_status: string;
    payment_status_label: string;
    status: string;
    status_label: string;
    reservation_override: boolean;
};

const props = defineProps<{
    sales: PaginatedData<SaleRow>;
    filters: {
        farm_id: number | null;
        payment_status: string | null;
        search: string;
        per_page: number;
    };
    summary: {
        total_sales: number;
        total_collected: number;
        total_owed: number;
        unpaid_count: number;
    };
    farms: FarmSummary[];
    paymentStatuses: Array<{ value: string; label: string }>;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Sales & Invoices', href: salesRoutes.index() },
        ],
    },
});

const { can } = usePermission();

const search = ref(props.filters.search);
const farmFilter = ref(
    props.filters.farm_id !== null ? String(props.filters.farm_id) : '',
);
const paymentStatusFilter = ref(props.filters.payment_status ?? '');

const columns: DataTableColumn[] = [
    { key: 'sale_date', label: 'Date' },
    { key: 'invoice_number', label: 'Invoice #' },
    { key: 'customer_name', label: 'Customer' },
    { key: 'total_amount', label: 'Total Bill', align: 'right' },
    { key: 'amount_paid', label: 'Paid', align: 'right' },
    { key: 'balance_due', label: 'Owed', align: 'right' },
    { key: 'payment_status', label: 'Payment' },
    { key: 'actions', label: 'Actions', align: 'right' },
];

function applyFilters(): void {
    router.get(
        salesRoutes.index.url({
            query: {
                search: search.value || undefined,
                farm_id: farmFilter.value || undefined,
                payment_status: paymentStatusFilter.value || undefined,
            },
        }),
        {},
        { preserveState: true, replace: true },
    );
}

function clearFilters(): void {
    search.value = '';
    farmFilter.value = '';
    paymentStatusFilter.value = '';
    applyFilters();
}

function formatMoney(amount: number): string {
    return `₦${amount.toLocaleString('en-NG', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
}
</script>

<template>
    <div>
        <Head title="Sales & Invoices" />

        <PageContainer>
            <PageHeader
                title="Sales & Invoices"
                subtitle="Sell eggs, spent layers, or manure, collect payments, and print invoices."
            >
                <template #actions>
                    <Button v-if="can('sales.create')" as-child>
                        <Link :href="salesRoutes.create()">
                            <Plus class="size-4" />
                            New Sale
                        </Link>
                    </Button>
                </template>
            </PageHeader>

            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <StatCard
                    label="Total Sales"
                    :value="formatMoney(summary.total_sales)"
                    :icon="Receipt"
                />
                <StatCard
                    label="Money Collected"
                    :value="formatMoney(summary.total_collected)"
                    tone="emerald"
                />
                <StatCard
                    label="Owed by Customers"
                    :value="formatMoney(summary.total_owed)"
                    :tone="summary.total_owed > 0 ? 'amber' : 'slate'"
                    :icon="Wallet"
                />
                <StatCard
                    label="Open Unpaid Invoices"
                    :value="summary.unpaid_count"
                />
            </div>

            <DataTable
                :columns="columns"
                :paginator="sales"
                empty-title="No sales yet"
                empty-message="Record your first egg or bird sale to create an invoice."
                :empty-icon="Receipt"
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
                                placeholder="Search invoice number or customer name..."
                                class="pl-9"
                            />
                        </div>
                        <select
                            v-model="farmFilter"
                            class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                            @change="applyFilters"
                        >
                            <option value="">All Farms</option>
                            <option
                                v-for="farm in farms"
                                :key="farm.id"
                                :value="String(farm.id)"
                            >
                                {{ farm.name }}
                            </option>
                        </select>
                        <select
                            v-model="paymentStatusFilter"
                            class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                            @change="applyFilters"
                        >
                            <option value="">All Payment Status</option>
                            <option
                                v-for="st in paymentStatuses"
                                :key="st.value"
                                :value="st.value"
                            >
                                {{ st.label }}
                            </option>
                        </select>
                        <Button type="submit" variant="secondary"
                            >Filter</Button
                        >
                        <Button
                            v-if="search || farmFilter || paymentStatusFilter"
                            type="button"
                            variant="ghost"
                            @click="clearFilters"
                        >
                            Clear
                        </Button>
                    </form>
                </template>

                <template #cell-invoice_number="{ row }">
                    <Link
                        :href="salesRoutes.show(row.id)"
                        class="font-semibold text-primary hover:underline"
                    >
                        {{ row.invoice_number }}
                    </Link>
                    <div class="text-xs text-muted-foreground">
                        {{ row.farm_name }}
                        <span v-if="row.booking_reference">
                            • {{ row.booking_reference }}
                        </span>
                    </div>
                </template>

                <template #cell-total_amount="{ row }">
                    {{ formatMoney(row.total_amount) }}
                </template>

                <template #cell-amount_paid="{ row }">
                    {{ formatMoney(row.amount_paid) }}
                </template>

                <template #cell-balance_due="{ row }">
                    <span
                        :class="
                            row.balance_due > 0
                                ? 'font-semibold text-amber-700 dark:text-amber-300'
                                : 'text-muted-foreground'
                        "
                    >
                        {{ formatMoney(row.balance_due) }}
                    </span>
                </template>

                <template #cell-payment_status="{ row }">
                    <StatusBadge
                        :status="row.payment_status"
                        :label="row.payment_status_label"
                    />
                </template>

                <template #cell-actions="{ row }">
                    <div class="flex justify-end gap-2">
                        <Button variant="ghost" size="sm" as-child>
                            <Link :href="salesRoutes.show(row.id)">
                                <Eye class="size-4" />
                                View
                            </Link>
                        </Button>
                        <Button variant="outline" size="sm" as-child>
                            <a
                                :href="salesRoutes.pdf.url(row.id)"
                                target="_blank"
                                rel="noopener"
                            >
                                <FileText class="size-4" />
                                PDF
                            </a>
                        </Button>
                    </div>
                </template>
            </DataTable>
        </PageContainer>
    </div>
</template>
