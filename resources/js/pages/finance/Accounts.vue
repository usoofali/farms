<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { ArrowRightLeft, Landmark, Plus, Wallet } from '@lucide/vue';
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
import financeRoutes from '@/routes/finance';
import type { FarmSummary, PaginatedData } from '@/types';

type AccountRow = {
    id: number;
    farm_id: number | null;
    farm_name: string;
    name: string;
    code: string;
    type: string;
    type_label: string;
    bank_name: string | null;
    account_number: string | null;
    current_balance: number;
    is_active: boolean;
};

type TxRow = {
    id: number;
    reference: string;
    transaction_date: string;
    account_name: string;
    farm_name: string;
    type: string;
    type_label: string;
    is_credit: boolean;
    amount: number;
    balance_after: number;
    category: string;
    description: string;
    recorded_by: string;
};

const props = defineProps<{
    accounts: AccountRow[];
    transactions: PaginatedData<TxRow>;
    filters: {
        financial_account_id: number | null;
        per_page: number;
    };
    summary: {
        total_cash_and_bank: number;
        customer_receivables: number;
        supplier_payables: number;
    };
    farms: FarmSummary[];
    accountTypes: Array<{ value: string; label: string }>;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Cash & Bank', href: financeRoutes.accounts.index() },
        ],
    },
});

const { can } = usePermission();
const today = new Date().toISOString().slice(0, 10);

const accountFilter = ref(
    props.filters.financial_account_id !== null
        ? String(props.filters.financial_account_id)
        : '',
);

const accountModalOpen = ref(false);
const txModalOpen = ref(false);
const transferModalOpen = ref(false);

const accountForm = useForm({
    farm_id: '',
    name: '',
    code: '',
    type: props.accountTypes[0]?.value ?? 'cash',
    bank_name: '',
    account_number: '',
    opening_balance: '0',
    notes: '',
});

const txForm = useForm({
    financial_account_id: props.accounts[0]?.id
        ? String(props.accounts[0].id)
        : '',
    farm_id: '',
    transaction_date: today,
    type: 'inflow',
    amount: '',
    category: 'egg_sales_deposit',
    description: '',
});

const transferForm = useForm({
    from_account_id: props.accounts[0]?.id ? String(props.accounts[0].id) : '',
    to_account_id: props.accounts[1]?.id
        ? String(props.accounts[1].id)
        : props.accounts[0]?.id
          ? String(props.accounts[0].id)
          : '',
    transaction_date: today,
    amount: '',
    description: '',
});

const columns: DataTableColumn[] = [
    { key: 'transaction_date', label: 'Date' },
    { key: 'reference', label: 'Ref' },
    { key: 'account_name', label: 'Account' },
    { key: 'type', label: 'Type' },
    { key: 'description', label: 'Details' },
    { key: 'amount', label: 'Amount', align: 'right' },
    { key: 'balance_after', label: 'Balance After', align: 'right' },
];

function applyFilter(): void {
    router.get(
        financeRoutes.accounts.index.url({
            query: {
                financial_account_id: accountFilter.value || undefined,
            },
        }),
        {},
        { preserveState: true, replace: true },
    );
}

function submitAccount(): void {
    accountForm
        .transform((data) => ({
            ...data,
            farm_id: data.farm_id || null,
        }))
        .post(financeRoutes.accounts.store.url(), {
            preserveScroll: true,
            onSuccess: () => {
                accountModalOpen.value = false;
                accountForm.reset();
            },
        });
}

function submitTransaction(): void {
    txForm
        .transform((data) => ({
            ...data,
            farm_id: data.farm_id || null,
        }))
        .post(financeRoutes.accounts.transactions.store.url(), {
            preserveScroll: true,
            onSuccess: () => {
                txModalOpen.value = false;
                txForm.reset();
                txForm.transaction_date = today;
                txForm.type = 'inflow';
            },
        });
}

function submitTransfer(): void {
    transferForm.post(financeRoutes.accounts.transfers.store.url(), {
        preserveScroll: true,
        onSuccess: () => {
            transferModalOpen.value = false;
            transferForm.reset();
            transferForm.transaction_date = today;
        },
    });
}

function formatMoney(amount: number): string {
    return `₦${amount.toLocaleString('en-NG', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
}
</script>

<template>
    <div>
        <Head title="Cash & Bank Accounts" />

        <PageContainer>
            <PageHeader
                title="Cash Boxes & Bank Accounts"
                subtitle="Track cash on hand at each farm, company bank balances, and cash-to-bank deposits."
            >
                <template #actions>
                    <Button
                        v-if="can('accounts.manage')"
                        variant="outline"
                        @click="accountModalOpen = true"
                    >
                        <Plus class="size-4" />
                        Add Account
                    </Button>
                    <Button
                        v-if="can('accounts.transact') && accounts.length >= 2"
                        variant="outline"
                        @click="transferModalOpen = true"
                    >
                        <ArrowRightLeft class="size-4" />
                        Move Cash to Bank
                    </Button>
                    <Button
                        v-if="can('accounts.transact') && accounts.length > 0"
                        @click="txModalOpen = true"
                    >
                        <Wallet class="size-4" />
                        Record Money In / Out
                    </Button>
                </template>
            </PageHeader>

            <div class="grid gap-4 sm:grid-cols-3">
                <StatCard
                    label="Total Cash & Bank Balance"
                    :value="formatMoney(summary.total_cash_and_bank)"
                    :icon="Landmark"
                    tone="emerald"
                />
                <StatCard
                    label="Customers Owe Us"
                    :value="formatMoney(summary.customer_receivables)"
                    :tone="summary.customer_receivables > 0 ? 'amber' : 'slate'"
                />
                <StatCard
                    label="We Owe Suppliers"
                    :value="formatMoney(summary.supplier_payables)"
                    :tone="summary.supplier_payables > 0 ? 'rose' : 'slate'"
                />
            </div>

            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <div
                    v-for="acc in accounts"
                    :key="acc.id"
                    class="space-y-2 rounded-xl border border-border bg-card p-5 shadow-xs"
                >
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <div class="font-semibold text-foreground">
                                {{ acc.name }}
                            </div>
                            <div class="text-xs text-muted-foreground">
                                {{ acc.code }} • {{ acc.type_label }} •
                                {{ acc.farm_name }}
                            </div>
                        </div>
                        <StatusBadge
                            :status="acc.is_active ? 'active' : 'inactive'"
                        />
                    </div>
                    <div class="text-2xl font-bold text-foreground">
                        {{ formatMoney(acc.current_balance) }}
                    </div>
                    <div
                        v-if="acc.bank_name || acc.account_number"
                        class="text-xs text-muted-foreground"
                    >
                        {{ acc.bank_name }} {{ acc.account_number }}
                    </div>
                </div>
            </div>

            <DataTable
                :columns="columns"
                :paginator="transactions"
                empty-title="No account movements yet"
                empty-message="Record money in, money out, or a cash-to-bank deposit to see your ledger."
                :empty-icon="Landmark"
            >
                <template #filters>
                    <div class="flex items-center gap-3">
                        <select
                            v-model="accountFilter"
                            class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                            @change="applyFilter"
                        >
                            <option value="">All Accounts</option>
                            <option
                                v-for="acc in accounts"
                                :key="acc.id"
                                :value="String(acc.id)"
                            >
                                {{ acc.name }}
                            </option>
                        </select>
                    </div>
                </template>

                <template #cell-type="{ row }">
                    <StatusBadge :status="row.type" :label="row.type_label" />
                </template>

                <template #cell-description="{ row }">
                    <div class="max-w-[240px]">
                        <div
                            class="truncate font-medium"
                            :title="row.description"
                        >
                            {{ row.description }}
                        </div>
                        <div class="truncate text-xs text-muted-foreground">
                            By {{ row.recorded_by }}
                        </div>
                    </div>
                </template>

                <template #cell-amount="{ row }">
                    <span
                        class="font-semibold"
                        :class="
                            row.is_credit
                                ? 'text-emerald-700 dark:text-emerald-300'
                                : 'text-rose-700 dark:text-rose-300'
                        "
                    >
                        {{ row.is_credit ? '+' : '-'
                        }}{{ formatMoney(row.amount) }}
                    </span>
                </template>

                <template #cell-balance_after="{ row }">
                    {{ formatMoney(row.balance_after) }}
                </template>
            </DataTable>
        </PageContainer>

        <Dialog v-model:open="accountModalOpen">
            <DialogContent class="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>Add Cash or Bank Account</DialogTitle>
                    <DialogDescription>
                        Create a new farm cash box, POS, or company bank
                        account.
                    </DialogDescription>
                </DialogHeader>
                <form class="space-y-4" @submit.prevent="submitAccount">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="space-y-1.5">
                            <Label for="acc-name">Account Name</Label>
                            <Input
                                id="acc-name"
                                v-model="accountForm.name"
                                placeholder="e.g. Gusau POS Account"
                                required
                            />
                            <InputError :message="accountForm.errors.name" />
                        </div>
                        <div class="space-y-1.5">
                            <Label for="acc-code">Short Code</Label>
                            <Input
                                id="acc-code"
                                v-model="accountForm.code"
                                placeholder="e.g. POS-GUS"
                                required
                            />
                            <InputError :message="accountForm.errors.code" />
                        </div>
                        <div class="space-y-1.5">
                            <Label for="acc-type">Account Type</Label>
                            <select
                                id="acc-type"
                                v-model="accountForm.type"
                                class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
                            >
                                <option
                                    v-for="t in accountTypes"
                                    :key="t.value"
                                    :value="t.value"
                                >
                                    {{ t.label }}
                                </option>
                            </select>
                        </div>
                        <div class="space-y-1.5">
                            <Label for="acc-farm">Farm (Optional)</Label>
                            <select
                                id="acc-farm"
                                v-model="accountForm.farm_id"
                                class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
                            >
                                <option value="">Company Wide</option>
                                <option
                                    v-for="f in farms"
                                    :key="f.id"
                                    :value="String(f.id)"
                                >
                                    {{ f.name }}
                                </option>
                            </select>
                        </div>
                        <div class="space-y-1.5">
                            <Label for="acc-bank">Bank Name (Optional)</Label>
                            <Input
                                id="acc-bank"
                                v-model="accountForm.bank_name"
                            />
                        </div>
                        <div class="space-y-1.5">
                            <Label for="acc-open">Starting Balance (₦)</Label>
                            <Input
                                id="acc-open"
                                v-model="accountForm.opening_balance"
                                type="number"
                                step="0.01"
                                min="0"
                            />
                        </div>
                    </div>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            @click="accountModalOpen = false"
                            >Cancel</Button
                        >
                        <Button type="submit" :disabled="accountForm.processing"
                            >Save Account</Button
                        >
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="txModalOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Record Money In / Out</DialogTitle>
                    <DialogDescription>
                        Update cash box or bank balance directly.
                    </DialogDescription>
                </DialogHeader>
                <form class="space-y-4" @submit.prevent="submitTransaction">
                    <div class="space-y-1.5">
                        <Label for="tx-acc">Account</Label>
                        <select
                            id="tx-acc"
                            v-model="txForm.financial_account_id"
                            class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
                            required
                        >
                            <option
                                v-for="acc in accounts"
                                :key="acc.id"
                                :value="String(acc.id)"
                            >
                                {{ acc.name }} ({{
                                    formatMoney(acc.current_balance)
                                }})
                            </option>
                        </select>
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="space-y-1.5">
                            <Label for="tx-type">Direction</Label>
                            <select
                                id="tx-type"
                                v-model="txForm.type"
                                class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
                            >
                                <option value="inflow">Money In</option>
                                <option value="outflow">Money Out</option>
                            </select>
                        </div>
                        <div class="space-y-1.5">
                            <Label for="tx-date">Date</Label>
                            <Input
                                id="tx-date"
                                v-model="txForm.transaction_date"
                                type="date"
                                required
                            />
                        </div>
                    </div>
                    <div class="space-y-1.5">
                        <Label for="tx-amt">Amount (₦)</Label>
                        <Input
                            id="tx-amt"
                            v-model="txForm.amount"
                            type="number"
                            step="0.01"
                            min="0.01"
                            required
                        />
                        <InputError :message="txForm.errors.amount" />
                    </div>
                    <div class="space-y-1.5">
                        <Label for="tx-desc">Reason / Details</Label>
                        <Input
                            id="tx-desc"
                            v-model="txForm.description"
                            placeholder="e.g. Afternoon egg cash deposit"
                            required
                        />
                    </div>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            @click="txModalOpen = false"
                            >Cancel</Button
                        >
                        <Button type="submit" :disabled="txForm.processing"
                            >Save Entry</Button
                        >
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="transferModalOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Move Money Between Accounts</DialogTitle>
                    <DialogDescription>
                        For example, deposit farm cash into the company bank
                        account.
                    </DialogDescription>
                </DialogHeader>
                <form class="space-y-4" @submit.prevent="submitTransfer">
                    <div class="space-y-1.5">
                        <Label for="trf-from">From Account</Label>
                        <select
                            id="trf-from"
                            v-model="transferForm.from_account_id"
                            class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
                            required
                        >
                            <option
                                v-for="acc in accounts"
                                :key="acc.id"
                                :value="String(acc.id)"
                            >
                                {{ acc.name }} ({{
                                    formatMoney(acc.current_balance)
                                }})
                            </option>
                        </select>
                    </div>
                    <div class="space-y-1.5">
                        <Label for="trf-to">To Account</Label>
                        <select
                            id="trf-to"
                            v-model="transferForm.to_account_id"
                            class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
                            required
                        >
                            <option
                                v-for="acc in accounts"
                                :key="acc.id"
                                :value="String(acc.id)"
                            >
                                {{ acc.name }}
                            </option>
                        </select>
                        <InputError
                            :message="transferForm.errors.to_account_id"
                        />
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="space-y-1.5">
                            <Label for="trf-date">Date</Label>
                            <Input
                                id="trf-date"
                                v-model="transferForm.transaction_date"
                                type="date"
                                required
                            />
                        </div>
                        <div class="space-y-1.5">
                            <Label for="trf-amt">Amount (₦)</Label>
                            <Input
                                id="trf-amt"
                                v-model="transferForm.amount"
                                type="number"
                                step="0.01"
                                min="0.01"
                                required
                            />
                            <InputError :message="transferForm.errors.amount" />
                        </div>
                    </div>
                    <div class="space-y-1.5">
                        <Label for="trf-desc">Notes (Optional)</Label>
                        <Input
                            id="trf-desc"
                            v-model="transferForm.description"
                            placeholder="Bank deposit slip #..."
                        />
                    </div>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            @click="transferModalOpen = false"
                            >Cancel</Button
                        >
                        <Button
                            type="submit"
                            :disabled="transferForm.processing"
                            >Move Money</Button
                        >
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
