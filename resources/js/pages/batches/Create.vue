<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import PageContainer from '@/components/pfims/PageContainer.vue';
import PageHeader from '@/components/pfims/PageHeader.vue';
import SectionCard from '@/components/pfims/SectionCard.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { dashboard } from '@/routes';
import batchesRoutes from '@/routes/batches';
import type { FarmSummary } from '@/types';

type PenOption = {
    id: number;
    farm_id: number;
    code: string;
    name: string;
    type: string;
    capacity: number;
    current_population: number;
    available_capacity: number;
};

const props = defineProps<{
    farms: FarmSummary[];
    pens: PenOption[];
    suppliers: Array<{ id: number; name: string }>;
    stages: Array<{ value: string; label: string }>;
    defaultFarmId: number | null;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Poultry Batches', href: batchesRoutes.index() },
            { title: 'Register Batch', href: batchesRoutes.create() },
        ],
    },
});

const today = new Date().toISOString().slice(0, 10);

const form = useForm({
    origin_farm_id: props.defaultFarmId
        ? String(props.defaultFarmId)
        : props.farms[0]?.id
          ? String(props.farms[0].id)
          : '',
    supplier_id: '',
    pen_id: '',
    breed: 'ISA Brown',
    hatch_date: today,
    arrival_date: today,
    ordered_quantity: '',
    initial_quantity: '2800',
    unit_cost: '0',
    quantity_variance_reason: '',
    brooding_start_date: today,
    expected_transfer_date: '',
    stage: 'brooding',
    arrival_notes: '',
});

const farmPens = computed(() =>
    props.pens.filter(
        (pen) => String(pen.farm_id) === String(form.origin_farm_id),
    ),
);

const hasVariance = computed(() => {
    const ordered = Number(form.ordered_quantity);
    const received = Number(form.initial_quantity);

    return form.ordered_quantity !== '' && ordered > 0 && ordered !== received;
});

watch(
    () => form.origin_farm_id,
    () => {
        form.pen_id = '';
    },
);

function submit(): void {
    form.post(batchesRoutes.store.url());
}
</script>

<template>
    <Head title="Register Poultry Batch" />

    <PageContainer narrow>
        <PageHeader
            title="Add New Bird Batch"
            subtitle="Enter chick arrival details, hatch date, and starting pen or farm."
        >
            <template #actions>
                <Button as-child variant="outline">
                    <Link :href="batchesRoutes.index()">Back to Batches</Link>
                </Button>
            </template>
        </PageHeader>

        <SectionCard title="Batch Details">
            <form class="space-y-5" @submit.prevent="submit">
                <div class="grid gap-5 sm:grid-cols-2">
                    <div class="space-y-2">
                        <Label for="origin_farm_id"
                            >Receiving Farm
                            <span class="text-destructive">*</span></Label
                        >
                        <select
                            id="origin_farm_id"
                            v-model="form.origin_farm_id"
                            class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm shadow-xs outline-none focus:border-ring"
                            required
                        >
                            <option value="" disabled>Select farm</option>
                            <option
                                v-for="farm in farms"
                                :key="farm.id"
                                :value="String(farm.id)"
                            >
                                {{ farm.name }} ({{ farm.code }})
                            </option>
                        </select>
                        <InputError :message="form.errors.origin_farm_id" />
                    </div>

                    <div class="space-y-2">
                        <Label for="pen_id"
                            >Initial Pen (Optional for Farm-Level
                            Brooding)</Label
                        >
                        <select
                            id="pen_id"
                            v-model="form.pen_id"
                            class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm shadow-xs outline-none focus:border-ring"
                        >
                            <option value="">
                                Farm-level brooding (assign pen later)
                            </option>
                            <option
                                v-for="pen in farmPens"
                                :key="pen.id"
                                :value="String(pen.id)"
                            >
                                {{ pen.name }} ({{ pen.code }}) —
                                {{ pen.available_capacity.toLocaleString() }}
                                free
                            </option>
                        </select>
                        <InputError :message="form.errors.pen_id" />
                    </div>

                    <div class="space-y-2">
                        <Label for="supplier_id"
                            >Chick Supplier (Optional)</Label
                        >
                        <select
                            id="supplier_id"
                            v-model="form.supplier_id"
                            class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm shadow-xs outline-none focus:border-ring"
                        >
                            <option value="">Not specified</option>
                            <option
                                v-for="supplier in suppliers"
                                :key="supplier.id"
                                :value="String(supplier.id)"
                            >
                                {{ supplier.name }}
                            </option>
                        </select>
                        <InputError :message="form.errors.supplier_id" />
                    </div>

                    <div class="space-y-2">
                        <Label for="breed">Breed / Strain</Label>
                        <Input
                            id="breed"
                            v-model="form.breed"
                            placeholder="e.g. ISA Brown"
                        />
                        <InputError :message="form.errors.breed" />
                    </div>

                    <div class="space-y-2">
                        <Label for="hatch_date"
                            >Hatch Date (For Age in Weeks)
                            <span class="text-destructive">*</span></Label
                        >
                        <Input
                            id="hatch_date"
                            v-model="form.hatch_date"
                            type="date"
                            required
                        />
                        <InputError :message="form.errors.hatch_date" />
                    </div>

                    <div class="space-y-2">
                        <Label for="arrival_date"
                            >Arrival Date
                            <span class="text-destructive">*</span></Label
                        >
                        <Input
                            id="arrival_date"
                            v-model="form.arrival_date"
                            type="date"
                            required
                        />
                        <InputError :message="form.errors.arrival_date" />
                    </div>

                    <div class="space-y-2">
                        <Label for="ordered_quantity">Ordered Quantity</Label>
                        <Input
                            id="ordered_quantity"
                            v-model="form.ordered_quantity"
                            type="number"
                            min="1"
                            placeholder="Optional"
                        />
                        <InputError :message="form.errors.ordered_quantity" />
                    </div>

                    <div class="space-y-2">
                        <Label for="initial_quantity"
                            >Chicks Received
                            <span class="text-destructive">*</span></Label
                        >
                        <Input
                            id="initial_quantity"
                            v-model="form.initial_quantity"
                            type="number"
                            min="1"
                            required
                        />
                        <InputError :message="form.errors.initial_quantity" />
                    </div>

                    <div v-if="hasVariance" class="space-y-2 sm:col-span-2">
                        <Label for="quantity_variance_reason"
                            >Quantity Variance Explanation</Label
                        >
                        <Input
                            id="quantity_variance_reason"
                            v-model="form.quantity_variance_reason"
                            placeholder="Explain difference between ordered and received quantity..."
                        />
                        <InputError
                            :message="form.errors.quantity_variance_reason"
                        />
                    </div>

                    <div class="space-y-2">
                        <Label for="unit_cost">Unit Cost per Chick (₦)</Label>
                        <Input
                            id="unit_cost"
                            v-model="form.unit_cost"
                            type="number"
                            step="0.01"
                            min="0"
                        />
                        <InputError :message="form.errors.unit_cost" />
                    </div>

                    <div class="space-y-2">
                        <Label for="stage">Initial Stage</Label>
                        <select
                            id="stage"
                            v-model="form.stage"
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
                        <InputError :message="form.errors.stage" />
                    </div>

                    <div class="space-y-2">
                        <Label for="brooding_start_date"
                            >Brooding Start Date</Label
                        >
                        <Input
                            id="brooding_start_date"
                            v-model="form.brooding_start_date"
                            type="date"
                        />
                        <InputError
                            :message="form.errors.brooding_start_date"
                        />
                    </div>

                    <div class="space-y-2">
                        <Label for="expected_transfer_date"
                            >Expected Transfer Date</Label
                        >
                        <Input
                            id="expected_transfer_date"
                            v-model="form.expected_transfer_date"
                            type="date"
                        />
                        <InputError
                            :message="form.errors.expected_transfer_date"
                        />
                    </div>

                    <div class="space-y-2 sm:col-span-2">
                        <Label for="arrival_notes">Arrival Observations</Label>
                        <textarea
                            id="arrival_notes"
                            v-model="form.arrival_notes"
                            rows="3"
                            class="w-full rounded-md border border-input bg-background px-3 py-2 text-sm shadow-xs outline-none focus:border-ring"
                        />
                        <InputError :message="form.errors.arrival_notes" />
                    </div>
                </div>

                <div
                    class="flex items-center justify-end gap-3 border-t border-border/70 pt-4"
                >
                    <Button as-child type="button" variant="outline">
                        <Link :href="batchesRoutes.index()">Cancel</Link>
                    </Button>
                    <Button type="submit" :disabled="form.processing">
                        {{
                            form.processing
                                ? 'Registering...'
                                : 'Register Batch'
                        }}
                    </Button>
                </div>
            </form>
        </SectionCard>
    </PageContainer>
</template>
