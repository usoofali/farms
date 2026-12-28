<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import {
    Bird,
    ClipboardCheck,
    Egg,
    HeartPulse,
    Package,
    Pill,
} from '@lucide/vue';
import { computed, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import EmptyState from '@/components/pfims/EmptyState.vue';
import PageContainer from '@/components/pfims/PageContainer.vue';
import PageHeader from '@/components/pfims/PageHeader.vue';
import SectionCard from '@/components/pfims/SectionCard.vue';
import StatCard from '@/components/pfims/StatCard.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { dashboard } from '@/routes';
import dailyLogRoutes from '@/routes/daily-log';

type AllocationInfo = {
    id: number;
    batch_id: number;
    batch_code: string;
    age_weeks: number;
    age_label: string;
    stage: string;
    current_population: number;
};

type PenInfo = {
    id: number;
    farm_id: number;
    farm_name: string;
    code: string;
    name: string;
    current_population: number;
    allocations: AllocationInfo[];
};

type FeedItemOption = {
    id: number;
    farm_id: number;
    name: string;
    base_unit: string;
    default_pack_unit: string;
    pack_weight_kg: string | null;
    current_stock: string;
};

type EggGradeOption = {
    id: number;
    name: string;
    code: string;
    eggs_per_crate: number;
    is_saleable: boolean;
};

const props = defineProps<{
    pens: PenInfo[];
    feedItems: FeedItemOption[];
    eggGrades: EggGradeOption[];
    today: string;
    initialUuid: string;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Daily Pen Log', href: dailyLogRoutes.create() },
        ],
    },
});

const form = useForm({
    daily_log_uuid: props.initialUuid,
    pen_id: props.pens[0]?.id ? String(props.pens[0].id) : '',
    flock_allocation_id:
        props.pens[0]?.allocations.length === 1
            ? String(props.pens[0].allocations[0].id)
            : '',
    log_date: props.today,
    eggs: props.eggGrades.map((g) => ({
        egg_grade_id: g.id,
        crates: 0,
        loose_eggs: 0,
    })),
    mortality_quantity: '0',
    mortality_type: 'mortality',
    mortality_reason: '',
    feed_item_id: '',
    feed_quantity: '',
    feed_unit: 'bag_25kg',
    split_feed_across_pen: false,
    medication_name: '',
    medication_dosage: '',
    medication_cost: '',
    notes: '',
});

const selectedPen = computed(() =>
    props.pens.find((p) => String(p.id) === String(form.pen_id)),
);

const penAllocations = computed(() => selectedPen.value?.allocations ?? []);
const hasMultipleBatches = computed(() => penAllocations.value.length > 1);

const selectedAllocation = computed(() => {
    if (penAllocations.value.length === 1) {
        return penAllocations.value[0];
    }

    return penAllocations.value.find(
        (a) => String(a.id) === String(form.flock_allocation_id),
    );
});

const farmFeedItems = computed(() => {
    if (!selectedPen.value) {
        return [];
    }

    return props.feedItems.filter(
        (item) => item.farm_id === selectedPen.value?.farm_id,
    );
});

watch(
    () => form.pen_id,
    () => {
        const allocs = penAllocations.value;
        form.flock_allocation_id =
            allocs.length === 1 ? String(allocs[0].id) : '';
        const stillValid = farmFeedItems.value.some(
            (item) => String(item.id) === String(form.feed_item_id),
        );
        if (!stillValid) {
            form.feed_item_id = '';
        }
    },
);

watch(
    () => form.feed_item_id,
    (newId) => {
        const item = farmFeedItems.value.find(
            (i) => String(i.id) === String(newId),
        );
        if (item) {
            form.feed_unit = item.default_pack_unit;
        }
    },
);

const totalEggsCount = computed(() => {
    let sum = 0;

    for (const line of form.eggs) {
        const grade = props.eggGrades.find((g) => g.id === line.egg_grade_id);
        const perCrate = grade?.eggs_per_crate ?? 30;
        sum +=
            (Number(line.crates) || 0) * perCrate +
            (Number(line.loose_eggs) || 0);
    }

    return sum;
});

const totalCratesLabel = computed(() => (totalEggsCount.value / 30).toFixed(1));

const freshLine = computed(() => {
    const freshIds = new Set(
        props.eggGrades.filter((g) => g.is_saleable).map((g) => g.id),
    );

    return form.eggs.find((line) => freshIds.has(line.egg_grade_id));
});

const crackedLine = computed(() => {
    const crackedIds = new Set(
        props.eggGrades.filter((g) => !g.is_saleable).map((g) => g.id),
    );

    return form.eggs.find((line) => crackedIds.has(line.egg_grade_id));
});

const liveBirdsInGroup = computed(
    () =>
        selectedAllocation.value?.current_population ??
        selectedPen.value?.current_population ??
        0,
);

const productionPct = computed(() => {
    if (liveBirdsInGroup.value <= 0) {
        return '0.0';
    }

    return ((totalEggsCount.value / liveBirdsInGroup.value) * 100).toFixed(1);
});

const remainingBirds = computed(() => {
    const dead = Math.max(0, Number(form.mortality_quantity) || 0);

    return Math.max(0, liveBirdsInGroup.value - dead);
});

const feedKgPreview = computed(() => {
    const qty = Number(form.feed_quantity) || 0;
    if (qty <= 0) {
        return 0;
    }

    if (form.feed_unit === 'bag_25kg') {
        return qty * 25;
    }

    if (form.feed_unit === 'bag_50kg') {
        return qty * 50;
    }

    return qty;
});

watch(
    () => props.initialUuid,
    (newUuid) => {
        if (newUuid) {
            form.daily_log_uuid = newUuid;
        }
    },
);

function submit(): void {
    form.post(dailyLogRoutes.store.url(), {
        preserveScroll: false,
        onSuccess: () => {
            form.reset(
                'mortality_quantity',
                'mortality_type',
                'mortality_reason',
                'feed_quantity',
                'split_feed_across_pen',
                'medication_name',
                'medication_dosage',
                'medication_cost',
                'notes',
            );
            form.eggs = props.eggGrades.map((g) => ({
                egg_grade_id: g.id,
                crates: 0,
                loose_eggs: 0,
            }));
            form.daily_log_uuid = props.initialUuid;
        },
    });
}
</script>

<template>
    <Head title="Daily Pen Log" />

    <PageContainer narrow>
        <PageHeader
            title="Daily Pen Log"
            subtitle="Enter today's production, feed consumed, mortality, and any drugs or vitamins for a pen in one place."
        />

        <EmptyState
            v-if="pens.length === 0"
            title="No active pens with live birds"
            message="Put birds into an active pen before filling out the daily pen log."
            :icon="ClipboardCheck"
        />

        <form v-else class="space-y-6" @submit.prevent="submit">
            <!-- 1. PEN & DATE -->
            <SectionCard title="1. Choose Pen & Date">
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="space-y-2">
                        <Label for="pen_id"
                            >Pen <span class="text-destructive">*</span></Label
                        >
                        <select
                            id="pen_id"
                            v-model="form.pen_id"
                            class="h-10 w-full rounded-lg border border-input bg-background px-3 text-sm font-medium shadow-xs outline-none focus:border-ring"
                            required
                        >
                            <option
                                v-for="pen in pens"
                                :key="pen.id"
                                :value="String(pen.id)"
                            >
                                {{ pen.name }} — {{ pen.farm_name }} ({{
                                    pen.current_population.toLocaleString()
                                }}
                                birds)
                            </option>
                        </select>
                        <InputError :message="form.errors.pen_id" />
                    </div>

                    <div class="space-y-2">
                        <Label for="log_date"
                            >Date <span class="text-destructive">*</span></Label
                        >
                        <Input
                            id="log_date"
                            v-model="form.log_date"
                            type="date"
                            required
                        />
                        <InputError :message="form.errors.log_date" />
                    </div>

                    <div
                        v-if="hasMultipleBatches"
                        class="space-y-2 sm:col-span-2"
                    >
                        <Label for="flock_allocation_id">
                            Which Bird Batch?
                            <span class="text-destructive">*</span>
                        </Label>
                        <select
                            id="flock_allocation_id"
                            v-model="form.flock_allocation_id"
                            class="h-10 w-full rounded-lg border border-amber-400 bg-amber-50/50 px-3 text-sm font-medium shadow-xs outline-none focus:border-ring dark:bg-amber-950/30"
                            required
                        >
                            <option value="" disabled>
                                This pen has multiple batches — select one
                            </option>
                            <option
                                v-for="alloc in penAllocations"
                                :key="alloc.id"
                                :value="String(alloc.id)"
                            >
                                {{ alloc.batch_code }} ({{
                                    alloc.current_population.toLocaleString()
                                }}
                                birds · {{ alloc.age_label }})
                            </option>
                        </select>
                        <InputError
                            :message="form.errors.flock_allocation_id"
                        />
                    </div>
                </div>

                <div
                    v-if="selectedAllocation"
                    class="mt-4 grid gap-3 sm:grid-cols-3"
                >
                    <StatCard
                        label="Live Birds"
                        :value="liveBirdsInGroup.toLocaleString()"
                        :hint="selectedAllocation.batch_code"
                        :icon="Bird"
                        tone="emerald"
                    />
                    <StatCard
                        label="Flock Age"
                        :value="`${selectedAllocation.age_weeks} Weeks`"
                        :hint="`${selectedAllocation.age_label} · ${selectedAllocation.stage}`"
                        tone="amber"
                    />
                    <StatCard
                        label="Production Today"
                        :value="`${productionPct}%`"
                        :hint="`${totalCratesLabel} crates (${totalEggsCount.toLocaleString()} eggs)`"
                        :icon="Egg"
                        tone="slate"
                    />
                </div>
            </SectionCard>

            <!-- 2. PRODUCTION -->
            <SectionCard
                title="2. Production"
                description="Enter the total number of eggs produced today (30 eggs per crate). Eggs are not sorted by size."
            >
                <div class="space-y-3">
                    <div
                        v-if="freshLine"
                        class="grid grid-cols-12 items-center gap-2 rounded-lg border border-border/70 bg-muted/15 p-3"
                    >
                        <div class="col-span-12 sm:col-span-4">
                            <p class="text-sm font-semibold text-foreground">
                                Fresh Eggs Produced
                            </p>
                            <p class="text-[11px] text-muted-foreground">
                                All good eggs combined (30 per crate)
                            </p>
                        </div>

                        <div class="col-span-6 sm:col-span-4">
                            <Label
                                for="fresh-crates"
                                class="text-[11px] text-muted-foreground"
                                >Crates</Label
                            >
                            <Input
                                id="fresh-crates"
                                v-model.number="freshLine.crates"
                                type="number"
                                min="0"
                                placeholder="0"
                            />
                        </div>

                        <div class="col-span-6 sm:col-span-4">
                            <Label
                                for="fresh-loose"
                                class="text-[11px] text-muted-foreground"
                                >Pieces (Single Eggs)</Label
                            >
                            <Input
                                id="fresh-loose"
                                v-model.number="freshLine.loose_eggs"
                                type="number"
                                min="0"
                                placeholder="0"
                            />
                        </div>
                    </div>

                    <div
                        v-if="crackedLine"
                        class="grid grid-cols-12 items-center gap-2 rounded-lg border border-border/70 bg-muted/15 p-3"
                    >
                        <div class="col-span-12 sm:col-span-4">
                            <p class="text-sm font-semibold text-foreground">
                                Cracked / Damaged Eggs (Optional)
                            </p>
                            <p class="text-[11px] text-muted-foreground">
                                Broken or cracked eggs found during collection
                            </p>
                        </div>

                        <div class="col-span-6 sm:col-span-4">
                            <Label
                                for="cracked-crates"
                                class="text-[11px] text-muted-foreground"
                                >Crates</Label
                            >
                            <Input
                                id="cracked-crates"
                                v-model.number="crackedLine.crates"
                                type="number"
                                min="0"
                                placeholder="0"
                            />
                        </div>

                        <div class="col-span-6 sm:col-span-4">
                            <Label
                                for="cracked-loose"
                                class="text-[11px] text-muted-foreground"
                                >Pieces (Single Eggs)</Label
                            >
                            <Input
                                id="cracked-loose"
                                v-model.number="crackedLine.loose_eggs"
                                type="number"
                                min="0"
                                placeholder="0"
                            />
                        </div>
                    </div>
                </div>
                <InputError
                    :message="
                        (form.errors as Record<string, string | undefined>)
                            .production_date
                    "
                    class="mt-2"
                />
            </SectionCard>

            <!-- 3. FEED CONSUMED -->
            <SectionCard
                title="3. Feed Consumed"
                description="Pick the feed type and enter how many bags or kg were consumed."
            >
                <div class="grid gap-4 sm:grid-cols-3">
                    <div class="space-y-2 sm:col-span-1">
                        <Label for="feed_item_id">Feed Type</Label>
                        <select
                            id="feed_item_id"
                            v-model="form.feed_item_id"
                            class="h-10 w-full rounded-lg border border-input bg-background px-3 text-sm shadow-xs outline-none focus:border-ring"
                        >
                            <option value="">No feed entered</option>
                            <option
                                v-for="item in farmFeedItems"
                                :key="item.id"
                                :value="String(item.id)"
                            >
                                {{ item.name }} ({{
                                    Number(item.current_stock).toLocaleString()
                                }}
                                kg left)
                            </option>
                        </select>
                        <InputError :message="form.errors.feed_item_id" />
                    </div>

                    <div class="space-y-2">
                        <Label for="feed_quantity">Quantity</Label>
                        <Input
                            id="feed_quantity"
                            v-model="form.feed_quantity"
                            type="number"
                            step="0.1"
                            min="0"
                            placeholder="0"
                        />
                        <InputError :message="form.errors.feed_quantity" />
                    </div>

                    <div class="space-y-2">
                        <Label for="feed_unit">Unit</Label>
                        <select
                            id="feed_unit"
                            v-model="form.feed_unit"
                            class="h-10 w-full rounded-lg border border-input bg-background px-3 text-sm shadow-xs outline-none focus:border-ring"
                        >
                            <option value="bag_25kg">25 kg Bags</option>
                            <option value="bag_50kg">50 kg Bags</option>
                            <option value="kg">Kilograms (kg)</option>
                        </select>
                    </div>
                </div>

                <div
                    v-if="feedKgPreview > 0"
                    class="mt-3 flex flex-wrap items-center justify-between gap-2 text-xs text-muted-foreground"
                >
                    <span
                        class="inline-flex items-center gap-1.5 font-semibold text-foreground"
                    >
                        <Package class="size-3.5 text-primary" />
                        Total feed weight:
                        {{ feedKgPreview.toLocaleString() }} kg
                    </span>

                    <label
                        v-if="hasMultipleBatches"
                        class="flex items-center gap-2 font-medium text-foreground"
                    >
                        <input
                            v-model="form.split_feed_across_pen"
                            type="checkbox"
                            class="size-4 rounded"
                        />
                        Share feed across all batches in this pen by bird count
                    </label>
                </div>
            </SectionCard>

            <!-- 4. MORTALITY -->
            <SectionCard title="4. Mortality">
                <div class="grid gap-4 sm:grid-cols-3">
                    <div class="space-y-2">
                        <Label for="mortality_quantity">Number of Birds</Label>
                        <Input
                            id="mortality_quantity"
                            v-model="form.mortality_quantity"
                            type="number"
                            min="0"
                        />
                        <InputError :message="form.errors.mortality_quantity" />
                    </div>

                    <div class="space-y-2">
                        <Label for="mortality_type">Type</Label>
                        <select
                            id="mortality_type"
                            v-model="form.mortality_type"
                            class="h-10 w-full rounded-lg border border-input bg-background px-3 text-sm shadow-xs outline-none focus:border-ring"
                        >
                            <option value="mortality">Dead Birds</option>
                            <option value="culling">Removed (Culled)</option>
                        </select>
                    </div>

                    <div class="space-y-2">
                        <Label for="mortality_reason">Reason (Optional)</Label>
                        <Input
                            id="mortality_reason"
                            v-model="form.mortality_reason"
                            placeholder="e.g. Heat"
                        />
                    </div>
                </div>

                <div
                    class="mt-3 flex items-center gap-2 text-xs font-medium text-muted-foreground"
                >
                    <HeartPulse class="size-4 text-rose-600" />
                    <span>
                        Birds left after today's entry:
                        <strong class="text-foreground">{{
                            remainingBirds.toLocaleString()
                        }}</strong>
                    </span>
                </div>
            </SectionCard>

            <!-- 5. DRUGS OR VITAMINS & NOTE -->
            <SectionCard
                title="5. Drugs or Vitamins"
                description="Fill this in only if birds took any drugs or vitamins today."
            >
                <div class="grid gap-4 sm:grid-cols-3">
                    <div class="space-y-2">
                        <Label
                            for="medication_name"
                            class="inline-flex items-center gap-1.5"
                        >
                            <Pill class="size-3.5 text-primary" /> Drug /
                            Vitamin Name
                        </Label>
                        <Input
                            id="medication_name"
                            v-model="form.medication_name"
                            placeholder="e.g. Multivitamin"
                        />
                    </div>

                    <div class="space-y-2">
                        <Label for="medication_dosage">How Much Given</Label>
                        <Input
                            id="medication_dosage"
                            v-model="form.medication_dosage"
                            placeholder="e.g. 200g in water"
                        />
                    </div>

                    <div class="space-y-2">
                        <Label for="medication_cost">Cost (₦, Optional)</Label>
                        <Input
                            id="medication_cost"
                            v-model="form.medication_cost"
                            type="number"
                            step="0.01"
                            min="0"
                        />
                    </div>
                </div>

                <div class="mt-4 space-y-2">
                    <Label for="notes">Note (Optional)</Label>
                    <textarea
                        id="notes"
                        v-model="form.notes"
                        rows="2"
                        placeholder="Any other note for the manager..."
                        class="w-full rounded-lg border border-input bg-background px-3 py-2 text-sm shadow-xs outline-none focus:border-ring"
                    />
                </div>

                <template #footer>
                    <div class="flex items-center justify-end gap-3">
                        <Button
                            type="submit"
                            size="lg"
                            :disabled="form.processing"
                        >
                            {{
                                form.processing
                                    ? 'Saving...'
                                    : 'Save Daily Pen Sheet'
                            }}
                        </Button>
                    </div>
                </template>
            </SectionCard>
        </form>
    </PageContainer>
</template>
