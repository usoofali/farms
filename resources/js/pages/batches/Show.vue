<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    AlertTriangle,
    ArrowRightLeft,
    Bird,
    Calendar,
    HeartPulse,
    Lock,
    ShieldCheck,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import ConfirmModal from '@/components/pfims/ConfirmModal.vue';
import EmptyState from '@/components/pfims/EmptyState.vue';
import PageContainer from '@/components/pfims/PageContainer.vue';
import PageHeader from '@/components/pfims/PageHeader.vue';
import SectionCard from '@/components/pfims/SectionCard.vue';
import StatCard from '@/components/pfims/StatCard.vue';
import StatusBadge from '@/components/pfims/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useConfirm } from '@/composables/useConfirm';
import { usePermission } from '@/composables/usePermission';
import { dashboard } from '@/routes';
import batchesRoutes from '@/routes/batches';
import cyclesRoutes from '@/routes/cycles';
import mortalityRoutes from '@/routes/mortality';

type AllocationRow = {
    id: number;
    farm_id: number;
    farm_name: string;
    pen_id: number | null;
    pen_name: string;
    initial_quantity: number;
    current_population: number;
    allocated_at: string;
    status: string;
};

type PenOption = {
    id: number;
    farm_id: number;
    farm_name: string;
    code: string;
    name: string;
    capacity: number;
    current_population: number;
    available_capacity: number;
    has_other_batches: boolean;
};

const props = defineProps<{
    batch: {
        id: number;
        batch_code: string;
        origin_farm_name: string;
        supplier_name: string;
        breed: string;
        hatch_date: string;
        arrival_date: string;
        brooding_start_date: string;
        expected_transfer_date: string | null;
        age_weeks: number;
        age_label: string;
        ordered_quantity: number | null;
        initial_quantity: number;
        current_population: number;
        unit_cost: string;
        total_cost: string;
        quantity_variance_reason: string | null;
        arrival_notes: string | null;
        stage: string;
        stage_label: string;
        recorded_by: string;
        survival_rate_pct: number;
        cumulative_mortality_rate_pct: number;
        natural_deaths: number;
        culled_total: number;
        disposed_total: number;
    };
    activeCycle: {
        id: number;
        cycle_code: string;
        status: string;
        start_date: string;
        laying_start_date: string | null;
        end_date: string | null;
        closed_at: string | null;
        closed_by_name: string | null;
        closure_notes: string | null;
    } | null;
    allocations: AllocationRow[];
    transfers: Array<{
        id: number;
        transfer_date: string;
        from_location: string;
        to_location: string;
        quantity: number;
        capacity_override: boolean;
        override_reason: string | null;
        recorded_by: string;
    }>;
    broodingLogs: Array<{
        id: number;
        log_date: string;
        observation: string;
        temperature_notes: string | null;
        recorded_by: string;
    }>;
    mortalityRecords: Array<{
        id: number;
        record_date: string;
        type: string;
        type_label: string;
        quantity: number;
        location: string;
        reason: string | null;
        recorded_by: string;
    }>;
    disposals: Array<{
        id: number;
        disposal_date: string;
        method: string;
        method_label: string;
        quantity: number;
        total_amount: string | null;
        customer_name: string | null;
        reason: string;
        recorded_by: string;
    }>;
    availablePens: PenOption[];
    customers: Array<{ id: number; name: string }>;
    stages: Array<{ value: string; label: string }>;
    disposalMethods: Array<{ value: string; label: string }>;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Poultry Batches', href: batchesRoutes.index() },
            { title: 'Batch Traceability', href: '#' },
        ],
    },
});

const { can } = usePermission();
const {
    state: confirmState,
    confirm,
    submit: confirmSubmit,
    close: confirmClose,
} = useConfirm();

const activeTab = ref<
    'allocations' | 'brooding' | 'mortality' | 'disposals' | 'timeline'
>('allocations');
const today = new Date().toISOString().slice(0, 10);

const activeAllocations = computed(() =>
    props.allocations.filter(
        (a) => a.status === 'active' && a.current_population > 0,
    ),
);

// Stage Update Form
const stageForm = useForm({
    stage: props.batch.stage,
    laying_start_date: props.activeCycle?.laying_start_date ?? today,
});

function updateStage(): void {
    stageForm.patch(batchesRoutes.updateStage.url(props.batch.id), {
        preserveScroll: true,
    });
}

// Transfer Form
const transferForm = useForm({
    from_allocation_id: activeAllocations.value[0]?.id
        ? String(activeAllocations.value[0].id)
        : '',
    to_pen_id: '',
    transfer_date: today,
    quantity: '',
    capacity_override: false,
    override_reason: '',
    notes: '',
});

const selectedDestPen = computed(() =>
    props.availablePens.find(
        (p) => String(p.id) === String(transferForm.to_pen_id),
    ),
);

const exceedsCapacity = computed(() => {
    if (!selectedDestPen.value || !transferForm.quantity) {
        return false;
    }

    return (
        Number(transferForm.quantity) > selectedDestPen.value.available_capacity
    );
});

function submitTransfer(): void {
    transferForm.post(batchesRoutes.transfer.url(props.batch.id), {
        preserveScroll: true,
        onSuccess: () => {
            transferForm.reset(
                'to_pen_id',
                'quantity',
                'capacity_override',
                'override_reason',
                'notes',
            );
        },
    });
}

// Brooding Form
const broodingForm = useForm({
    log_date: today,
    observation: '',
    temperature_notes: '',
});

function submitBrooding(): void {
    broodingForm.post(batchesRoutes.broodingLogs.store.url(props.batch.id), {
        preserveScroll: true,
        onSuccess: () => broodingForm.reset('observation', 'temperature_notes'),
    });
}

// Mortality Form
const mortalityForm = useForm({
    flock_allocation_id: activeAllocations.value[0]?.id
        ? String(activeAllocations.value[0].id)
        : '',
    record_date: today,
    type: 'mortality',
    quantity: '',
    reason: '',
    notes: '',
});

function submitMortality(): void {
    mortalityForm.post(mortalityRoutes.store.url(), {
        preserveScroll: true,
        onSuccess: () => mortalityForm.reset('quantity', 'reason', 'notes'),
    });
}

// Disposal Form
const disposalForm = useForm({
    flock_allocation_id: activeAllocations.value[0]?.id
        ? String(activeAllocations.value[0].id)
        : '',
    disposal_date: today,
    method: 'spent_layer_sale',
    quantity: '',
    unit_price: '',
    customer_id: '',
    reason: '',
});

function submitDisposal(): void {
    disposalForm.post(batchesRoutes.dispose.url(props.batch.id), {
        preserveScroll: true,
        onSuccess: () =>
            disposalForm.reset(
                'quantity',
                'unit_price',
                'customer_id',
                'reason',
            ),
    });
}

function requestCycleClose(): void {
    if (!props.activeCycle) {
        return;
    }

    const cycleId = props.activeCycle.id;
    confirm({
        title: 'Close Production Cycle',
        message: `Close cycle ${props.activeCycle.cycle_code}? All live birds must be disposed/transferred before closing.`,
        confirmLabel: 'Close Cycle',
        variant: 'warning',
        requireReason: true,
        reasonLabel: 'Closure Notes',
        reasonPlaceholder:
            'Summarize final cycle notes and pen preparation status...',
        onConfirm: async (notes) => {
            await new Promise<void>((resolve) => {
                router.post(
                    cyclesRoutes.close.url(cycleId),
                    { closure_notes: notes },
                    { preserveScroll: true, onFinish: () => resolve() },
                );
            });
        },
    });
}
</script>

<template>
    <Head :title="`Batch ${batch.batch_code}`" />

    <PageContainer>
        <PageHeader
            :title="`Batch ${batch.batch_code}`"
            :subtitle="`${batch.breed} · Origin: ${batch.origin_farm_name} · Arrived ${batch.arrival_date}`"
        >
            <template #actions>
                <StatusBadge :status="batch.stage" :label="batch.stage_label" />
                <Button as-child variant="outline" size="sm">
                    <Link :href="batchesRoutes.index()">All Batches</Link>
                </Button>
                <Button
                    v-if="
                        activeCycle &&
                        activeCycle.status !== 'closed' &&
                        can('batches.close-cycle')
                    "
                    type="button"
                    variant="accent"
                    size="sm"
                    @click="requestCycleClose"
                >
                    <Lock class="size-4" />
                    Close Cycle
                </Button>
            </template>
        </PageHeader>

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <StatCard
                label="Live Population"
                :value="batch.current_population.toLocaleString()"
                :hint="`Initial: ${batch.initial_quantity.toLocaleString()} birds`"
                :icon="Bird"
                tone="emerald"
            />
            <StatCard
                label="Flock Age"
                :value="`${batch.age_weeks} Weeks`"
                :hint="`${batch.age_label} (Hatch: ${batch.hatch_date})`"
                :icon="Calendar"
                tone="amber"
            />
            <StatCard
                label="Survival Rate"
                :value="`${batch.survival_rate_pct}%`"
                :hint="`Disposed/Sold: ${batch.disposed_total.toLocaleString()}`"
                :icon="ShieldCheck"
                tone="slate"
            />
            <StatCard
                label="Cumulative Mortality"
                :value="`${batch.cumulative_mortality_rate_pct}%`"
                :hint="`Deaths: ${batch.natural_deaths.toLocaleString()} · Culled: ${batch.culled_total.toLocaleString()}`"
                :icon="HeartPulse"
                tone="rose"
            />
        </div>

        <div class="flex flex-wrap gap-2 border-b border-border/80 pb-3">
            <Button
                v-for="tab in [
                    { key: 'allocations', label: 'Allocations & Transfers' },
                    {
                        key: 'brooding',
                        label: `Brooding Logs (${broodingLogs.length})`,
                    },
                    {
                        key: 'mortality',
                        label: `Mortality & Culling (${mortalityRecords.length})`,
                    },
                    {
                        key: 'disposals',
                        label: `Disposal & Spent Layers (${disposals.length})`,
                    },
                    { key: 'timeline', label: 'Batch History' },
                ]"
                :key="tab.key"
                type="button"
                size="sm"
                :variant="activeTab === tab.key ? 'default' : 'outline'"
                @click="activeTab = tab.key as typeof activeTab"
            >
                {{ tab.label }}
            </Button>
        </div>

        <!-- TAB 1: ALLOCATIONS & TRANSFERS -->
        <div
            v-if="activeTab === 'allocations'"
            class="grid gap-6 lg:grid-cols-2"
        >
            <SectionCard
                title="Where the Birds Are"
                description="Current live birds in each farm and pen."
            >
                <EmptyState
                    v-if="allocations.length === 0"
                    title="No birds placed yet"
                    message="No pens or brooding groups found for this batch."
                />
                <div v-else class="space-y-3">
                    <div
                        v-for="alloc in allocations"
                        :key="alloc.id"
                        class="flex items-center justify-between gap-3 rounded-lg border border-border/80 bg-muted/20 p-3.5"
                    >
                        <div>
                            <p class="text-sm font-semibold text-foreground">
                                {{ alloc.pen_name }}
                            </p>
                            <p class="text-xs text-muted-foreground">
                                {{ alloc.farm_name }} · Allocated
                                {{ alloc.allocated_at }}
                            </p>
                        </div>
                        <div class="text-right">
                            <p class="text-base font-bold text-foreground">
                                {{ alloc.current_population.toLocaleString() }}
                            </p>
                            <StatusBadge :status="alloc.status" />
                        </div>
                    </div>
                </div>

                <div
                    v-if="can('batches.update') && batch.stage !== 'closed'"
                    class="mt-5 border-t border-border/70 pt-4"
                >
                    <form
                        class="flex flex-wrap items-end gap-3"
                        @submit.prevent="updateStage"
                    >
                        <div class="min-w-[180px] flex-1 space-y-1.5">
                            <Label for="stage-select">Update Bird Stage</Label>
                            <select
                                id="stage-select"
                                v-model="stageForm.stage"
                                class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm shadow-xs outline-none focus:border-ring"
                            >
                                <option
                                    v-for="s in stages"
                                    :key="s.value"
                                    :value="s.value"
                                >
                                    {{ s.label }}
                                </option>
                            </select>
                        </div>
                        <Button
                            type="submit"
                            size="sm"
                            :disabled="stageForm.processing"
                        >
                            Update Stage
                        </Button>
                    </form>
                </div>
            </SectionCard>

            <SectionCard
                v-if="can('batches.transfer') && activeAllocations.length > 0"
                title="Move Birds to a Pen"
                description="Move birds from brooding into a pen or between farms."
            >
                <form class="space-y-4" @submit.prevent="submitTransfer">
                    <div class="space-y-2">
                        <Label for="from_allocation_id">Move From</Label>
                        <select
                            id="from_allocation_id"
                            v-model="transferForm.from_allocation_id"
                            class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm shadow-xs outline-none focus:border-ring"
                            required
                        >
                            <option
                                v-for="alloc in activeAllocations"
                                :key="alloc.id"
                                :value="String(alloc.id)"
                            >
                                {{ alloc.farm_name }} · {{ alloc.pen_name }} ({{
                                    alloc.current_population.toLocaleString()
                                }}
                                birds)
                            </option>
                        </select>
                        <InputError
                            :message="transferForm.errors.from_allocation_id"
                        />
                    </div>

                    <div class="space-y-2">
                        <Label for="to_pen_id">Destination Pen</Label>
                        <select
                            id="to_pen_id"
                            v-model="transferForm.to_pen_id"
                            class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm shadow-xs outline-none focus:border-ring"
                            required
                        >
                            <option value="" disabled>
                                Select destination pen
                            </option>
                            <option
                                v-for="pen in availablePens"
                                :key="pen.id"
                                :value="String(pen.id)"
                            >
                                {{ pen.farm_name }} — {{ pen.name }} ({{
                                    pen.available_capacity.toLocaleString()
                                }}
                                free)
                            </option>
                        </select>
                        <InputError :message="transferForm.errors.to_pen_id" />
                    </div>

                    <div
                        v-if="selectedDestPen?.has_other_batches"
                        class="flex items-start gap-2.5 rounded-lg border border-amber-300 bg-amber-50 p-3 text-xs text-amber-900 dark:border-amber-800 dark:bg-amber-950/50 dark:text-amber-200"
                    >
                        <AlertTriangle class="mt-0.5 size-4 shrink-0" />
                        <span>
                            <strong>Note:</strong>
                            {{ selectedDestPen.name }} already has birds from
                            another batch. Keep records separate for each group.
                        </span>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="space-y-2">
                            <Label for="transfer_date">Transfer Date</Label>
                            <Input
                                id="transfer_date"
                                v-model="transferForm.transfer_date"
                                type="date"
                                required
                            />
                            <InputError
                                :message="transferForm.errors.transfer_date"
                            />
                        </div>
                        <div class="space-y-2">
                            <Label for="transfer_qty">Quantity</Label>
                            <Input
                                id="transfer_qty"
                                v-model="transferForm.quantity"
                                type="number"
                                min="1"
                                required
                            />
                            <InputError
                                :message="transferForm.errors.quantity"
                            />
                        </div>
                    </div>

                    <div
                        v-if="exceedsCapacity"
                        class="space-y-3 rounded-lg border border-rose-300 bg-rose-50 p-3.5 text-xs text-rose-900 dark:border-rose-800 dark:bg-rose-950/40 dark:text-rose-200"
                    >
                        <label class="flex items-center gap-2 font-semibold">
                            <input
                                v-model="transferForm.capacity_override"
                                type="checkbox"
                                class="size-4 rounded"
                            />
                            <span>
                                {{
                                    can('pens.override-capacity')
                                        ? 'Override pen capacity limit'
                                        : 'Request Manager approval for capacity override'
                                }}
                            </span>
                        </label>
                        <div
                            v-if="transferForm.capacity_override"
                            class="space-y-1.5"
                        >
                            <Label for="override_reason">Override Reason</Label>
                            <Input
                                id="override_reason"
                                v-model="transferForm.override_reason"
                                required
                            />
                            <InputError
                                :message="transferForm.errors.override_reason"
                            />
                        </div>
                    </div>

                    <div class="flex justify-end">
                        <Button
                            type="submit"
                            :disabled="transferForm.processing"
                        >
                            <ArrowRightLeft class="size-4" />
                            {{
                                transferForm.processing
                                    ? 'Transferring...'
                                    : 'Transfer Birds'
                            }}
                        </Button>
                    </div>
                </form>
            </SectionCard>
        </div>

        <!-- TAB 2: BROODING LOGS -->
        <div v-if="activeTab === 'brooding'" class="grid gap-6 lg:grid-cols-2">
            <SectionCard
                v-if="can('batches.update')"
                title="Add Brooding Observation"
            >
                <form class="space-y-4" @submit.prevent="submitBrooding">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="space-y-2">
                            <Label for="brooding_date">Date</Label>
                            <Input
                                id="brooding_date"
                                v-model="broodingForm.log_date"
                                type="date"
                                required
                            />
                        </div>
                        <div class="space-y-2">
                            <Label for="temp_notes"
                                >Brooder Temperature / Notes</Label
                            >
                            <Input
                                id="temp_notes"
                                v-model="broodingForm.temperature_notes"
                                placeholder="e.g. 32°C, active"
                            />
                        </div>
                    </div>
                    <div class="space-y-2">
                        <Label for="observation">Observation</Label>
                        <textarea
                            id="observation"
                            v-model="broodingForm.observation"
                            rows="3"
                            required
                            class="w-full rounded-md border border-input bg-background px-3 py-2 text-sm shadow-xs outline-none focus:border-ring"
                        />
                    </div>
                    <Button type="submit" :disabled="broodingForm.processing"
                        >Save Observation</Button
                    >
                </form>
            </SectionCard>

            <SectionCard title="Brooding History">
                <EmptyState
                    v-if="broodingLogs.length === 0"
                    title="No brooding logs yet"
                />
                <ul v-else class="divide-y divide-border/70">
                    <li
                        v-for="log in broodingLogs"
                        :key="log.id"
                        class="py-3 first:pt-0 last:pb-0"
                    >
                        <div
                            class="flex justify-between text-xs text-muted-foreground"
                        >
                            <span class="font-semibold text-foreground">{{
                                log.log_date
                            }}</span>
                            <span>{{ log.recorded_by }}</span>
                        </div>
                        <p class="mt-1 text-sm text-foreground">
                            {{ log.observation }}
                        </p>
                        <p
                            v-if="log.temperature_notes"
                            class="mt-0.5 text-xs text-muted-foreground"
                        >
                            Temp/Notes: {{ log.temperature_notes }}
                        </p>
                    </li>
                </ul>
            </SectionCard>
        </div>

        <!-- TAB 3: MORTALITY & CULLING -->
        <div v-if="activeTab === 'mortality'" class="grid gap-6 lg:grid-cols-2">
            <SectionCard
                v-if="can('mortality.create') && activeAllocations.length > 0"
                title="Record Dead or Removed Birds"
            >
                <form class="space-y-4" @submit.prevent="submitMortality">
                    <div class="space-y-2">
                        <Label for="mort_alloc">Bird Group / Pen</Label>
                        <select
                            id="mort_alloc"
                            v-model="mortalityForm.flock_allocation_id"
                            class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm shadow-xs outline-none focus:border-ring"
                            required
                        >
                            <option
                                v-for="alloc in activeAllocations"
                                :key="alloc.id"
                                :value="String(alloc.id)"
                            >
                                {{ alloc.farm_name }} · {{ alloc.pen_name }} ({{
                                    alloc.current_population.toLocaleString()
                                }}
                                live)
                            </option>
                        </select>
                    </div>
                    <div class="grid gap-4 sm:grid-cols-3">
                        <div class="space-y-2">
                            <Label for="mort_date">Date</Label>
                            <Input
                                id="mort_date"
                                v-model="mortalityForm.record_date"
                                type="date"
                                required
                            />
                        </div>
                        <div class="space-y-2">
                            <Label for="mort_type">Type</Label>
                            <select
                                id="mort_type"
                                v-model="mortalityForm.type"
                                class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm shadow-xs outline-none focus:border-ring"
                            >
                                <option value="mortality">Dead Birds</option>
                                <option value="culling">
                                    Removed (Culled)
                                </option>
                            </select>
                        </div>
                        <div class="space-y-2">
                            <Label for="mort_qty">Quantity</Label>
                            <Input
                                id="mort_qty"
                                v-model="mortalityForm.quantity"
                                type="number"
                                min="1"
                                required
                            />
                            <InputError
                                :message="mortalityForm.errors.quantity"
                            />
                        </div>
                    </div>
                    <div class="space-y-2">
                        <Label for="mort_reason">Reason / Observation</Label>
                        <Input
                            id="mort_reason"
                            v-model="mortalityForm.reason"
                            placeholder="Optional"
                        />
                    </div>
                    <Button type="submit" :disabled="mortalityForm.processing"
                        >Save Record</Button
                    >
                </form>
            </SectionCard>

            <SectionCard title="Mortality & Culling History">
                <EmptyState
                    v-if="mortalityRecords.length === 0"
                    title="No mortality recorded"
                />
                <ul v-else class="divide-y divide-border/70">
                    <li
                        v-for="m in mortalityRecords"
                        :key="m.id"
                        class="flex items-center justify-between gap-3 py-3 first:pt-0 last:pb-0"
                    >
                        <div>
                            <div class="flex items-center gap-2">
                                <StatusBadge
                                    :status="
                                        m.type === 'culling'
                                            ? 'under_development'
                                            : 'rejected'
                                    "
                                    :label="m.type_label"
                                />
                                <span class="text-xs font-semibold">{{
                                    m.record_date
                                }}</span>
                            </div>
                            <p class="mt-1 text-xs text-muted-foreground">
                                {{ m.location }} ·
                                {{ m.reason || 'No reason noted' }}
                            </p>
                        </div>
                        <span class="text-base font-bold text-foreground"
                            >-{{ m.quantity }}</span
                        >
                    </li>
                </ul>
            </SectionCard>
        </div>

        <!-- TAB 4: DISPOSAL / SPENT LAYERS -->
        <div v-if="activeTab === 'disposals'" class="grid gap-6 lg:grid-cols-2">
            <SectionCard
                v-if="can('mortality.dispose') && activeAllocations.length > 0"
                title="Sell Old Layers or Remove Birds"
            >
                <form class="space-y-4" @submit.prevent="submitDisposal">
                    <div class="space-y-2">
                        <Label for="disp_alloc">Bird Group / Pen</Label>
                        <select
                            id="disp_alloc"
                            v-model="disposalForm.flock_allocation_id"
                            class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm shadow-xs outline-none focus:border-ring"
                            required
                        >
                            <option
                                v-for="alloc in activeAllocations"
                                :key="alloc.id"
                                :value="String(alloc.id)"
                            >
                                {{ alloc.farm_name }} · {{ alloc.pen_name }} ({{
                                    alloc.current_population.toLocaleString()
                                }}
                                live)
                            </option>
                        </select>
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="space-y-2">
                            <Label for="disp_date">Disposal Date</Label>
                            <Input
                                id="disp_date"
                                v-model="disposalForm.disposal_date"
                                type="date"
                                required
                            />
                        </div>
                        <div class="space-y-2">
                            <Label for="disp_method">Method</Label>
                            <select
                                id="disp_method"
                                v-model="disposalForm.method"
                                class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm shadow-xs outline-none focus:border-ring"
                            >
                                <option
                                    v-for="m in disposalMethods"
                                    :key="m.value"
                                    :value="m.value"
                                >
                                    {{ m.label }}
                                </option>
                            </select>
                        </div>
                        <div class="space-y-2">
                            <Label for="disp_qty">Quantity</Label>
                            <Input
                                id="disp_qty"
                                v-model="disposalForm.quantity"
                                type="number"
                                min="1"
                                required
                            />
                            <InputError
                                :message="disposalForm.errors.quantity"
                            />
                        </div>
                        <div class="space-y-2">
                            <Label for="disp_price"
                                >Unit Price (₦, Optional)</Label
                            >
                            <Input
                                id="disp_price"
                                v-model="disposalForm.unit_price"
                                type="number"
                                step="0.01"
                                min="0"
                            />
                        </div>
                    </div>
                    <div class="space-y-2">
                        <Label for="disp_reason"
                            >Reason / Details
                            <span class="text-destructive">*</span></Label
                        >
                        <Input
                            id="disp_reason"
                            v-model="disposalForm.reason"
                            required
                            placeholder="e.g. End of laying cycle spent-layer sale"
                        />
                        <InputError :message="disposalForm.errors.reason" />
                    </div>
                    <Button type="submit" :disabled="disposalForm.processing"
                        >Record Disposal</Button
                    >
                </form>
            </SectionCard>

            <SectionCard title="Disposal History">
                <EmptyState
                    v-if="disposals.length === 0"
                    title="No disposals recorded"
                />
                <ul v-else class="divide-y divide-border/70">
                    <li
                        v-for="d in disposals"
                        :key="d.id"
                        class="flex items-center justify-between gap-3 py-3 first:pt-0 last:pb-0"
                    >
                        <div>
                            <p class="text-sm font-semibold text-foreground">
                                {{ d.method_label }} · {{ d.disposal_date }}
                            </p>
                            <p class="text-xs text-muted-foreground">
                                {{ d.reason }}
                            </p>
                        </div>
                        <div class="text-right">
                            <p class="font-bold text-foreground">
                                {{ d.quantity.toLocaleString() }} birds
                            </p>
                            <p
                                v-if="d.total_amount"
                                class="text-xs text-muted-foreground"
                            >
                                ₦{{ Number(d.total_amount).toLocaleString() }}
                            </p>
                        </div>
                    </li>
                </ul>
            </SectionCard>
        </div>

        <!-- TAB 5: TRACEABILITY TIMELINE -->
        <SectionCard
            v-if="activeTab === 'timeline'"
            title="Batch History"
            description="Complete timeline from arrival to moves and closing."
        >
            <div class="space-y-4 text-sm">
                <div class="rounded-lg border border-border/80 bg-muted/20 p-4">
                    <p class="font-semibold text-foreground">
                        Batch Registered — {{ batch.arrival_date }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        {{ batch.initial_quantity.toLocaleString() }} birds
                        received at {{ batch.origin_farm_name }} (Supplier:
                        {{ batch.supplier_name }}, Recorded by:
                        {{ batch.recorded_by }})
                    </p>
                </div>

                <div
                    v-for="t in transfers"
                    :key="t.id"
                    class="rounded-lg border border-border/80 bg-card p-4"
                >
                    <p class="font-semibold text-foreground">
                        Transfer — {{ t.transfer_date }} ({{
                            t.quantity.toLocaleString()
                        }}
                        birds)
                    </p>
                    <p class="text-xs text-muted-foreground">
                        {{ t.from_location }} → {{ t.to_location }} · By
                        {{ t.recorded_by }}
                        <template v-if="t.capacity_override">
                            · Override: {{ t.override_reason }}</template
                        >
                    </p>
                </div>

                <div
                    v-if="activeCycle && activeCycle.status === 'closed'"
                    class="rounded-lg border border-emerald-300 bg-emerald-50 p-4 dark:border-emerald-800 dark:bg-emerald-950/40"
                >
                    <p class="font-semibold text-foreground">
                        Production Cycle Closed — {{ activeCycle.end_date }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        Closed by {{ activeCycle.closed_by_name }} ·
                        {{ activeCycle.closure_notes || 'Cycle completed' }}
                    </p>
                </div>
            </div>
        </SectionCard>

        <ConfirmModal
            v-model:open="confirmState.open"
            v-model:reason="confirmState.reason"
            :title="confirmState.title"
            :message="confirmState.message"
            :confirm-label="confirmState.confirmLabel"
            :variant="confirmState.variant"
            :loading="confirmState.loading"
            :require-reason="confirmState.requireReason"
            :reason-label="confirmState.reasonLabel"
            :reason-placeholder="confirmState.reasonPlaceholder"
            :reason-error="confirmState.reasonError"
            @confirm="confirmSubmit"
            @cancel="confirmClose"
        />
    </PageContainer>
</template>
