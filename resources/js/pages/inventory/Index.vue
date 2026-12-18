<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { ArrowDownUp, Package, Plus, Search } from '@lucide/vue';
import { ref } from 'vue';
import InputError from '@/components/InputError.vue';
import DataTable, {
    type DataTableColumn,
} from '@/components/pfims/DataTable.vue';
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
import inventoryRoutes from '@/routes/inventory';
import type { FarmSummary, PaginatedData } from '@/types';

type ItemRow = {
    id: number;
    farm_id: number;
    farm_name: string;
    sku: string;
    name: string;
    category: string;
    category_label: string;
    feed_stage: string | null;
    feed_stage_label: string | null;
    base_unit: string;
    default_pack_unit: string;
    pack_weight_kg: string | null;
    current_stock: number;
    reorder_level: number;
    unit_cost: number;
    is_low_stock: boolean;
};

type TransactionPreview = {
    id: number;
    transaction_date: string;
    item_name: string;
    base_unit: string;
    type: string;
    type_label: string;
    input_quantity: number;
    input_unit: string;
    quantity_base: number;
    balance_after: number;
    farm_name: string;
    pen_name: string | null;
    reason: string | null;
    recorded_by: string;
};

const props = defineProps<{
    items: PaginatedData<ItemRow>;
    recentTransactions: TransactionPreview[];
    farms: FarmSummary[];
    pens: Array<{ id: number; farm_id: number; name: string; code: string }>;
    categories: Array<{ value: string; label: string }>;
    feedStages: Array<{ value: string; label: string }>;
    filters: {
        search: string;
        category: string;
        farm_id: number | null;
        per_page: number;
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Feed & Store', href: inventoryRoutes.index() },
        ],
    },
});

const { can, canAny } = usePermission();

const search = ref(props.filters.search);
const category = ref(props.filters.category);
const farmId = ref(
    props.filters.farm_id !== null ? String(props.filters.farm_id) : '',
);

const itemModalOpen = ref(false);
const txModalOpen = ref(false);
const today = new Date().toISOString().slice(0, 10);

const itemForm = useForm({
    farm_id: props.farms[0]?.id ? String(props.farms[0].id) : '',
    sku: '',
    name: '',
    category: 'feed',
    feed_stage: 'layer_mash',
    base_unit: 'kg',
    default_pack_unit: 'bag_25kg',
    pack_weight_kg: '25',
    reorder_level: '250',
    unit_cost: '0',
});

const txForm = useForm({
    inventory_item_id: props.items.data[0]?.id
        ? String(props.items.data[0].id)
        : '',
    type: 'receipt',
    input_quantity: '',
    input_unit: 'bag_25kg',
    transaction_date: today,
    pen_id: '',
    unit_cost: '',
    reason: '',
});

const columns: DataTableColumn[] = [
    { key: 'sku', label: 'Code' },
    { key: 'name', label: 'Item Name', wrap: true },
    { key: 'farm_name', label: 'Farm' },
    { key: 'category_label', label: 'Group' },
    { key: 'current_stock', label: 'Stock Left', align: 'right' },
    { key: 'status', label: 'Status' },
    { key: 'actions', label: 'Actions', align: 'right' },
];

const detailItem = ref<ItemRow | null>(null);

function applyFilters(): void {
    router.get(
        inventoryRoutes.index.url(),
        {
            search: search.value || undefined,
            category: category.value || undefined,
            farm_id: farmId.value || undefined,
        },
        { preserveState: true, replace: true },
    );
}

function resetFilters(): void {
    search.value = '';
    category.value = '';
    farmId.value = '';
    applyFilters();
}

function openTransactionForItem(item: ItemRow): void {
    txForm.inventory_item_id = String(item.id);
    txForm.input_unit = item.default_pack_unit;
    txModalOpen.value = true;
}

function submitNewItem(): void {
    itemForm.post(inventoryRoutes.items.store.url(), {
        preserveScroll: true,
        onSuccess: () => {
            itemModalOpen.value = false;
            itemForm.reset('sku', 'name');
        },
    });
}

function submitTransaction(): void {
    txForm.post(inventoryRoutes.transactions.store.url(), {
        preserveScroll: true,
        onSuccess: () => {
            txModalOpen.value = false;
            txForm.reset('input_quantity', 'reason', 'pen_id', 'unit_cost');
        },
    });
}
</script>

<template>
    <Head title="Feed & Store" />

    <PageContainer>
        <PageHeader
            title="Feed & Farm Store"
            subtitle="Keep track of feed (in kg and bags), vaccines, and other supplies on each farm."
        >
            <template #actions>
                <Button
                    v-if="can('inventory.manage-items')"
                    type="button"
                    variant="outline"
                    size="sm"
                    @click="itemModalOpen = true"
                >
                    <Plus class="size-4" />
                    Add Store Item
                </Button>
                <Button
                    v-if="
                        canAny([
                            'inventory.receive',
                            'inventory.issue',
                            'inventory.adjust',
                        ]) && items.data.length > 0
                    "
                    type="button"
                    size="sm"
                    @click="txModalOpen = true"
                >
                    <ArrowDownUp class="size-4" />
                    Record Stock In / Out
                </Button>
            </template>
        </PageHeader>

        <DataTable
            :columns="columns"
            :paginator="items"
            empty-title="No store items yet"
            empty-message="Add feed, vaccines, or drugs to start tracking farm stock."
            :empty-icon="Package"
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
                            placeholder="Search by item name or code..."
                            class="pl-9"
                        />
                    </div>
                    <select
                        v-model="farmId"
                        aria-label="Filter by farm"
                        class="h-9 rounded-md border border-input bg-background px-3 text-sm shadow-xs"
                        @change="applyFilters"
                    >
                        <option value="">All Accessible Farms</option>
                        <option
                            v-for="f in farms"
                            :key="f.id"
                            :value="String(f.id)"
                        >
                            {{ f.name }}
                        </option>
                    </select>
                    <select
                        v-model="category"
                        aria-label="Filter by category"
                        class="h-9 rounded-md border border-input bg-background px-3 text-sm shadow-xs"
                        @change="applyFilters"
                    >
                        <option value="">All Groups</option>
                        <option
                            v-for="c in categories"
                            :key="c.value"
                            :value="c.value"
                        >
                            {{ c.label }}
                        </option>
                    </select>
                    <div class="flex items-center gap-2">
                        <Button type="submit" size="sm">Filter</Button>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            @click="resetFilters"
                            >Reset</Button
                        >
                    </div>
                </form>
            </template>

            <template #cell-sku="{ row }">
                <span class="font-mono text-xs font-bold text-primary">{{
                    row.sku
                }}</span>
            </template>

            <template #cell-name="{ row }">
                <button
                    type="button"
                    class="line-clamp-2 max-w-[210px] text-left font-semibold text-foreground hover:text-primary"
                    :title="row.name"
                    @click="detailItem = row"
                >
                    {{ row.name }}
                </button>
                <span
                    v-if="row.feed_stage_label"
                    class="block truncate text-xs text-muted-foreground"
                >
                    {{ row.feed_stage_label }}
                </span>
            </template>

            <template #cell-current_stock="{ row }">
                <span class="font-bold text-foreground">
                    {{ row.current_stock.toLocaleString() }} {{ row.base_unit }}
                </span>
                <span
                    v-if="row.base_unit === 'kg'"
                    class="block text-xs text-muted-foreground"
                >
                    ~{{ (row.current_stock / 25).toFixed(1) }} bags (25kg)
                </span>
            </template>

            <template #cell-status="{ row }">
                <StatusBadge
                    :status="row.is_low_stock ? 'rejected' : 'active'"
                    :label="row.is_low_stock ? 'Low Stock' : 'In Stock'"
                />
            </template>

            <template #cell-actions="{ row }">
                <div class="flex justify-end gap-2">
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        @click="detailItem = row"
                    >
                        Details
                    </Button>
                    <Button
                        v-if="
                            canAny([
                                'inventory.receive',
                                'inventory.issue',
                                'inventory.adjust',
                            ])
                        "
                        type="button"
                        variant="outline"
                        size="sm"
                        @click="openTransactionForItem(row)"
                    >
                        Update Stock
                    </Button>
                </div>
            </template>
        </DataTable>

        <SectionCard
            title="Recent Stock Movements"
            description="Latest receipts, feed issues, and adjustments."
        >
            <div
                v-if="recentTransactions.length === 0"
                class="text-sm text-muted-foreground"
            >
                No stock movements recorded yet.
            </div>
            <ul v-else class="divide-y divide-border/70">
                <li
                    v-for="tx in recentTransactions"
                    :key="tx.id"
                    class="flex items-center justify-between gap-3 py-3 text-sm first:pt-0 last:pb-0"
                >
                    <div>
                        <div class="flex items-center gap-2">
                            <StatusBadge
                                :status="
                                    tx.quantity_base >= 0
                                        ? 'created'
                                        : 'under_development'
                                "
                                :label="tx.type_label"
                            />
                            <span class="font-semibold text-foreground">{{
                                tx.item_name
                            }}</span>
                        </div>
                        <p class="mt-0.5 text-xs text-muted-foreground">
                            {{ tx.transaction_date }} · {{ tx.farm_name }}
                            <template v-if="tx.pen_name">
                                · {{ tx.pen_name }}</template
                            >
                            <template v-if="tx.reason">
                                · {{ tx.reason }}</template
                            >
                        </p>
                    </div>
                    <div class="text-right">
                        <span class="font-bold text-foreground">
                            {{ tx.quantity_base >= 0 ? '+' : ''
                            }}{{ tx.quantity_base }} {{ tx.base_unit }}
                        </span>
                        <span class="block text-xs text-muted-foreground">
                            Left: {{ tx.balance_after }} {{ tx.base_unit }}
                        </span>
                    </div>
                </li>
            </ul>
        </SectionCard>

        <Dialog
            :open="detailItem !== null"
            @update:open="(val) => !val && (detailItem = null)"
        >
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>{{ detailItem?.name }}</DialogTitle>
                    <DialogDescription>
                        {{ detailItem?.sku }} • {{ detailItem?.farm_name }}
                    </DialogDescription>
                </DialogHeader>
                <div v-if="detailItem" class="grid grid-cols-2 gap-3 text-sm">
                    <div>
                        <div class="text-xs text-muted-foreground">Group</div>
                        <div class="font-medium">
                            {{ detailItem.category_label }}
                        </div>
                    </div>
                    <div>
                        <div class="text-xs text-muted-foreground">
                            Feed Stage
                        </div>
                        <div class="font-medium">
                            {{ detailItem.feed_stage_label ?? '—' }}
                        </div>
                    </div>
                    <div>
                        <div class="text-xs text-muted-foreground">
                            Stock Left
                        </div>
                        <div class="font-semibold">
                            {{ detailItem.current_stock.toLocaleString() }}
                            {{ detailItem.base_unit }}
                        </div>
                    </div>
                    <div>
                        <div class="text-xs text-muted-foreground">
                            Reorder Alert At
                        </div>
                        <div class="font-medium">
                            {{ detailItem.reorder_level.toLocaleString() }}
                            {{ detailItem.base_unit }}
                        </div>
                    </div>
                    <div>
                        <div class="text-xs text-muted-foreground">
                            Default Pack
                        </div>
                        <div class="font-medium">
                            {{ detailItem.default_pack_unit }}
                        </div>
                    </div>
                    <div>
                        <div class="text-xs text-muted-foreground">
                            Unit Cost
                        </div>
                        <div class="font-medium">
                            ₦{{ detailItem.unit_cost.toLocaleString() }}
                        </div>
                    </div>
                </div>
                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        @click="detailItem = null"
                    >
                        Close
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <!-- ADD ITEM MODAL -->
        <Dialog v-model:open="itemModalOpen">
            <DialogContent class="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>Add Store Item</DialogTitle>
                    <DialogDescription>
                        Register a new feed type, vaccine, or supply item for a
                        farm store.
                    </DialogDescription>
                </DialogHeader>

                <form class="space-y-4" @submit.prevent="submitNewItem">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="space-y-2">
                            <Label for="item_farm">Farm</Label>
                            <select
                                id="item_farm"
                                v-model="itemForm.farm_id"
                                class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
                                required
                            >
                                <option
                                    v-for="f in farms"
                                    :key="f.id"
                                    :value="String(f.id)"
                                >
                                    {{ f.name }}
                                </option>
                            </select>
                        </div>
                        <div class="space-y-2">
                            <Label for="item_sku">Item Code (SKU)</Label>
                            <Input
                                id="item_sku"
                                v-model="itemForm.sku"
                                placeholder="e.g. FEED-LAYER"
                                required
                            />
                            <InputError :message="itemForm.errors.sku" />
                        </div>
                        <div class="space-y-2 sm:col-span-2">
                            <Label for="item_name">Item Name</Label>
                            <Input
                                id="item_name"
                                v-model="itemForm.name"
                                placeholder="e.g. Layer Mash 25kg"
                                required
                            />
                        </div>
                        <div class="space-y-2">
                            <Label for="item_cat">Group</Label>
                            <select
                                id="item_cat"
                                v-model="itemForm.category"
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
                        </div>
                        <div
                            v-if="itemForm.category === 'feed'"
                            class="space-y-2"
                        >
                            <Label for="item_stage">Feed Stage</Label>
                            <select
                                id="item_stage"
                                v-model="itemForm.feed_stage"
                                class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
                            >
                                <option
                                    v-for="s in feedStages"
                                    :key="s.value"
                                    :value="s.value"
                                >
                                    {{ s.label }}
                                </option>
                            </select>
                        </div>
                        <div class="space-y-2">
                            <Label for="item_base">Base Unit</Label>
                            <Input
                                id="item_base"
                                v-model="itemForm.base_unit"
                                placeholder="kg / dose / unit"
                                required
                            />
                        </div>
                        <div class="space-y-2">
                            <Label for="item_pack">Default Pack Unit</Label>
                            <select
                                id="item_pack"
                                v-model="itemForm.default_pack_unit"
                                class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
                            >
                                <option value="bag_25kg">25 kg Bag</option>
                                <option value="bag_50kg">50 kg Bag</option>
                                <option value="kg">Kilogram (kg)</option>
                                <option value="dose">Dose</option>
                                <option value="unit">Unit</option>
                            </select>
                        </div>
                        <div class="space-y-2">
                            <Label for="item_reorder">Low Stock Alert At</Label>
                            <Input
                                id="item_reorder"
                                v-model="itemForm.reorder_level"
                                type="number"
                                step="0.01"
                                min="0"
                                required
                            />
                        </div>
                        <div class="space-y-2">
                            <Label for="item_cost"
                                >Cost per Base Unit (₦)</Label
                            >
                            <Input
                                id="item_cost"
                                v-model="itemForm.unit_cost"
                                type="number"
                                step="0.01"
                                min="0"
                                required
                            />
                        </div>
                    </div>

                    <DialogFooter class="gap-2 sm:gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            @click="itemModalOpen = false"
                            >Cancel</Button
                        >
                        <Button type="submit" :disabled="itemForm.processing"
                            >Save Item</Button
                        >
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <!-- TRANSACTION MODAL -->
        <Dialog v-model:open="txModalOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Record Stock In / Out</DialogTitle>
                    <DialogDescription>
                        Bags are automatically converted to kilograms in the
                        store ledger.
                    </DialogDescription>
                </DialogHeader>

                <form class="space-y-4" @submit.prevent="submitTransaction">
                    <div class="space-y-2">
                        <Label for="tx_item">Store Item</Label>
                        <select
                            id="tx_item"
                            v-model="txForm.inventory_item_id"
                            class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
                            required
                        >
                            <option
                                v-for="item in items.data"
                                :key="item.id"
                                :value="String(item.id)"
                            >
                                {{ item.farm_name }} — {{ item.name }} ({{
                                    item.current_stock
                                }}
                                {{ item.base_unit }})
                            </option>
                        </select>
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="space-y-2">
                            <Label for="tx_type">Action</Label>
                            <select
                                id="tx_type"
                                v-model="txForm.type"
                                class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
                            >
                                <option
                                    v-if="can('inventory.receive')"
                                    value="receipt"
                                >
                                    Stock Received (+)
                                </option>
                                <option
                                    v-if="can('inventory.issue')"
                                    value="issue"
                                >
                                    Give to Pen (-)
                                </option>
                                <option
                                    v-if="can('inventory.receive')"
                                    value="return"
                                >
                                    Return to Store (+)
                                </option>
                                <option value="wastage">
                                    Spoiled / Lost (-)
                                </option>
                                <option value="adjustment">
                                    Stock Correction
                                </option>
                            </select>
                        </div>
                        <div class="space-y-2">
                            <Label for="tx_date">Date</Label>
                            <Input
                                id="tx_date"
                                v-model="txForm.transaction_date"
                                type="date"
                                required
                            />
                        </div>
                        <div class="space-y-2">
                            <Label for="tx_qty">Quantity</Label>
                            <Input
                                id="tx_qty"
                                v-model="txForm.input_quantity"
                                type="number"
                                step="0.01"
                                required
                            />
                            <InputError
                                :message="txForm.errors.input_quantity"
                            />
                        </div>
                        <div class="space-y-2">
                            <Label for="tx_unit">Unit</Label>
                            <select
                                id="tx_unit"
                                v-model="txForm.input_unit"
                                class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
                            >
                                <option value="bag_25kg">25 kg Bag</option>
                                <option value="bag_50kg">50 kg Bag</option>
                                <option value="kg">Kilogram (kg)</option>
                                <option value="dose">Dose</option>
                                <option value="unit">Unit</option>
                            </select>
                        </div>
                    </div>
                    <div class="space-y-2">
                        <Label for="tx_reason">Note / Reason</Label>
                        <Input
                            id="tx_reason"
                            v-model="txForm.reason"
                            placeholder="Required for corrections or spoiled stock"
                        />
                        <InputError :message="txForm.errors.reason" />
                    </div>
                    <DialogFooter class="gap-2 sm:gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            @click="txModalOpen = false"
                            >Cancel</Button
                        >
                        <Button type="submit" :disabled="txForm.processing"
                            >Save Stock Move</Button
                        >
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </PageContainer>
</template>
