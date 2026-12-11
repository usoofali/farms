<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowLeft, Banknote, FileText, RotateCcw } from '@lucide/vue';
import { ref } from 'vue';
import InputError from '@/components/InputError.vue';
import PageContainer from '@/components/pfims/PageContainer.vue';
import PageHeader from '@/components/pfims/PageHeader.vue';
import SectionCard from '@/components/pfims/SectionCard.vue';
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
import salesRoutes from '@/routes/sales';

type SaleItemView = {
    id: number;
    product_type: string;
    product_type_label: string;
    grade_name: string | null;
    batch_code: string | null;
    description: string;
    unit: string;
    quantity: number;
    returned_quantity: number;
    returnable_quantity: number;
    unit_price: number;
    line_total: number;
};

type SaleView = {
    id: number;
    invoice_number: string;
    sale_date: string;
    farm: { id: number; name: string; code: string; location: string | null };
    customer: {
        id: number;
        name: string;
        phone: string | null;
        email: string | null;
        address: string | null;
    };
    booking_reference: string | null;
    subtotal: number;
    discount_amount: number;
    total_amount: number;
    amount_paid: number;
    balance_due: number;
    payment_status: string;
    payment_status_label: string;
    status: string;
    status_label: string;
    reservation_override: boolean;
    reservation_override_reason: string | null;
    notes: string | null;
    recorded_by: string;
    items: SaleItemView[];
    payments: Array<{
        id: number;
        payment_date: string;
        amount: number;
        method: string;
        reference: string | null;
        notes: string | null;
        recorded_by: string;
    }>;
    returns: Array<{
        id: number;
        return_date: string;
        item_description: string;
        unit: string;
        quantity: number;
        condition_label: string;
        refund_amount: number;
        reason: string;
        recorded_by: string;
    }>;
};

const props = defineProps<{
    sale: SaleView;
    paymentMethods: Array<{ value: string; label: string }>;
    returnConditions: Array<{ value: string; label: string }>;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Sales & Invoices', href: salesRoutes.index() },
            { title: 'Invoice Details', href: salesRoutes.index() },
        ],
    },
});

const { can } = usePermission();
const today = new Date().toISOString().slice(0, 10);

const paymentModalOpen = ref(false);
const returnModalOpen = ref(false);

const paymentForm = useForm({
    payment_date: today,
    amount: String(props.sale.balance_due),
    method: props.paymentMethods[0]?.value ?? 'cash',
    reference: '',
    notes: '',
});

const firstReturnableItem = props.sale.items.find(
    (i) => i.returnable_quantity > 0,
);

const returnForm = useForm({
    sale_item_id: firstReturnableItem
        ? String(firstReturnableItem.id)
        : props.sale.items[0]?.id
          ? String(props.sale.items[0].id)
          : '',
    return_date: today,
    quantity: '1',
    condition: props.returnConditions[0]?.value ?? 'resaleable',
    refund_amount: '',
    reason: '',
});

function openPaymentModal(): void {
    paymentForm.reset();
    paymentForm.clearErrors();
    paymentForm.payment_date = today;
    paymentForm.amount = String(props.sale.balance_due);
    paymentForm.method = props.paymentMethods[0]?.value ?? 'cash';
    paymentModalOpen.value = true;
}

function submitPayment(): void {
    paymentForm.post(salesRoutes.payments.store.url(props.sale.id), {
        preserveScroll: true,
        onSuccess: () => {
            paymentModalOpen.value = false;
        },
    });
}

function openReturnModal(): void {
    returnForm.reset();
    returnForm.clearErrors();
    const item = props.sale.items.find((i) => i.returnable_quantity > 0);
    returnForm.sale_item_id = item
        ? String(item.id)
        : props.sale.items[0]?.id
          ? String(props.sale.items[0].id)
          : '';
    returnForm.return_date = today;
    returnForm.condition = props.returnConditions[0]?.value ?? 'resaleable';
    returnModalOpen.value = true;
}

function submitReturn(): void {
    returnForm.post(salesRoutes.returns.store.url(props.sale.id), {
        preserveScroll: true,
        onSuccess: () => {
            returnModalOpen.value = false;
        },
    });
}

function formatMoney(amount: number): string {
    return `₦${amount.toLocaleString('en-NG', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
}
</script>

<template>
    <div>
        <Head :title="`Invoice ${sale.invoice_number}`" />

        <PageContainer>
            <PageHeader
                :title="`Invoice ${sale.invoice_number}`"
                :subtitle="`${sale.farm.name} • ${sale.sale_date} • Sold to ${sale.customer.name}`"
            >
                <template #actions>
                    <Button variant="outline" as-child>
                        <Link :href="salesRoutes.index()">
                            <ArrowLeft class="size-4" />
                            Back
                        </Link>
                    </Button>
                    <Button variant="outline" as-child>
                        <a
                            :href="salesRoutes.pdf.url(sale.id)"
                            target="_blank"
                            rel="noopener"
                        >
                            <FileText class="size-4" />
                            Print PDF
                        </a>
                    </Button>
                    <Button
                        v-if="can('sales.payment') && sale.balance_due > 0"
                        @click="openPaymentModal"
                    >
                        <Banknote class="size-4" />
                        Add Payment
                    </Button>
                    <Button
                        v-if="
                            can('sales.return') &&
                            sale.items.some((i) => i.returnable_quantity > 0)
                        "
                        variant="secondary"
                        @click="openReturnModal"
                    >
                        <RotateCcw class="size-4" />
                        Record Return
                    </Button>
                </template>
            </PageHeader>

            <div class="grid gap-4 md:grid-cols-3">
                <SectionCard title="Customer Info">
                    <div class="space-y-1 text-sm">
                        <div class="font-semibold text-foreground">
                            {{ sale.customer.name }}
                        </div>
                        <div class="text-muted-foreground">
                            {{ sale.customer.phone || 'No phone on file' }}
                        </div>
                        <div
                            v-if="sale.customer.address"
                            class="text-muted-foreground"
                        >
                            {{ sale.customer.address }}
                        </div>
                    </div>
                </SectionCard>

                <SectionCard title="Invoice Status">
                    <div class="space-y-2 text-sm">
                        <div class="flex items-center justify-between">
                            <span class="text-muted-foreground">Payment</span>
                            <StatusBadge
                                :status="sale.payment_status"
                                :label="sale.payment_status_label"
                            />
                        </div>
                        <div class="flex items-center justify-between">
                            <span class="text-muted-foreground">Sale</span>
                            <StatusBadge
                                :status="sale.status"
                                :label="sale.status_label"
                            />
                        </div>
                        <div
                            v-if="sale.booking_reference"
                            class="text-xs text-muted-foreground"
                        >
                            From Booking:
                            <strong>{{ sale.booking_reference }}</strong>
                        </div>
                        <div
                            v-if="sale.reservation_override"
                            class="text-xs text-amber-700 dark:text-amber-300"
                        >
                            Reserved stock override:
                            {{ sale.reservation_override_reason }}
                        </div>
                    </div>
                </SectionCard>

                <SectionCard title="Bill Summary">
                    <div class="space-y-1.5 text-sm">
                        <div class="flex justify-between">
                            <span class="text-muted-foreground"
                                >Total Bill</span
                            >
                            <span class="font-semibold">{{
                                formatMoney(sale.total_amount)
                            }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-muted-foreground">Paid</span>
                            <span
                                class="font-semibold text-emerald-700 dark:text-emerald-300"
                            >
                                {{ formatMoney(sale.amount_paid) }}
                            </span>
                        </div>
                        <div
                            class="flex justify-between border-t border-border pt-1.5 text-base font-bold"
                        >
                            <span>Balance Owed</span>
                            <span
                                :class="
                                    sale.balance_due > 0
                                        ? 'text-amber-700 dark:text-amber-300'
                                        : 'text-foreground'
                                "
                            >
                                {{ formatMoney(sale.balance_due) }}
                            </span>
                        </div>
                    </div>
                </SectionCard>
            </div>

            <SectionCard title="Items on This Invoice">
                <div class="overflow-x-auto">
                    <table class="w-full border-collapse text-left text-sm">
                        <thead>
                            <tr
                                class="border-b border-border text-xs font-semibold text-muted-foreground uppercase"
                            >
                                <th class="py-2 pr-4">Item</th>
                                <th class="py-2 pr-4">Type</th>
                                <th class="py-2 pr-4 text-right">Qty</th>
                                <th class="py-2 pr-4 text-right">Unit Price</th>
                                <th class="py-2 text-right">Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="item in sale.items"
                                :key="item.id"
                                class="border-b border-border/60 last:border-0"
                            >
                                <td class="py-3 pr-4">
                                    <div class="font-medium">
                                        {{ item.description }}
                                    </div>
                                    <div
                                        v-if="item.returned_quantity > 0"
                                        class="text-xs text-amber-700 dark:text-amber-300"
                                    >
                                        Returned: {{ item.returned_quantity }}
                                        {{ item.unit }}
                                    </div>
                                </td>
                                <td class="py-3 pr-4 text-muted-foreground">
                                    {{ item.product_type_label }}
                                </td>
                                <td class="py-3 pr-4 text-right">
                                    {{ item.quantity }} {{ item.unit }}
                                </td>
                                <td class="py-3 pr-4 text-right">
                                    {{ formatMoney(item.unit_price) }}
                                </td>
                                <td class="py-3 text-right font-semibold">
                                    {{ formatMoney(item.line_total) }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </SectionCard>

            <div class="grid gap-6 md:grid-cols-2">
                <SectionCard title="Payments Received">
                    <div
                        v-if="sale.payments.length === 0"
                        class="text-sm text-muted-foreground"
                    >
                        No payments recorded yet.
                    </div>
                    <div v-else class="space-y-3">
                        <div
                            v-for="pay in sale.payments"
                            :key="pay.id"
                            class="flex items-center justify-between border-b border-border/60 pb-2 text-sm last:border-0"
                        >
                            <div>
                                <div class="font-medium">
                                    {{ pay.payment_date }} • {{ pay.method }}
                                </div>
                                <div class="text-xs text-muted-foreground">
                                    By {{ pay.recorded_by }}
                                    <span v-if="pay.reference">
                                        • Ref {{ pay.reference }}
                                    </span>
                                </div>
                            </div>
                            <span
                                class="font-semibold text-emerald-700 dark:text-emerald-300"
                            >
                                {{ formatMoney(pay.amount) }}
                            </span>
                        </div>
                    </div>
                </SectionCard>

                <SectionCard title="Customer Returns">
                    <div
                        v-if="sale.returns.length === 0"
                        class="text-sm text-muted-foreground"
                    >
                        No returns recorded for this invoice.
                    </div>
                    <div v-else class="space-y-3">
                        <div
                            v-for="ret in sale.returns"
                            :key="ret.id"
                            class="border-b border-border/60 pb-2 text-sm last:border-0"
                        >
                            <div class="flex items-center justify-between">
                                <span class="font-medium">
                                    {{ ret.item_description }} ({{
                                        ret.quantity
                                    }}
                                    {{ ret.unit }})
                                </span>
                                <span class="font-semibold">
                                    -{{ formatMoney(ret.refund_amount) }}
                                </span>
                            </div>
                            <div class="text-xs text-muted-foreground">
                                {{ ret.return_date }} •
                                {{ ret.condition_label }} • {{ ret.reason }}
                            </div>
                        </div>
                    </div>
                </SectionCard>
            </div>
        </PageContainer>

        <Dialog v-model:open="paymentModalOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Record Customer Payment</DialogTitle>
                    <DialogDescription>
                        Remaining balance owed:
                        {{ formatMoney(sale.balance_due) }}
                    </DialogDescription>
                </DialogHeader>

                <form class="space-y-4" @submit.prevent="submitPayment">
                    <div class="space-y-1.5">
                        <Label for="sp-date">Payment Date</Label>
                        <Input
                            id="sp-date"
                            v-model="paymentForm.payment_date"
                            type="date"
                            required
                        />
                    </div>
                    <div class="space-y-1.5">
                        <Label for="sp-amount">Amount Paid (₦)</Label>
                        <Input
                            id="sp-amount"
                            v-model="paymentForm.amount"
                            type="number"
                            step="0.01"
                            min="0.01"
                            required
                        />
                        <InputError :message="paymentForm.errors.amount" />
                    </div>
                    <div class="space-y-1.5">
                        <Label for="sp-method">Payment Method</Label>
                        <select
                            id="sp-method"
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
                        <Label for="sp-ref">Reference / POS Slip</Label>
                        <Input
                            id="sp-ref"
                            v-model="paymentForm.reference"
                            placeholder="Optional"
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

        <Dialog v-model:open="returnModalOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Record Customer Return</DialogTitle>
                    <DialogDescription>
                        Good eggs go back to the farm store; damaged eggs do
                        not.
                    </DialogDescription>
                </DialogHeader>

                <form class="space-y-4" @submit.prevent="submitReturn">
                    <div class="space-y-1.5">
                        <Label for="ret-item">Which Item</Label>
                        <select
                            id="ret-item"
                            v-model="returnForm.sale_item_id"
                            class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
                            required
                        >
                            <option
                                v-for="item in sale.items.filter(
                                    (i) => i.returnable_quantity > 0,
                                )"
                                :key="item.id"
                                :value="String(item.id)"
                            >
                                {{ item.description }} (Max:
                                {{ item.returnable_quantity }} {{ item.unit }})
                            </option>
                        </select>
                        <InputError :message="returnForm.errors.sale_item_id" />
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="space-y-1.5">
                            <Label for="ret-date">Return Date</Label>
                            <Input
                                id="ret-date"
                                v-model="returnForm.return_date"
                                type="date"
                                required
                            />
                        </div>
                        <div class="space-y-1.5">
                            <Label for="ret-qty">Quantity Returned</Label>
                            <Input
                                id="ret-qty"
                                v-model="returnForm.quantity"
                                type="number"
                                step="0.01"
                                min="0.01"
                                required
                            />
                            <InputError :message="returnForm.errors.quantity" />
                        </div>
                    </div>

                    <div class="space-y-1.5">
                        <Label for="ret-cond">Condition</Label>
                        <select
                            id="ret-cond"
                            v-model="returnForm.condition"
                            class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
                        >
                            <option
                                v-for="c in returnConditions"
                                :key="c.value"
                                :value="c.value"
                            >
                                {{ c.label }}
                            </option>
                        </select>
                    </div>

                    <div class="space-y-1.5">
                        <Label for="ret-refund">
                            Credit / Refund Amount (₦, Optional)
                        </Label>
                        <Input
                            id="ret-refund"
                            v-model="returnForm.refund_amount"
                            type="number"
                            step="0.01"
                            min="0"
                            placeholder="Auto-calculated if empty"
                        />
                    </div>

                    <div class="space-y-1.5">
                        <Label for="ret-reason">Reason for Return</Label>
                        <Input
                            id="ret-reason"
                            v-model="returnForm.reason"
                            placeholder="e.g. Cracked during loading"
                            required
                        />
                        <InputError :message="returnForm.errors.reason" />
                    </div>

                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            @click="returnModalOpen = false"
                        >
                            Cancel
                        </Button>
                        <Button type="submit" :disabled="returnForm.processing">
                            Save Return
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
