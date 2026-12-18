<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { Calendar, Plus, Search, Trash2, Wallet } from '@lucide/vue';
import { ref } from 'vue';
import InputError from '@/components/InputError.vue';
import ConfirmModal from '@/components/pfims/ConfirmModal.vue';
import DataTable, {
    type DataTableColumn,
} from '@/components/pfims/DataTable.vue';
import PageContainer from '@/components/pfims/PageContainer.vue';
import PageHeader from '@/components/pfims/PageHeader.vue';
import StatCard from '@/components/pfims/StatCard.vue';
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
import { useConfirm } from '@/composables/useConfirm';
import { usePermission } from '@/composables/usePermission';
import { dashboard } from '@/routes';
import expensesRoutes from '@/routes/expenses';
import type { FarmSummary, PaginatedData } from '@/types';

type ExpenseRow = {
    id: number;
    reference: string;
    expense_date: string;
    farm_name: string;
    category_name: string;
    batch_code: string | null;
    description: string;
    vendor_name: string | null;
    amount: number;
    payment_method: string;
    recorded_by: string;
};

const props = defineProps<{
    expenses: PaginatedData<ExpenseRow>;
    filters: {
        farm_id: number | null;
        expense_category_id: number | null;
        search: string;
        per_page: number;
    };
    summary: {
        total_this_month: number;
        total_all_time: number;
    };
    farms: FarmSummary[];
    categories: Array<{ id: number; name: string }>;
    batches: Array<{ id: number; batch_code: string; current_farm_id: number }>;
    paymentMethods: Array<{ value: string; label: string }>;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Expenses', href: expensesRoutes.index() },
        ],
    },
});

const { can } = usePermission();
const {
    state: confirmState,
    confirm,
    submit: handleConfirm,
    close: handleCancel,
} = useConfirm();

const search = ref(props.filters.search);
const farmFilter = ref(
    props.filters.farm_id !== null ? String(props.filters.farm_id) : '',
);
const categoryFilter = ref(
    props.filters.expense_category_id !== null
        ? String(props.filters.expense_category_id)
        : '',
);

const modalOpen = ref(false);
const today = new Date().toISOString().slice(0, 10);

const form = useForm({
    farm_id: props.farms[0]?.id ? String(props.farms[0].id) : '',
    expense_category_id: props.categories[0]?.id
        ? String(props.categories[0].id)
        : '',
    poultry_batch_id: '',
    expense_date: today,
    description: '',
    amount: '',
    payment_method: props.paymentMethods[0]?.value ?? 'cash',
    vendor_name: '',
});

const columns: DataTableColumn[] = [
    { key: 'expense_date', label: 'Date' },
    { key: 'reference', label: 'Ref' },
    { key: 'farm_name', label: 'Farm' },
    { key: 'category_name', label: 'Type' },
    { key: 'description', label: 'Details' },
    { key: 'amount', label: 'Amount', align: 'right' },
    { key: 'actions', label: 'Actions', align: 'right' },
];

function applyFilters(): void {
    router.get(
        expensesRoutes.index.url({
            query: {
                search: search.value || undefined,
                farm_id: farmFilter.value || undefined,
                expense_category_id: categoryFilter.value || undefined,
            },
        }),
        {},
        { preserveState: true, replace: true },
    );
}

function clearFilters(): void {
    search.value = '';
    farmFilter.value = '';
    categoryFilter.value = '';
    applyFilters();
}

function openCreateModal(): void {
    form.reset();
    form.clearErrors();
    form.farm_id = props.filters.farm_id
        ? String(props.filters.farm_id)
        : props.farms[0]?.id
          ? String(props.farms[0].id)
          : '';
    form.expense_category_id = props.categories[0]?.id
        ? String(props.categories[0].id)
        : '';
    form.expense_date = today;
    form.payment_method = props.paymentMethods[0]?.value ?? 'cash';
    modalOpen.value = true;
}

function submitExpense(): void {
    form.transform((data) => ({
        ...data,
        poultry_batch_id: data.poultry_batch_id || null,
    })).post(expensesRoutes.store.url(), {
        preserveScroll: true,
        onSuccess: () => {
            modalOpen.value = false;
        },
    });
}

function askDeleteExpense(row: ExpenseRow): void {
    confirm({
        title: 'Remove Expense Record',
        message: `Remove ${row.reference} (${row.description} — ${formatMoney(row.amount)})?`,
        confirmLabel: 'Yes, Remove',
        variant: 'danger',
        onConfirm: () => {
            router.delete(expensesRoutes.destroy.url(row.id), {
                preserveScroll: true,
            });
        },
    });
}

function formatMoney(amount: number): string {
    return `₦${amount.toLocaleString('en-NG', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
}
</script>

<template>
    <div>
        <Head title="Farm Expenses" />

        <PageContainer>
            <PageHeader
                title="Farm Costs & Expenses"
                subtitle="Record daily running costs like fuel, power, repairs, transport, and salaries."
            >
                <template #actions>
                    <Button
                        v-if="can('expenses.create')"
                        @click="openCreateModal"
                    >
                        <Plus class="size-4" />
                        Add Expense
                    </Button>
                </template>
            </PageHeader>

            <div class="grid gap-4 sm:grid-cols-2">
                <StatCard
                    label="Spent This Month"
                    :value="formatMoney(summary.total_this_month)"
                    :icon="Calendar"
                    tone="amber"
                />
                <StatCard
                    label="Total Recorded Expenses"
                    :value="formatMoney(summary.total_all_time)"
                    :icon="Wallet"
                />
            </div>

            <DataTable
                :columns="columns"
                :paginator="expenses"
                empty-title="No expenses recorded"
                empty-message="Record fuel, power, salaries, transport, or repair bills here."
                :empty-icon="Wallet"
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
                                placeholder="Search description, ref, or vendor..."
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
                            v-model="categoryFilter"
                            class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                            @change="applyFilters"
                        >
                            <option value="">All Expense Types</option>
                            <option
                                v-for="cat in categories"
                                :key="cat.id"
                                :value="String(cat.id)"
                            >
                                {{ cat.name }}
                            </option>
                        </select>
                        <Button type="submit" variant="secondary"
                            >Filter</Button
                        >
                        <Button
                            v-if="search || farmFilter || categoryFilter"
                            type="button"
                            variant="ghost"
                            @click="clearFilters"
                        >
                            Clear
                        </Button>
                    </form>
                </template>

                <template #cell-description="{ row }">
                    <div class="max-w-[240px]">
                        <div
                            class="truncate font-medium text-foreground"
                            :title="row.description"
                        >
                            {{ row.description }}
                        </div>
                        <div class="truncate text-xs text-muted-foreground">
                            {{ row.payment_method }}
                            <span v-if="row.vendor_name">
                                • Paid to {{ row.vendor_name }}
                            </span>
                            <span v-if="row.batch_code">
                                • Flock {{ row.batch_code }}
                            </span>
                        </div>
                    </div>
                </template>

                <template #cell-amount="{ row }">
                    <span class="font-semibold text-foreground">
                        {{ formatMoney(row.amount) }}
                    </span>
                </template>

                <template #cell-actions="{ row }">
                    <Button
                        v-if="can('expenses.delete')"
                        variant="ghost"
                        size="sm"
                        class="text-destructive hover:text-destructive"
                        @click="askDeleteExpense(row)"
                    >
                        <Trash2 class="size-4" />
                        Remove
                    </Button>
                </template>
            </DataTable>
        </PageContainer>

        <Dialog v-model:open="modalOpen">
            <DialogContent class="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>Record Farm Expense</DialogTitle>
                    <DialogDescription>
                        Write down money spent on running the farm.
                    </DialogDescription>
                </DialogHeader>

                <form class="space-y-4" @submit.prevent="submitExpense">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="space-y-1.5">
                            <Label for="exp-farm">Farm</Label>
                            <select
                                id="exp-farm"
                                v-model="form.farm_id"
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
                            <InputError :message="form.errors.farm_id" />
                        </div>

                        <div class="space-y-1.5">
                            <Label for="exp-date">Date</Label>
                            <Input
                                id="exp-date"
                                v-model="form.expense_date"
                                type="date"
                                required
                            />
                            <InputError :message="form.errors.expense_date" />
                        </div>

                        <div class="space-y-1.5">
                            <Label for="exp-cat">Expense Type</Label>
                            <select
                                id="exp-cat"
                                v-model="form.expense_category_id"
                                class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
                                required
                            >
                                <option
                                    v-for="cat in categories"
                                    :key="cat.id"
                                    :value="String(cat.id)"
                                >
                                    {{ cat.name }}
                                </option>
                            </select>
                            <InputError
                                :message="form.errors.expense_category_id"
                            />
                        </div>

                        <div class="space-y-1.5">
                            <Label for="exp-batch">
                                Flock / Batch (Optional)
                            </Label>
                            <select
                                id="exp-batch"
                                v-model="form.poultry_batch_id"
                                class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
                            >
                                <option value="">General Farm Expense</option>
                                <option
                                    v-for="batch in batches"
                                    :key="batch.id"
                                    :value="String(batch.id)"
                                >
                                    {{ batch.batch_code }}
                                </option>
                            </select>
                            <InputError
                                :message="form.errors.poultry_batch_id"
                            />
                        </div>

                        <div class="space-y-1.5 sm:col-span-2">
                            <Label for="exp-desc">What was paid for?</Label>
                            <Input
                                id="exp-desc"
                                v-model="form.description"
                                placeholder="e.g. Diesel for generator, 50 litres"
                                required
                            />
                            <InputError :message="form.errors.description" />
                        </div>

                        <div class="space-y-1.5">
                            <Label for="exp-amount">Amount (₦)</Label>
                            <Input
                                id="exp-amount"
                                v-model="form.amount"
                                type="number"
                                step="0.01"
                                min="0.01"
                                placeholder="0.00"
                                required
                            />
                            <InputError :message="form.errors.amount" />
                        </div>

                        <div class="space-y-1.5">
                            <Label for="exp-method">How Paid</Label>
                            <select
                                id="exp-method"
                                v-model="form.payment_method"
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
                            <InputError :message="form.errors.payment_method" />
                        </div>

                        <div class="space-y-1.5 sm:col-span-2">
                            <Label for="exp-vendor">
                                Paid To / Vendor (Optional)
                            </Label>
                            <Input
                                id="exp-vendor"
                                v-model="form.vendor_name"
                                placeholder="Person or shop paid"
                            />
                            <InputError :message="form.errors.vendor_name" />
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
                            Save Expense
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <ConfirmModal
            :open="confirmState.open"
            :title="confirmState.title"
            :message="confirmState.message"
            :confirm-label="confirmState.confirmLabel"
            :variant="confirmState.variant"
            :loading="confirmState.loading"
            @update:open="(v) => !v && handleCancel()"
            @confirm="handleConfirm"
            @cancel="handleCancel"
        />
    </div>
</template>
