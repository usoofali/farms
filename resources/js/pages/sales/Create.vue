<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import {
    AlertTriangle,
    ArrowLeft,
    Plus,
    ShieldAlert,
    Trash2,
} from '@lucide/vue';
import { computed } from 'vue';
import InputError from '@/components/InputError.vue';
import PageContainer from '@/components/pfims/PageContainer.vue';
import PageHeader from '@/components/pfims/PageHeader.vue';
import SectionCard from '@/components/pfims/SectionCard.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { dashboard } from '@/routes';
import salesRoutes from '@/routes/sales';
import type { FarmSummary } from '@/types';

type GradeOption = {
    id: number;
    name: string;
    eggs_per_crate: number;
    is_saleable: boolean;
    default_crate_price: string;
    default_piece_price: string;
};

type StockMatrixEntry = {
    eggs: number;
    crates: number;
    reserved_crates: number;
    free_crates: number;
};

type CustomerOption = {
    id: number;
    name: string;
    phone: string | null;
    credit_limit: number | null;
    outstanding_balance: number;
};

const props = defineProps<{
    farms: FarmSummary[];
    defaultFarmId: number | null;
    customers: CustomerOption[];
    grades: GradeOption[];
    stockMatrix: Record<string, StockMatrixEntry>;
    batches: Array<{
        id: number;
        batch_code: string;
        current_farm_id: number;
        bird_type: string;
    }>;
    canOverrideReservation: boolean;
    productTypes: Array<{ value: string; label: string }>;
    paymentMethods: Array<{ value: string; label: string }>;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Sales & Invoices', href: salesRoutes.index() },
            { title: 'New Sale', href: salesRoutes.create() },
        ],
    },
});

const today = new Date().toISOString().slice(0, 10);
const defaultGrade = props.grades[0];

function eggLineDescription(gradeName: string, unit: string): string {
    const base = gradeName.toLowerCase().includes('egg')
        ? gradeName
        : `${gradeName} Eggs`;

    return unit === 'piece' ? `${base} (Pieces)` : `${base} (Crate)`;
}

const form = useForm({
    farm_id: props.defaultFarmId
        ? String(props.defaultFarmId)
        : props.farms[0]?.id
          ? String(props.farms[0].id)
          : '',
    customer_id: props.customers[0]?.id ? String(props.customers[0].id) : '',
    sale_date: today,
    discount_amount: '0',
    notes: '',
    reservation_override: false,
    reservation_override_reason: '',
    amount_paid: '0',
    payment_method: props.paymentMethods[0]?.value ?? 'cash',
    payment_reference: '',
    items: [
        {
            product_type: 'eggs',
            egg_grade_id: defaultGrade ? String(defaultGrade.id) : '',
            poultry_batch_id: '',
            description: defaultGrade
                ? eggLineDescription(defaultGrade.name, 'crate')
                : 'Eggs',
            unit: 'crate',
            quantity: '1',
            unit_price: defaultGrade ? defaultGrade.default_crate_price : '0',
        },
    ],
});

const subtotal = computed(() =>
    form.items.reduce(
        (sum, line) =>
            sum + (Number(line.quantity) || 0) * (Number(line.unit_price) || 0),
        0,
    ),
);

const totalAmount = computed(() =>
    Math.max(0, subtotal.value - (Number(form.discount_amount) || 0)),
);

const balanceAfterSale = computed(() =>
    Math.max(0, totalAmount.value - (Number(form.amount_paid) || 0)),
);

const selectedCustomer = computed(() =>
    props.customers.find((c) => String(c.id) === form.customer_id),
);

const exceedsCreditLimit = computed(() => {
    if (
        !selectedCustomer.value ||
        selectedCustomer.value.credit_limit === null
    ) {
        return false;
    }

    return (
        selectedCustomer.value.outstanding_balance + balanceAfterSale.value >
        selectedCustomer.value.credit_limit
    );
});

const touchesReservedEggs = computed(() => {
    return form.items.some((line) => {
        if (line.product_type !== 'eggs' || !line.egg_grade_id) {
            return false;
        }
        const entry = props.stockMatrix[`${form.farm_id}-${line.egg_grade_id}`];
        if (!entry || entry.reserved_crates <= 0) {
            return false;
        }
        const grade = props.grades.find(
            (g) => String(g.id) === line.egg_grade_id,
        );
        const perCrate = Math.max(1, grade?.eggs_per_crate ?? 30);
        const cratesTaken =
            line.unit === 'piece'
                ? (Number(line.quantity) || 0) / perCrate
                : Number(line.quantity) || 0;
        return cratesTaken > entry.free_crates;
    });
});

function stockInfoForLine(gradeId: string): StockMatrixEntry | null {
    if (!form.farm_id || !gradeId) {
        return null;
    }
    return props.stockMatrix[`${form.farm_id}-${gradeId}`] ?? null;
}

function addLine(): void {
    form.items.push({
        product_type: 'eggs',
        egg_grade_id: defaultGrade ? String(defaultGrade.id) : '',
        poultry_batch_id: '',
        description: defaultGrade
            ? eggLineDescription(defaultGrade.name, 'crate')
            : 'Eggs',
        unit: 'crate',
        quantity: '1',
        unit_price: defaultGrade ? defaultGrade.default_crate_price : '0',
    });
}

function removeLine(idx: number): void {
    if (form.items.length > 1) {
        form.items.splice(idx, 1);
    }
}

function onGradeOrUnitChange(idx: number): void {
    const line = form.items[idx];
    if (line.product_type !== 'eggs') {
        return;
    }
    const grade = props.grades.find((g) => String(g.id) === line.egg_grade_id);
    if (!grade) {
        return;
    }
    line.description = eggLineDescription(grade.name, line.unit);
    if (line.unit === 'piece') {
        line.unit_price = grade.default_piece_price;
    } else {
        line.unit_price = grade.default_crate_price;
    }
}

function onProductTypeChange(idx: number): void {
    const line = form.items[idx];
    if (line.product_type === 'eggs') {
        if (!line.egg_grade_id && defaultGrade) {
            line.egg_grade_id = String(defaultGrade.id);
        }
        line.unit = 'crate';
        onGradeOrUnitChange(idx);
    } else if (line.product_type === 'spent_layers') {
        line.egg_grade_id = '';
        line.unit = 'bird';
        line.description = 'Spent Layer Birds';
        line.unit_price = '0';
    } else if (line.product_type === 'manure') {
        line.egg_grade_id = '';
        line.unit = 'bag';
        line.description = 'Poultry Manure (Bag)';
        line.unit_price = '0';
    } else {
        line.egg_grade_id = '';
        line.unit = 'unit';
        line.description = '';
        line.unit_price = '0';
    }
}

function submitSale(): void {
    form.transform((data) => ({
        ...data,
        items: data.items.map((line) => ({
            ...line,
            egg_grade_id:
                line.product_type === 'eggs' && line.egg_grade_id
                    ? line.egg_grade_id
                    : null,
            poultry_batch_id: line.poultry_batch_id || null,
        })),
    })).post(salesRoutes.store.url());
}

function formatMoney(amount: number): string {
    return `₦${amount.toLocaleString('en-NG', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
}
</script>

<template>
    <div>
        <Head title="New Sale" />

        <PageContainer>
            <PageHeader
                title="Record New Sale"
                subtitle="Sell eggs from the store, spent layers, or manure and issue a customer invoice."
            >
                <template #actions>
                    <Button variant="outline" as-child>
                        <Link :href="salesRoutes.index()">
                            <ArrowLeft class="size-4" />
                            Back to Sales
                        </Link>
                    </Button>
                </template>
            </PageHeader>

            <form class="space-y-6" @submit.prevent="submitSale">
                <SectionCard
                    title="Sale Details"
                    description="Pick the farm selling the items and the customer buying."
                >
                    <div class="grid gap-4 sm:grid-cols-3">
                        <div class="space-y-1.5">
                            <Label for="sale-farm">Farm</Label>
                            <select
                                id="sale-farm"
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
                            <Label for="sale-customer">Customer</Label>
                            <select
                                id="sale-customer"
                                v-model="form.customer_id"
                                class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
                                required
                            >
                                <option
                                    v-for="cust in customers"
                                    :key="cust.id"
                                    :value="String(cust.id)"
                                >
                                    {{ cust.name }}
                                </option>
                            </select>
                            <InputError :message="form.errors.customer_id" />
                        </div>

                        <div class="space-y-1.5">
                            <Label for="sale-date">Sale Date</Label>
                            <Input
                                id="sale-date"
                                v-model="form.sale_date"
                                type="date"
                                required
                            />
                            <InputError :message="form.errors.sale_date" />
                        </div>
                    </div>

                    <div
                        v-if="exceedsCreditLimit && selectedCustomer"
                        class="mt-4 flex items-start gap-3 rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200"
                    >
                        <AlertTriangle class="mt-0.5 size-4 shrink-0" />
                        <div>
                            <strong>Credit Limit Warning:</strong>
                            {{ selectedCustomer.name }} already owes
                            {{
                                formatMoney(
                                    selectedCustomer.outstanding_balance,
                                )
                            }}
                            and their limit is
                            {{
                                formatMoney(selectedCustomer.credit_limit ?? 0)
                            }}.
                        </div>
                    </div>
                </SectionCard>

                <SectionCard
                    title="Items Sold"
                    description="Default prices fill in automatically, and you can adjust them if needed."
                >
                    <template #actions>
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            @click="addLine"
                        >
                            <Plus class="size-4" />
                            Add Item
                        </Button>
                    </template>

                    <div class="space-y-4">
                        <div
                            v-for="(line, idx) in form.items"
                            :key="idx"
                            class="space-y-3 rounded-lg border border-border bg-muted/20 p-4"
                        >
                            <div class="grid gap-3 sm:grid-cols-12">
                                <div class="sm:col-span-3">
                                    <Label class="text-xs">What is Sold</Label>
                                    <select
                                        v-model="line.product_type"
                                        class="h-9 w-full rounded-md border border-input bg-background px-2 text-sm"
                                        @change="onProductTypeChange(idx)"
                                    >
                                        <option
                                            v-for="pt in productTypes"
                                            :key="pt.value"
                                            :value="pt.value"
                                        >
                                            {{ pt.label }}
                                        </option>
                                    </select>
                                </div>

                                <div
                                    v-if="line.product_type === 'eggs'"
                                    class="sm:col-span-3"
                                >
                                    <Label class="text-xs">Egg Type</Label>
                                    <select
                                        v-model="line.egg_grade_id"
                                        class="h-9 w-full rounded-md border border-input bg-background px-2 text-sm"
                                        @change="onGradeOrUnitChange(idx)"
                                    >
                                        <option
                                            v-for="g in grades"
                                            :key="g.id"
                                            :value="String(g.id)"
                                        >
                                            {{ g.name }}
                                        </option>
                                    </select>
                                </div>

                                <div v-else class="sm:col-span-3">
                                    <Label class="text-xs">
                                        Flock / Batch (Optional)
                                    </Label>
                                    <select
                                        v-model="line.poultry_batch_id"
                                        class="h-9 w-full rounded-md border border-input bg-background px-2 text-sm"
                                    >
                                        <option value="">General Farm</option>
                                        <option
                                            v-for="batch in batches"
                                            :key="batch.id"
                                            :value="String(batch.id)"
                                        >
                                            {{ batch.batch_code }}
                                        </option>
                                    </select>
                                </div>

                                <div class="sm:col-span-6">
                                    <Label class="text-xs">Description</Label>
                                    <Input
                                        v-model="line.description"
                                        required
                                    />
                                </div>

                                <div class="sm:col-span-3">
                                    <Label class="text-xs">Unit</Label>
                                    <select
                                        v-if="line.product_type === 'eggs'"
                                        v-model="line.unit"
                                        class="h-9 w-full rounded-md border border-input bg-background px-2 text-sm"
                                        @change="onGradeOrUnitChange(idx)"
                                    >
                                        <option value="crate">Crate</option>
                                        <option value="piece">
                                            Single Egg
                                        </option>
                                    </select>
                                    <Input
                                        v-else
                                        v-model="line.unit"
                                        required
                                    />
                                </div>

                                <div class="sm:col-span-3">
                                    <Label class="text-xs">Quantity</Label>
                                    <Input
                                        v-model="line.quantity"
                                        type="number"
                                        step="0.01"
                                        min="0.01"
                                        required
                                    />
                                </div>

                                <div class="sm:col-span-3">
                                    <Label class="text-xs">
                                        Price Each (₦)
                                    </Label>
                                    <Input
                                        v-model="line.unit_price"
                                        type="number"
                                        step="0.01"
                                        min="0"
                                        required
                                    />
                                </div>

                                <div
                                    class="flex items-end justify-between sm:col-span-3"
                                >
                                    <div class="text-sm font-semibold">
                                        {{
                                            formatMoney(
                                                (Number(line.quantity) || 0) *
                                                    (Number(line.unit_price) ||
                                                        0),
                                            )
                                        }}
                                    </div>
                                    <Button
                                        type="button"
                                        size="icon-sm"
                                        variant="ghost"
                                        :disabled="form.items.length === 1"
                                        @click="removeLine(idx)"
                                    >
                                        <Trash2
                                            class="size-4 text-destructive"
                                        />
                                    </Button>
                                </div>
                            </div>

                            <p
                                v-if="
                                    line.product_type === 'eggs' &&
                                    stockInfoForLine(line.egg_grade_id)
                                "
                                class="text-xs text-muted-foreground"
                            >
                                In Store:
                                <strong class="text-foreground"
                                    >{{
                                        stockInfoForLine(line.egg_grade_id)
                                            ?.crates
                                    }}
                                    crates</strong
                                >
                                • Reserved for Bookings:
                                <strong class="text-foreground"
                                    >{{
                                        stockInfoForLine(line.egg_grade_id)
                                            ?.reserved_crates
                                    }}
                                    crates</strong
                                >
                                • Free to Sell:
                                <strong
                                    class="text-emerald-700 dark:text-emerald-300"
                                    >{{
                                        stockInfoForLine(line.egg_grade_id)
                                            ?.free_crates
                                    }}
                                    crates</strong
                                >
                            </p>
                        </div>

                        <InputError :message="form.errors.items" />
                    </div>

                    <div
                        v-if="touchesReservedEggs"
                        class="mt-4 space-y-3 rounded-lg border border-rose-300 bg-rose-50 p-4 text-sm text-rose-900 dark:border-rose-800 dark:bg-rose-950/40 dark:text-rose-200"
                    >
                        <div class="flex items-start gap-2">
                            <ShieldAlert class="mt-0.5 size-4 shrink-0" />
                            <div>
                                <strong>Reserved Stock Notice:</strong> These
                                eggs are already promised to waiting booking
                                customers. Walk-in sales cannot take reserved
                                eggs unless a manager approves an override.
                            </div>
                        </div>

                        <div
                            v-if="canOverrideReservation"
                            class="space-y-2 border-t border-rose-200 pt-2 dark:border-rose-800"
                        >
                            <label class="flex items-center gap-2 font-medium">
                                <input
                                    v-model="form.reservation_override"
                                    type="checkbox"
                                    class="size-4 rounded border-input"
                                />
                                Allow using reserved eggs (Manager Override)
                            </label>
                            <Input
                                v-if="form.reservation_override"
                                v-model="form.reservation_override_reason"
                                placeholder="Why are you using reserved eggs? (Required)"
                                class="bg-background"
                            />
                            <InputError
                                :message="
                                    form.errors.reservation_override_reason
                                "
                            />
                        </div>
                    </div>
                </SectionCard>

                <SectionCard title="Payment & Total">
                    <div class="grid gap-4 sm:grid-cols-4">
                        <div class="space-y-1.5">
                            <Label for="sale-discount">Discount (₦)</Label>
                            <Input
                                id="sale-discount"
                                v-model="form.discount_amount"
                                type="number"
                                step="0.01"
                                min="0"
                            />
                        </div>
                        <div class="space-y-1.5">
                            <Label for="sale-paid">Amount Paid Today (₦)</Label>
                            <Input
                                id="sale-paid"
                                v-model="form.amount_paid"
                                type="number"
                                step="0.01"
                                min="0"
                            />
                        </div>
                        <div class="space-y-1.5">
                            <Label for="sale-method">Payment Method</Label>
                            <select
                                id="sale-method"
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
                        </div>
                        <div class="space-y-1.5">
                            <Label for="sale-ref">Transfer / Ref #</Label>
                            <Input
                                id="sale-ref"
                                v-model="form.payment_reference"
                                placeholder="Optional"
                            />
                        </div>
                    </div>

                    <div
                        class="mt-4 flex flex-col gap-2 rounded-lg bg-muted/40 p-4 sm:flex-row sm:items-center sm:justify-between"
                    >
                        <div class="space-y-0.5 text-sm">
                            <div>
                                Subtotal:
                                <strong>{{ formatMoney(subtotal) }}</strong>
                            </div>
                            <div class="text-base font-bold text-foreground">
                                Final Total: {{ formatMoney(totalAmount) }}
                            </div>
                        </div>
                        <div class="text-right text-sm">
                            <div class="text-muted-foreground">
                                Balance Left Unpaid:
                            </div>
                            <div
                                class="text-lg font-bold"
                                :class="
                                    balanceAfterSale > 0
                                        ? 'text-amber-700 dark:text-amber-300'
                                        : 'text-emerald-700 dark:text-emerald-300'
                                "
                            >
                                {{ formatMoney(balanceAfterSale) }}
                            </div>
                        </div>
                    </div>

                    <div class="mt-4 space-y-1.5">
                        <Label for="sale-notes">Notes (Optional)</Label>
                        <Input
                            id="sale-notes"
                            v-model="form.notes"
                            placeholder="Driver name, vehicle, or delivery notes"
                        />
                    </div>

                    <template #footer>
                        <div class="flex justify-end gap-3">
                            <Button variant="outline" as-child>
                                <Link :href="salesRoutes.index()">Cancel</Link>
                            </Button>
                            <Button type="submit" :disabled="form.processing">
                                Complete Sale & Create Invoice
                            </Button>
                        </div>
                    </template>
                </SectionCard>
            </form>
        </PageContainer>
    </div>
</template>
