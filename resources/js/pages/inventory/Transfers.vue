<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { ArrowRightLeft, Check, Plus } from '@lucide/vue';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import DataTable, {
    type DataTableColumn,
} from '@/components/pfims/DataTable.vue';
import PageContainer from '@/components/pfims/PageContainer.vue';
import PageHeader from '@/components/pfims/PageHeader.vue';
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
import inventoryRoutes from '@/routes/inventory';
import type { FarmSummary, PaginatedData } from '@/types';

type TransferLine = {
    id: number;
    item_name: string;
    base_unit: string;
    quantity_dispatched_base: number;
    quantity_received_base: number;
    discrepancy_reason: string | null;
};

type TransferRow = {
    id: number;
    transfer_reference: string;
    from_farm_id: number;
    from_farm_name: string;
    to_farm_id: number;
    to_farm_name: string;
    transfer_date: string;
    status: string;
    status_label: string;
    dispatched_by: string;
    received_by: string | null;
    notes: string | null;
    discrepancy_notes: string | null;
    items: TransferLine[];
};

type ItemOption = {
    id: number;
    farm_id: number;
    name: string;
    base_unit: string;
    default_pack_unit: string;
    current_stock: string;
};

const props = defineProps<{
    transfers: PaginatedData<TransferRow>;
    accessibleFarms: FarmSummary[];
    allFarms: FarmSummary[];
    items: ItemOption[];
    today: string;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Feed & Store', href: inventoryRoutes.index() },
            {
                title: 'Stock Transfers',
                href: inventoryRoutes.transfers.index(),
            },
        ],
    },
});

const { can } = usePermission();

const dispatchOpen = ref(false);
const receiveModalTransfer = ref<TransferRow | null>(null);

const dispatchForm = useForm({
    from_farm_id: props.accessibleFarms[0]?.id
        ? String(props.accessibleFarms[0].id)
        : '',
    to_farm_id: '',
    transfer_date: props.today,
    notes: '',
    items: [
        {
            inventory_item_id: '',
            quantity: '',
            unit: 'bag_25kg',
        },
    ],
});

const receiveForm = useForm({
    received_date: props.today,
    discrepancy_notes: '',
    items: [] as Array<{
        id: number;
        item_name: string;
        dispatched: number;
        base_unit: string;
        quantity_received_base: number;
        discrepancy_reason: string;
    }>,
});

const sourceFarmItems = computed(() =>
    props.items.filter(
        (i) => String(i.farm_id) === String(dispatchForm.from_farm_id),
    ),
);

const columns: DataTableColumn[] = [
    { key: 'transfer_reference', label: 'Reference' },
    { key: 'route', label: 'From → To' },
    { key: 'transfer_date', label: 'Date' },
    { key: 'items', label: 'Items Sent' },
    { key: 'status', label: 'Status' },
    { key: 'actions', label: 'Actions', align: 'right' },
];

const detailTransfer = ref<TransferRow | null>(null);

function openReceiveModal(transfer: TransferRow): void {
    receiveModalTransfer.value = transfer;
    receiveForm.discrepancy_notes = '';
    receiveForm.items = transfer.items.map((line) => ({
        id: line.id,
        item_name: line.item_name,
        dispatched: line.quantity_dispatched_base,
        base_unit: line.base_unit,
        quantity_received_base: line.quantity_dispatched_base,
        discrepancy_reason: '',
    }));
}

function submitDispatch(): void {
    dispatchForm.post(inventoryRoutes.transfers.dispatch.url(), {
        preserveScroll: true,
        onSuccess: () => {
            dispatchOpen.value = false;
            dispatchForm.reset('to_farm_id', 'notes');
        },
    });
}

function submitReceive(): void {
    if (!receiveModalTransfer.value) {
        return;
    }

    receiveForm.post(
        inventoryRoutes.transfers.receive.url(receiveModalTransfer.value.id),
        {
            preserveScroll: true,
            onSuccess: () => {
                receiveModalTransfer.value = null;
            },
        },
    );
}
</script>

<template>
    <Head title="Stock Transfers" />

    <PageContainer>
        <PageHeader
            title="Inter-Farm Stock Transfers"
            subtitle="Send feed or supplies from one farm to another and confirm what arrived."
        >
            <template #actions>
                <Button
                    v-if="can('inventory.transfer')"
                    type="button"
                    @click="dispatchOpen = true"
                >
                    <Plus class="size-4" />
                    Send Stock to Farm
                </Button>
            </template>
        </PageHeader>

        <DataTable
            :columns="columns"
            :paginator="transfers"
            empty-title="No stock transfers yet"
            empty-message="Transfers between Gusau, Anka, and other farms will show up here."
            :empty-icon="ArrowRightLeft"
        >
            <template #cell-transfer_reference="{ row }">
                <span class="font-mono text-xs font-bold text-primary">{{
                    row.transfer_reference
                }}</span>
            </template>

            <template #cell-route="{ row }">
                <span class="font-medium text-foreground"
                    >{{ row.from_farm_name }} → {{ row.to_farm_name }}</span
                >
            </template>

            <template #cell-items="{ row }">
                <button
                    type="button"
                    class="max-w-[240px] truncate text-left text-xs text-foreground hover:text-primary"
                    @click="detailTransfer = row"
                >
                    <template v-if="row.items.length > 0">
                        {{ row.items[0].item_name }} ({{
                            row.items[0].quantity_dispatched_base
                        }}
                        {{ row.items[0].base_unit }})
                        <span
                            v-if="row.items.length > 1"
                            class="text-muted-foreground"
                        >
                            +{{ row.items.length - 1 }} more
                        </span>
                    </template>
                    <span v-else>—</span>
                </button>
            </template>

            <template #cell-status="{ row }">
                <StatusBadge
                    :status="
                        row.status === 'received'
                            ? 'approved'
                            : row.status === 'partially_received'
                              ? 'under_development'
                              : 'pending'
                    "
                    :label="row.status_label"
                />
            </template>

            <template #cell-actions="{ row }">
                <div class="flex justify-end gap-2">
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        @click="detailTransfer = row"
                    >
                        Details
                    </Button>
                    <Button
                        v-if="
                            row.status === 'dispatched' &&
                            can('inventory.receive')
                        "
                        type="button"
                        size="sm"
                        @click="openReceiveModal(row)"
                    >
                        <Check class="size-3.5" />
                        Confirm Received
                    </Button>
                </div>
            </template>
        </DataTable>

        <Dialog
            :open="detailTransfer !== null"
            @update:open="(val) => !val && (detailTransfer = null)"
        >
            <DialogContent class="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>
                        Transfer {{ detailTransfer?.transfer_reference }}
                    </DialogTitle>
                    <DialogDescription>
                        {{ detailTransfer?.from_farm_name }} →
                        {{ detailTransfer?.to_farm_name }} •
                        {{ detailTransfer?.transfer_date }}
                    </DialogDescription>
                </DialogHeader>
                <div v-if="detailTransfer" class="space-y-3 text-sm">
                    <div class="flex items-center gap-2">
                        <StatusBadge
                            :status="
                                detailTransfer.status === 'received'
                                    ? 'approved'
                                    : detailTransfer.status ===
                                        'partially_received'
                                      ? 'under_development'
                                      : 'pending'
                            "
                            :label="detailTransfer.status_label"
                        />
                    </div>

                    <div class="space-y-2">
                        <div
                            v-for="line in detailTransfer.items"
                            :key="line.id"
                            class="flex items-center justify-between rounded-lg border border-border/80 bg-muted/20 p-2.5 text-xs"
                        >
                            <span class="font-medium text-foreground">
                                {{ line.item_name }}
                            </span>
                            <span class="text-muted-foreground">
                                Sent:
                                <strong class="text-foreground"
                                    >{{ line.quantity_dispatched_base }}
                                    {{ line.base_unit }}</strong
                                >
                                <template
                                    v-if="
                                        detailTransfer.status !== 'dispatched'
                                    "
                                >
                                    • Received:
                                    <strong class="text-foreground"
                                        >{{ line.quantity_received_base }}
                                        {{ line.base_unit }}</strong
                                    >
                                </template>
                            </span>
                        </div>
                    </div>

                    <p
                        v-if="detailTransfer.notes"
                        class="rounded-md bg-muted/30 p-2.5 text-xs text-muted-foreground"
                    >
                        Notes: {{ detailTransfer.notes }}
                    </p>
                </div>
                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        @click="detailTransfer = null"
                    >
                        Close
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <!-- DISPATCH MODAL -->
        <Dialog v-model:open="dispatchOpen">
            <DialogContent class="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>Send Stock to Another Farm</DialogTitle>
                    <DialogDescription>
                        Stock is removed from the sending farm now and added to
                        the receiving farm once confirmed.
                    </DialogDescription>
                </DialogHeader>

                <form class="space-y-4" @submit.prevent="submitDispatch">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="space-y-2">
                            <Label for="tr_from">Sending Farm</Label>
                            <select
                                id="tr_from"
                                v-model="dispatchForm.from_farm_id"
                                class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
                                required
                            >
                                <option
                                    v-for="f in accessibleFarms"
                                    :key="f.id"
                                    :value="String(f.id)"
                                >
                                    {{ f.name }}
                                </option>
                            </select>
                        </div>
                        <div class="space-y-2">
                            <Label for="tr_to">Receiving Farm</Label>
                            <select
                                id="tr_to"
                                v-model="dispatchForm.to_farm_id"
                                class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
                                required
                            >
                                <option value="" disabled>Select farm</option>
                                <option
                                    v-for="f in allFarms"
                                    :key="f.id"
                                    :value="String(f.id)"
                                >
                                    {{ f.name }}
                                </option>
                            </select>
                            <InputError
                                :message="dispatchForm.errors.to_farm_id"
                            />
                        </div>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-3">
                        <div class="space-y-2 sm:col-span-1">
                            <Label for="tr_item">Item</Label>
                            <select
                                id="tr_item"
                                v-model="
                                    dispatchForm.items[0].inventory_item_id
                                "
                                class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
                                required
                            >
                                <option value="" disabled>Select item</option>
                                <option
                                    v-for="item in sourceFarmItems"
                                    :key="item.id"
                                    :value="String(item.id)"
                                >
                                    {{ item.name }} ({{ item.current_stock }}
                                    {{ item.base_unit }})
                                </option>
                            </select>
                        </div>
                        <div class="space-y-2">
                            <Label for="tr_qty">Quantity</Label>
                            <Input
                                id="tr_qty"
                                v-model="dispatchForm.items[0].quantity"
                                type="number"
                                step="0.01"
                                min="0.01"
                                required
                            />
                        </div>
                        <div class="space-y-2">
                            <Label for="tr_unit">Unit</Label>
                            <select
                                id="tr_unit"
                                v-model="dispatchForm.items[0].unit"
                                class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
                            >
                                <option value="bag_25kg">25 kg Bag</option>
                                <option value="bag_50kg">50 kg Bag</option>
                                <option value="kg">Kilogram (kg)</option>
                                <option value="unit">Unit</option>
                            </select>
                        </div>
                    </div>

                    <div class="space-y-2">
                        <Label for="tr_notes">Notes</Label>
                        <Input
                            id="tr_notes"
                            v-model="dispatchForm.notes"
                            placeholder="Driver name or vehicle plate..."
                        />
                    </div>

                    <DialogFooter class="gap-2 sm:gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            @click="dispatchOpen = false"
                            >Cancel</Button
                        >
                        <Button
                            type="submit"
                            :disabled="dispatchForm.processing"
                            >Send Stock</Button
                        >
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <!-- RECEIVE MODAL -->
        <Dialog
            :open="receiveModalTransfer !== null"
            @update:open="(v) => !v && (receiveModalTransfer = null)"
        >
            <DialogContent class="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>Confirm Stock Received</DialogTitle>
                    <DialogDescription>
                        Enter the actual quantity received. Note any shortages
                        if less arrived.
                    </DialogDescription>
                </DialogHeader>

                <form class="space-y-4" @submit.prevent="submitReceive">
                    <div
                        v-for="(line, idx) in receiveForm.items"
                        :key="line.id"
                        class="space-y-2 rounded-lg border border-border/80 bg-muted/20 p-3"
                    >
                        <div class="flex justify-between text-sm font-semibold">
                            <span>{{ line.item_name }}</span>
                            <span
                                >Sent: {{ line.dispatched }}
                                {{ line.base_unit }}</span
                            >
                        </div>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div class="space-y-1">
                                <Label :for="`rec-qty-${idx}`"
                                    >Received ({{ line.base_unit }})</Label
                                >
                                <Input
                                    :id="`rec-qty-${idx}`"
                                    v-model.number="line.quantity_received_base"
                                    type="number"
                                    step="0.01"
                                    min="0"
                                    :max="line.dispatched"
                                    required
                                />
                            </div>
                            <div
                                v-if="
                                    line.quantity_received_base <
                                    line.dispatched
                                "
                                class="space-y-1"
                            >
                                <Label :for="`rec-reason-${idx}`"
                                    >Why Less Arrived?
                                    <span class="text-destructive"
                                        >*</span
                                    ></Label
                                >
                                <Input
                                    :id="`rec-reason-${idx}`"
                                    v-model="line.discrepancy_reason"
                                    required
                                    placeholder="e.g. 2 bags torn in transit"
                                />
                            </div>
                        </div>
                    </div>

                    <DialogFooter class="gap-2 sm:gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            @click="receiveModalTransfer = null"
                            >Cancel</Button
                        >
                        <Button type="submit" :disabled="receiveForm.processing"
                            >Confirm Receipt</Button
                        >
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </PageContainer>
</template>
