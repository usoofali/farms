<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Egg, MinusCircle, Plus } from '@lucide/vue';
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
import dailyLogRoutes from '@/routes/daily-log';
import eggsRoutes from '@/routes/eggs';
import type { FarmSummary, PaginatedData } from '@/types';

type EggRow = {
    id: number;
    production_date: string;
    farm_name: string;
    pen_name: string;
    batch_code: string;
    grade_name: string;
    is_saleable: boolean;
    quantity_eggs: number;
    crates: number;
    loose_eggs: number;
    recorded_by: string;
};

type GradeStock = {
    egg_grade_id: number;
    name: string;
    is_saleable: boolean;
    eggs_per_crate: number;
    total_eggs: number;
    crates: number;
    loose_eggs: number;
};

const props = defineProps<{
    productions: PaginatedData<EggRow>;
    stockByGrade: GradeStock[];
    farms: FarmSummary[];
    grades: Array<{ id: number; name: string; eggs_per_crate: number }>;
    writeOffTypes: Array<{ value: string; label: string }>;
    filters: {
        farm_id: number | null;
        egg_grade_id: number | null;
        per_page: number;
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Eggs & Store', href: eggsRoutes.index() },
        ],
    },
});

const { can } = usePermission();
const farmId = ref(
    props.filters.farm_id !== null ? String(props.filters.farm_id) : '',
);
const gradeId = ref(
    props.filters.egg_grade_id !== null
        ? String(props.filters.egg_grade_id)
        : '',
);
const writeOffOpen = ref(false);

const writeOffForm = useForm({
    farm_id: props.farms[0]?.id ? String(props.farms[0].id) : '',
    egg_grade_id: props.grades[0]?.id ? String(props.grades[0].id) : '',
    movement_date: new Date().toISOString().slice(0, 10),
    type: 'damaged_writeoff',
    crates: 0,
    loose_eggs: 0,
    reason: '',
});

const columns: DataTableColumn[] = [
    { key: 'production_date', label: 'Date' },
    { key: 'farm_name', label: 'Farm' },
    { key: 'pen_name', label: 'Pen' },
    { key: 'batch_code', label: 'Batch' },
    { key: 'grade_name', label: 'Egg Size' },
    { key: 'crates', label: 'Crates + Loose', align: 'right' },
    { key: 'recorded_by', label: 'Recorded By' },
];

function applyFilters(): void {
    router.get(
        eggsRoutes.index.url(),
        {
            farm_id: farmId.value || undefined,
            egg_grade_id: gradeId.value || undefined,
        },
        { preserveState: true, replace: true },
    );
}

function submitWriteOff(): void {
    writeOffForm.post(eggsRoutes.writeOff.url(), {
        preserveScroll: true,
        onSuccess: () => {
            writeOffOpen.value = false;
            writeOffForm.reset('crates', 'loose_eggs', 'reason');
        },
    });
}
</script>

<template>
    <Head title="Eggs & Store" />

    <PageContainer>
        <PageHeader
            title="Eggs & Egg Store"
            subtitle="See eggs collected by size and how many crates are in the store right now."
        >
            <template #actions>
                <Button v-if="can('daily-log.create')" as-child size="sm">
                    <Link :href="dailyLogRoutes.create()">
                        <Plus class="size-4" />
                        Enter Daily Pen Log
                    </Link>
                </Button>
                <Button
                    v-if="can('eggs.correct')"
                    type="button"
                    variant="outline"
                    size="sm"
                    @click="writeOffOpen = true"
                >
                    <MinusCircle class="size-4" />
                    Record Store Breakage
                </Button>
            </template>
        </PageHeader>

        <SectionCard
            title="Eggs Currently in Store"
            description="Available crates and loose eggs for each egg size."
        >
            <div class="grid gap-3 sm:grid-cols-3 lg:grid-cols-6">
                <div
                    v-for="item in stockByGrade"
                    :key="item.egg_grade_id"
                    class="rounded-xl border border-border/80 bg-muted/20 p-3.5"
                >
                    <div class="flex items-center justify-between gap-1">
                        <span class="text-xs font-semibold text-foreground">{{
                            item.name
                        }}</span>
                        <StatusBadge
                            :status="
                                item.is_saleable
                                    ? 'active'
                                    : 'under_development'
                            "
                            :label="item.is_saleable ? 'Good' : 'Cracked'"
                        />
                    </div>
                    <p class="mt-2 text-lg font-bold text-foreground">
                        {{ item.crates.toLocaleString() }} crates
                    </p>
                    <p class="text-xs text-muted-foreground">
                        + {{ item.loose_eggs }} loose ({{
                            item.total_eggs.toLocaleString()
                        }}
                        eggs)
                    </p>
                </div>
            </div>
        </SectionCard>

        <DataTable
            :columns="columns"
            :paginator="productions"
            empty-title="No egg records yet"
            empty-message="Daily egg collections will appear here once entered."
            :empty-icon="Egg"
        >
            <template #filters>
                <div class="flex flex-wrap items-center gap-3">
                    <select
                        v-model="farmId"
                        aria-label="Filter by farm"
                        class="h-9 rounded-md border border-input bg-background px-3 text-sm shadow-xs outline-none focus:border-ring"
                        @change="applyFilters"
                    >
                        <option value="">All Accessible Farms</option>
                        <option
                            v-for="farm in farms"
                            :key="farm.id"
                            :value="String(farm.id)"
                        >
                            {{ farm.name }}
                        </option>
                    </select>
                    <select
                        v-model="gradeId"
                        aria-label="Filter by egg size"
                        class="h-9 rounded-md border border-input bg-background px-3 text-sm shadow-xs outline-none focus:border-ring"
                        @change="applyFilters"
                    >
                        <option value="">All Egg Sizes</option>
                        <option
                            v-for="g in grades"
                            :key="g.id"
                            :value="String(g.id)"
                        >
                            {{ g.name }}
                        </option>
                    </select>
                </div>
            </template>

            <template #cell-grade_name="{ row }">
                <StatusBadge
                    :status="row.is_saleable ? 'active' : 'under_development'"
                    :label="row.grade_name"
                />
            </template>

            <template #cell-crates="{ row }">
                <span class="font-semibold text-foreground"
                    >{{ row.crates }} crates</span
                >
                <span
                    v-if="row.loose_eggs > 0"
                    class="text-xs text-muted-foreground"
                >
                    + {{ row.loose_eggs }}
                </span>
            </template>
        </DataTable>

        <Dialog v-model:open="writeOffOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle
                        >Record Store Breakage / Correction</DialogTitle
                    >
                    <DialogDescription>
                        Remove eggs broken in the egg store or fix a store count
                        mistake.
                    </DialogDescription>
                </DialogHeader>

                <form class="space-y-4" @submit.prevent="submitWriteOff">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="space-y-2">
                            <Label for="wo_farm">Farm</Label>
                            <select
                                id="wo_farm"
                                v-model="writeOffForm.farm_id"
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
                            <Label for="wo_grade">Egg Size</Label>
                            <select
                                id="wo_grade"
                                v-model="writeOffForm.egg_grade_id"
                                class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
                                required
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
                        <div class="space-y-2">
                            <Label for="wo_type">Type</Label>
                            <select
                                id="wo_type"
                                v-model="writeOffForm.type"
                                class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
                            >
                                <option
                                    v-for="t in writeOffTypes"
                                    :key="t.value"
                                    :value="t.value"
                                >
                                    {{ t.label }}
                                </option>
                            </select>
                        </div>
                        <div class="space-y-2">
                            <Label for="wo_date">Date</Label>
                            <Input
                                id="wo_date"
                                v-model="writeOffForm.movement_date"
                                type="date"
                                required
                            />
                        </div>
                        <div class="space-y-2">
                            <Label for="wo_crates">Crates</Label>
                            <Input
                                id="wo_crates"
                                v-model.number="writeOffForm.crates"
                                type="number"
                                min="0"
                            />
                            <InputError :message="writeOffForm.errors.crates" />
                        </div>
                        <div class="space-y-2">
                            <Label for="wo_loose">Loose Eggs</Label>
                            <Input
                                id="wo_loose"
                                v-model.number="writeOffForm.loose_eggs"
                                type="number"
                                min="0"
                            />
                        </div>
                    </div>

                    <div class="space-y-2">
                        <Label for="wo_reason"
                            >Reason
                            <span class="text-destructive">*</span></Label
                        >
                        <Input
                            id="wo_reason"
                            v-model="writeOffForm.reason"
                            required
                            placeholder="e.g. Crate fell while stacking"
                        />
                        <InputError :message="writeOffForm.errors.reason" />
                    </div>

                    <DialogFooter class="gap-2 sm:gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            @click="writeOffOpen = false"
                            >Cancel</Button
                        >
                        <Button
                            type="submit"
                            :disabled="writeOffForm.processing"
                            >Save Change</Button
                        >
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </PageContainer>
</template>
