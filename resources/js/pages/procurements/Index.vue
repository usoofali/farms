<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import {
    Banknote,
    Plus,
    Search,
    ShoppingBag,
    Trash2,
    Wallet,
} from '@lucide/vue';
import { computed, ref } from 'vue';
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
import procurementsRoutes from '@/routes/procurements';
import type { FarmSummary, PaginatedData } from '@/types';

type ProcurementPaymentItem = {
    id: number;
    payment_date: string;
    amount: number;
    method: string;
    reference: string | null;
};

type ProcurementRow = {
    id: number;
    reference: string;
    purchase_date: string;
    invoice_number: string | null;
    farm_name: string;
    supplier_name: string;
    items_summary: string;
    total_amount: number;
    amount_paid: number;
    balance_due: number;
    payment_status: string;
    payment_status_label: string;
    payments: ProcurementPaymentItem[];
};

type InventoryItemOption = {
    id: number;
    farm_id: number;
    name: string;
    sku: string;
    category: string;
    base_unit: string;
    default_pack_unit: string;
    pack_weight_kg: string | null;
    unit_cost: string;
};

const props = defineProps<{
    procurements: PaginatedData<ProcurementRow>;
    filters: {
        farm_id: number | null;
        payment_status: string | null;
        search: string;
        per_page: number;
    };
    summary: {
        total_purchases: number;
        total_paid: number;
        total_owed: number;
    };
    farms: FarmSummary[];
    suppliers: Array<{ id: number; name: string; category: string }>;
    inventoryItems: InventoryItemOption[];
    paymentMethods: Array<{ value: string; label: string }>;
    paymentStatuses: Array<{ value: string; label: string }>;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Purchases', href: procurementsRoutes.index() },
        ],
    },
});

const { can } = usePermission();

const search = ref(props.filters.search);
const farmFilter = ref(
    props.filters.farm_id !== null ? String(props.filters.farm_id) : '',
);
const paymentStatusFilter = ref(props.filters.payment_status ?? '');

const createModalOpen = ref(false);
const paymentModalOpen = ref(false);
const activeProcurement = ref<ProcurementRow | null>(null);
const today = new Date().toISOString().slice(0, 10);

const createForm = useForm({
    farm_id: props.farms[0]?.id ? String(props.farms[0].id) : '',
    supplier_id: props.suppliers[0]?.id ? String(props.suppliers[0].id) : '',
    purchase_date: today,
    invoice_number: '',
    notes: '',
    amount_paid: '0',
    payment_method: props.paymentMethods[0]?.value ?? 'bank_transfer',
    payment_reference: '',
    items: [
        {
            inventory_item_id: '',
            description: '',
            input_quantity: '1',
            input_unit: 'bag_25kg',
            unit_cost: '0',
        },
    ],
});

const paymentForm = useForm({
    payment_date: today,
    amount: '',
    method: props.paymentMethods[0]?.value ?? 'bank_transfer',
    reference: '',
    notes: '',
});

const columns: DataTableColumn[] = [
    { key: 'purchase_date', label: 'Date' },
    { key: 'reference', label: 'Purchase Ref' },
    { key: 'supplier_name', label: 'Supplier' },
    { key: 'items_summary', label: 'Items Bought' },
    { key: 'total_amount', label: 'Total', align: 'right' },
    { key: 'balance_due', label: 'Owed', align: 'right' },
    { key: 'payment_status', label: 'Payment' },
    { key: 'actions', label: 'Actions', align: 'right' },
];

const farmInventoryItems = computed(() =>
    props.inventoryItems.filter(
        (item) => String(item.farm_id) === createForm.farm_id,
    ),
);

const draftTotal = computed(() =>
    createForm.items.reduce(
        (sum, line) =>
            sum +
            (Number(line.input_quantity) || 0) * (Number(line.unit_cost) || 0),
        0,
    ),
);

function applyFilters(): void {
    router.get(
        procurementsRoutes.index.url({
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

function addLine(): void {
    createForm.items.push({
        inventory_item_id: '',
        description: '',
        input_quantity: '1',
        input_unit: 'bag_25kg',
        unit_cost: '0',
    });
}

function removeLine(idx: number): void {
    if (createForm.items.length > 1) {
        createForm.items.splice(idx, 1);
    }
}

function onSelectInventoryItem(idx: number): void {
    const line = createForm.items[idx];
    const selected = props.inventoryItems.find(
        (item) => String(item.id) === line.inventory_item_id,
    );
    if (!selected) {
        return;
    }

    line.description = selected.name;
    line.input_unit = selected.default_pack_unit || selected.base_unit;
    if (Number(selected.unit_cost) > 0) {
        line.unit_cost = selected.unit_cost;
    }
}

function openCreateModal(): void {
    createForm.reset();
    createForm.clearErrors();
    createForm.farm_id = props.filters.farm_id
        ? String(props.filters.farm_id)
        : props.farms[0]?.id
          ? String(props.farms[0].id)
          : '';
    createForm.supplier_id = props.suppliers[0]?.id
        ? String(props.suppliers[0].id)
        : '';
    createForm.purchase_date = today;
    createForm.payment_method =
        props.paymentMethods[0]?.value ?? 'bank_transfer';
    createModalOpen.value = true;
}

function submitProcurement(): void {
    createForm
        .transform((data) => ({
            ...data,
            items: data.items.map((line) => ({
                ...line,
                inventory_item_id: line.inventory_item_id || null,
            })),
        }))
        .post(procurementsRoutes.store.url(), {
            preserveScroll: true,
            onSuccess: () => {
                createModalOpen.value = false;
            },
        });
}

function openPaymentModal(row: ProcurementRow): void {
    activeProcurement.value = row;
    paymentForm.reset();
    paymentForm.clearErrors();
    paymentForm.payment_date = today;
    paymentForm.amount = String(row.balance_due);
    paymentForm.method = props.paymentMethods[0]?.value ?? 'bank_transfer';
    paymentModalOpen.value = true;
}

function submitPayment(): void {
    if (!activeProcurement.value) {
        return;
    }

    paymentForm.post(
        procurementsRoutes.payments.store.url(activeProcurement.value.id),
        {
            preserveScroll: true,
            onSuccess: () => {
                paymentModalOpen.value = false;
            },
        },
    );
}

function formatMoney(amount: number): string {
    return `₦${amount.toLocaleString('en-NG', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
}
</script>

<template>
    <div>
        <Head title="Supplier Purchases" />

        <PageContainer>
            <PageHeader
                title="Supplier Purchases"
                subtitle="Record feed, drug, and supply bills from suppliers and pay them over time."
            >
                <template #actions>
                    <Button
                        v-if="can('procurements.create')"
                        @click="openCreateModal"
                    >
                        <Plus class="size-4" />
                        New Purchase
                    </Button>
                </template>
            </PageHeader>

            <div class="grid gap-4 sm:grid-cols-3">
                <StatCard
                    label="Total Purchases"
                    :value="formatMoney(summary.total_purchases)"
                    :icon="ShoppingBag"
                />
                <StatCard
                    label="Paid to Suppliers"
                    :value="formatMoney(summary.total_paid)"
                    tone="emerald"
                />
                <StatCard
                    label="Balance We Owe"
                    :value="formatMoney(summary.total_owed)"
                    :tone="summary.total_owed > 0 ? 'amber' : 'slate'"
                    :icon="Wallet"
                />
            </div>

            <DataTable
                :columns="columns"
                :paginator="procurements"
                empty-title="No purchases yet"
                empty-message="Record a feed or medicine purchase from a supplier to update your store."
                :empty-icon="ShoppingBag"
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
                                placeholder="Search purchase ref, supplier, or invoice #..."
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

                <template #cell-reference="{ row }">
                    <div class="font-medium text-foreground">
                        {{ row.reference }}
                    </div>
                    <div class="text-xs text-muted-foreground">
                        {{ row.farm_name }}
                        <span v-if="row.invoice_number">
                            • Bill #{{ row.invoice_number }}
                        </span>
                    </div>
                </template>

                <template #cell-items_summary="{ row }">
                    <div
                        class="max-w-xs truncate text-sm"
                        :title="row.items_summary"
                    >
                        {{ row.items_summary }}
                    </div>
                </template>

                <template #cell-total_amount="{ row }">
                    {{ formatMoney(row.total_amount) }}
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
                    <Button
                        v-if="
                            can('procurements.payment') && row.balance_due > 0
                        "
                        variant="outline"
                        size="sm"
                        @click="openPaymentModal(row)"
                    >
                        <Banknote class="size-4" />
                        Pay Balance
                    </Button>
                </template>
            </DataTable>
        </PageContainer>

        <Dialog v-model:open="createModalOpen">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>Record Supplier Purchase</DialogTitle>
                    <DialogDescription>
                        Linked store items are automatically added into your
                        farm stock.
                    </DialogDescription>
                </DialogHeader>

                <form class="space-y-4" @submit.prevent="submitProcurement">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="space-y-1.5">
                            <Label for="po-farm">Farm Receiving Goods</Label>
                            <select
                                id="po-farm"
                                v-model="createForm.farm_id"
                                class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
                                required
                            >
                                <option
                                    v-for="farm in farms"
                                    :key="farm.id"
                                    :value="String(farm.id)"
                                >
                                    {{ farm.name }}
                                </option>
                            </select>
                            <InputError :message="createForm.errors.farm_id" />
                        </div>

                        <div class="space-y-1.5">
                            <Label for="po-supplier">Supplier</Label>
                            <select
                                id="po-supplier"
                                v-model="createForm.supplier_id"
                                class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
                                required
                            >
                                <option
                                    v-for="sup in suppliers"
                                    :key="sup.id"
                                    :value="String(sup.id)"
                                >
                                    {{ sup.name }}
                                </option>
                            </select>
                            <InputError
                                :message="createForm.errors.supplier_id"
                            />
                        </div>

                        <div class="space-y-1.5">
                            <Label for="po-date">Purchase Date</Label>
                            <Input
                                id="po-date"
                                v-model="createForm.purchase_date"
                                type="date"
                                required
                            />
                            <InputError
                                :message="createForm.errors.purchase_date"
                            />
                        </div>

                        <div class="space-y-1.5">
                            <Label for="po-invoice">
                                Supplier Bill / Receipt # (Optional)
                            </Label>
                            <Input
                                id="po-invoice"
                                v-model="createForm.invoice_number"
                                placeholder="e.g. SUP-4402"
                            />
                        </div>
                    </div>

                    <div class="space-y-3 rounded-lg border border-border p-3">
                        <div class="flex items-center justify-between">
                            <span class="text-sm font-semibold"
                                >Items Bought</span
                            >
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                @click="addLine"
                            >
                                <Plus class="size-3.5" />
                                Add Line
                            </Button>
                        </div>

                        <div
                            v-for="(line, idx) in createForm.items"
                            :key="idx"
                            class="grid gap-2 rounded-md border border-border/70 bg-muted/20 p-2.5 sm:grid-cols-12"
                        >
                            <div class="sm:col-span-5">
                                <Label class="text-xs"
                                    >Store Item (Optional)</Label
                                >
                                <select
                                    v-model="line.inventory_item_id"
                                    class="h-8 w-full rounded-md border border-input bg-background px-2 text-xs"
                                    @change="onSelectInventoryItem(idx)"
                                >
                                    <option value="">
                                        One-off item (not in store)
                                    </option>
                                    <option
                                        v-for="item in farmInventoryItems"
                                        :key="item.id"
                                        :value="String(item.id)"
                                    >
                                        {{ item.name }} ({{ item.sku }})
                                    </option>
                                </select>
                            </div>

                            <div class="sm:col-span-7">
                                <Label class="text-xs">Description</Label>
                                <Input
                                    v-model="line.description"
                                    class="h-8 text-xs"
                                    placeholder="Item name"
                                    required
                                />
                            </div>

                            <div class="sm:col-span-3">
                                <Label class="text-xs">Qty</Label>
                                <Input
                                    v-model="line.input_quantity"
                                    type="number"
                                    step="0.01"
                                    min="0.01"
                                    class="h-8 text-xs"
                                    required
                                />
                            </div>

                            <div class="sm:col-span-4">
                                <Label class="text-xs">Pack / Unit</Label>
                                <select
                                    v-model="line.input_unit"
                                    class="h-8 w-full rounded-md border border-input bg-background px-2 text-xs"
                                >
                                    <option value="bag_25kg">25kg Bag</option>
                                    <option value="bag_50kg">50kg Bag</option>
                                    <option value="kg">Kilogram (kg)</option>
                                    <option value="unit">Unit / Piece</option>
                                    <option value="bottle">
                                        Bottle / Vial
                                    </option>
                                </select>
                            </div>

                            <div class="sm:col-span-4">
                                <Label class="text-xs">Cost Each (₦)</Label>
                                <Input
                                    v-model="line.unit_cost"
                                    type="number"
                                    step="0.01"
                                    min="0"
                                    class="h-8 text-xs"
                                    required
                                />
                            </div>

                            <div
                                class="flex items-end justify-end sm:col-span-1"
                            >
                                <Button
                                    type="button"
                                    size="icon-sm"
                                    variant="ghost"
                                    :disabled="createForm.items.length === 1"
                                    @click="removeLine(idx)"
                                >
                                    <Trash2 class="size-3.5 text-destructive" />
                                </Button>
                            </div>
                        </div>

                        <div
                            class="flex items-center justify-between pt-1 text-sm font-semibold"
                        >
                            <span>Total Bill</span>
                            <span>{{ formatMoney(draftTotal) }}</span>
                        </div>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-3">
                        <div class="space-y-1.5">
                            <Label for="po-paid">Paid Now (₦)</Label>
                            <Input
                                id="po-paid"
                                v-model="createForm.amount_paid"
                                type="number"
                                step="0.01"
                                min="0"
                            />
                        </div>
                        <div class="space-y-1.5">
                            <Label for="po-method">Payment Method</Label>
                            <select
                                id="po-method"
                                v-model="createForm.payment_method"
                                class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
                            >
                                <option
                                    v-for="m in paymentMethods"
                                    :key="m.value"
                                    :value="m.value"
                                >
                                    {{ m.label }}
                                </option>
                            </select>
                        </div>
                        <div class="space-y-1.5">
                            <Label for="po-ref">Transfer / Ref #</Label>
                            <Input
                                id="po-ref"
                                v-model="createForm.payment_reference"
                                placeholder="Optional"
                            />
                        </div>
                    </div>

                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            @click="createModalOpen = false"
                        >
                            Cancel
                        </Button>
                        <Button type="submit" :disabled="createForm.processing">
                            Save Purchase & Update Stock
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="paymentModalOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Record Supplier Payment</DialogTitle>
                    <DialogDescription v-if="activeProcurement">
                        {{ activeProcurement.reference }} — Balance owed:
                        {{ formatMoney(activeProcurement.balance_due) }}
                    </DialogDescription>
                </DialogHeader>

                <form class="space-y-4" @submit.prevent="submitPayment">
                    <div class="space-y-1.5">
                        <Label for="pay-date">Payment Date</Label>
                        <Input
                            id="pay-date"
                            v-model="paymentForm.payment_date"
                            type="date"
                            required
                        />
                    </div>
                    <div class="space-y-1.5">
                        <Label for="pay-amount">Amount Paid (₦)</Label>
                        <Input
                            id="pay-amount"
                            v-model="paymentForm.amount"
                            type="number"
                            step="0.01"
                            min="0.01"
                            required
                        />
                        <InputError :message="paymentForm.errors.amount" />
                    </div>
                    <div class="space-y-1.5">
                        <Label for="pay-method">Payment Method</Label>
                        <select
                            id="pay-method"
                            v-model="paymentForm.method"
                            class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
                        >
                            <option
                                v-for="m in paymentMethods"
                                :key="m.value"
                                :value="m.value"
                            >
                                {{ m.label }}
                            </option>
                        </select>
                    </div>
                    <div class="space-y-1.5">
                        <Label for="pay-ref">Reference / Receipt #</Label>
                        <Input
                            id="pay-ref"
                            v-model="paymentForm.reference"
                            placeholder="Optional bank transfer reference"
                        />
                    </div>

                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            @click="paymentModalOpen = false"
                        >
                            Cancel
                        </Button>
                        <Button
                            type="submit"
                            :disabled="paymentForm.processing"
                        >
                            Save Payment
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
