<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import {
    AlertTriangle,
    ArrowDown,
    ArrowUp,
    CalendarClock,
    CheckCircle2,
    PackageCheck,
    Plus,
    Search,
    XCircle,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import ConfirmModal from '@/components/pfims/ConfirmModal.vue';
import DataTable, {
    type DataTableColumn,
} from '@/components/pfims/DataTable.vue';
import PageContainer from '@/components/pfims/PageContainer.vue';
import PageHeader from '@/components/pfims/PageHeader.vue';
import SectionCard from '@/components/pfims/SectionCard.vue';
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
import { useConfirm } from '@/composables/useConfirm';
import { usePermission } from '@/composables/usePermission';
import { dashboard } from '@/routes';
import bookingsRoutes from '@/routes/bookings';
import type { FarmSummary, PaginatedData } from '@/types';

type BookingRow = {
    id: number;
    booking_reference: string;
    fulfillment_scope: string;
    fulfillment_scope_label: string;
    farm_id: number | null;
    farm_name: string;
    customer_id: number;
    customer_name: string;
    customer_phone: string | null;
    egg_grade_id: number | null;
    grade_name: string;
    default_crate_price: number | null;
    crates_ordered: number;
    crates_fulfilled: number;
    crates_remaining: number;
    queue_position: number;
    projected_ready_date: string;
    safe_promised_date: string;
    promised_date: string;
    status: string;
    status_label: string;
    is_at_risk: boolean;
    deposit_credit: number;
    notes: string | null;
};

type SimulationResult = {
    current_saleable_crates: number;
    existing_committed_crates: number;
    net_available_now_crates: number;
    rolling_daily_crates: number;
    safe_daily_crates: number;
    days_to_ready: number;
    projected_ready_date: string;
    safe_promised_date: string;
};

const props = defineProps<{
    openQueue: BookingRow[];
    bookings: PaginatedData<BookingRow>;
    filters: {
        farm_id: number | null;
        status: string | null;
        search: string;
        per_page: number;
    };
    summary: {
        open_bookings_count: number;
        total_reserved_crates: number;
        current_saleable_crates: number;
        at_risk_count: number;
    };
    farms: FarmSummary[];
    customers: Array<{
        id: number;
        name: string;
        phone: string | null;
        customer_type: string;
    }>;
    grades: Array<{
        id: number;
        name: string;
        eggs_per_crate: number;
        default_crate_price: string;
    }>;
    scopes: Array<{ value: string; label: string }>;
    statuses: Array<{ value: string; label: string }>;
    paymentMethods: Array<{ value: string; label: string }>;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Egg Bookings', href: bookingsRoutes.index() },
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
const statusFilter = ref(props.filters.status ?? '');

const createModalOpen = ref(false);
const fulfillModalOpen = ref(false);
const activeBooking = ref<BookingRow | null>(null);
const estimate = ref<SimulationResult | null>(null);
const checkingDate = ref(false);
const estimateError = ref('');
const today = new Date().toISOString().slice(0, 10);

const createForm = useForm({
    fulfillment_scope: props.scopes[0]?.value ?? 'single_farm',
    farm_id: props.farms[0]?.id ? String(props.farms[0].id) : '',
    customer_id: props.customers[0]?.id ? String(props.customers[0].id) : '',
    egg_grade_id: props.grades.length === 1 ? String(props.grades[0].id) : '',
    crates_ordered: '10',
    agreed_crate_price:
        props.grades.length === 1 ? props.grades[0].default_crate_price : '',
    promised_date: '',
    deposit_amount: '0',
    deposit_method: props.paymentMethods[0]?.value ?? 'cash',
    deposit_reference: '',
    notes: '',
});

const fulfillForm = useForm({
    farm_id: '',
    egg_grade_id: '',
    crates_to_fulfill: '1',
    unit_price: '',
    discount_amount: '0',
    fulfillment_date: today,
    amount_paid: '0',
    payment_method: props.paymentMethods[0]?.value ?? 'cash',
    payment_reference: '',
});

const historyColumns: DataTableColumn[] = [
    { key: 'booking_reference', label: 'Booking Ref' },
    { key: 'customer_name', label: 'Customer' },
    { key: 'farm_name', label: 'Farm' },
    { key: 'crates_remaining', label: 'Crates Left / Ordered', align: 'right' },
    { key: 'promised_date', label: 'Promised Date' },
    { key: 'status', label: 'Status' },
    { key: 'actions', label: 'Actions', align: 'right' },
];

const freeCratesNow = computed(() =>
    Math.max(
        0,
        Math.round(
            (props.summary.current_saleable_crates -
                props.summary.total_reserved_crates) *
                10,
        ) / 10,
    ),
);

function getXsrfToken(): string {
    const match = document.cookie
        .split('; ')
        .find((row) => row.startsWith('XSRF-TOKEN='));
    return match ? decodeURIComponent(match.split('=')[1]) : '';
}

function applyFilters(): void {
    router.get(
        bookingsRoutes.index.url({
            query: {
                search: search.value || undefined,
                farm_id: farmFilter.value || undefined,
                status: statusFilter.value || undefined,
            },
        }),
        {},
        { preserveState: true, replace: true },
    );
}

function clearFilters(): void {
    search.value = '';
    farmFilter.value = '';
    statusFilter.value = '';
    applyFilters();
}

function openCreateModal(): void {
    createForm.reset();
    createForm.clearErrors();
    createForm.fulfillment_scope = props.scopes[0]?.value ?? 'single_farm';
    createForm.farm_id = props.filters.farm_id
        ? String(props.filters.farm_id)
        : props.farms[0]?.id
          ? String(props.farms[0].id)
          : '';
    createForm.customer_id = props.customers[0]?.id
        ? String(props.customers[0].id)
        : '';
    createForm.egg_grade_id =
        props.grades.length === 1 ? String(props.grades[0].id) : '';
    createForm.agreed_crate_price =
        props.grades.length === 1 ? props.grades[0].default_crate_price : '';
    createForm.deposit_method = props.paymentMethods[0]?.value ?? 'cash';
    estimate.value = null;
    estimateError.value = '';
    createModalOpen.value = true;
}

function onSelectGradeForBooking(): void {
    const selected = props.grades.find(
        (g) => String(g.id) === createForm.egg_grade_id,
    );
    if (selected) {
        createForm.agreed_crate_price = selected.default_crate_price;
    }
    estimate.value = null;
}

async function checkReadyDate(): Promise<void> {
    estimateError.value = '';
    checkingDate.value = true;
    try {
        const res = await fetch(bookingsRoutes.simulate.url(), {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-XSRF-TOKEN': getXsrfToken(),
            },
            body: JSON.stringify({
                fulfillment_scope: createForm.fulfillment_scope,
                farm_id:
                    createForm.fulfillment_scope === 'single_farm'
                        ? createForm.farm_id || null
                        : null,
                egg_grade_id: createForm.egg_grade_id || null,
                crates_ordered: Number(createForm.crates_ordered) || 1,
            }),
        });

        if (!res.ok) {
            estimateError.value = 'Could not check date. Check your inputs.';
            return;
        }

        const data = (await res.json()) as SimulationResult;
        estimate.value = data;
        if (!createForm.promised_date) {
            createForm.promised_date = data.safe_promised_date;
        }
    } catch {
        estimateError.value = 'Network error checking ready date.';
    } finally {
        checkingDate.value = false;
    }
}

function submitBooking(): void {
    createForm
        .transform((data) => ({
            ...data,
            farm_id:
                data.fulfillment_scope === 'single_farm'
                    ? data.farm_id || null
                    : null,
            egg_grade_id: data.egg_grade_id || null,
            agreed_crate_price: data.agreed_crate_price || null,
            promised_date: data.promised_date || null,
        }))
        .post(bookingsRoutes.store.url(), {
            preserveScroll: true,
            onSuccess: () => {
                createModalOpen.value = false;
            },
        });
}

function openFulfillModal(booking: BookingRow): void {
    activeBooking.value = booking;
    fulfillForm.reset();
    fulfillForm.clearErrors();
    fulfillForm.farm_id =
        booking.farm_id !== null
            ? String(booking.farm_id)
            : props.farms[0]?.id
              ? String(props.farms[0].id)
              : '';
    fulfillForm.egg_grade_id =
        booking.egg_grade_id !== null
            ? String(booking.egg_grade_id)
            : props.grades[0]?.id
              ? String(props.grades[0].id)
              : '';
    fulfillForm.crates_to_fulfill = String(booking.crates_remaining);
    fulfillForm.unit_price =
        booking.default_crate_price !== null
            ? String(booking.default_crate_price)
            : (props.grades[0]?.default_crate_price ?? '');
    fulfillForm.fulfillment_date = today;
    fulfillForm.payment_method = props.paymentMethods[0]?.value ?? 'cash';
    fulfillModalOpen.value = true;
}

function submitFulfill(): void {
    if (!activeBooking.value) {
        return;
    }

    fulfillForm.post(bookingsRoutes.fulfill.url(activeBooking.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            fulfillModalOpen.value = false;
        },
    });
}

function moveQueueItem(index: number, direction: -1 | 1): void {
    const targetIndex = index + direction;
    if (targetIndex < 0 || targetIndex >= props.openQueue.length) {
        return;
    }

    const ids = props.openQueue.map((item) => item.id);
    const [moved] = ids.splice(index, 1);
    ids.splice(targetIndex, 0, moved);

    router.post(
        bookingsRoutes.reorder.url(),
        {
            ordered_ids: ids,
            reason: 'Queue adjusted from Egg Bookings board',
        },
        { preserveScroll: true },
    );
}

function askCancelBooking(booking: BookingRow): void {
    confirm({
        title: 'Cancel Egg Booking',
        message: `Cancel ${booking.booking_reference} for ${booking.customer_name}? Any unused deposit will be recorded as refunded.`,
        confirmLabel: 'Cancel Booking',
        variant: 'danger',
        requireReason: true,
        reasonLabel: 'Why is this booking being cancelled?',
        reasonPlaceholder: 'e.g. Customer cancelled order',
        onConfirm: (reason) => {
            router.post(
                bookingsRoutes.cancel.url(booking.id),
                { reason },
                { preserveScroll: true },
            );
        },
    });
}

function formatMoney(amount: number): string {
    return `₦${amount.toLocaleString('en-NG', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
}
</script>

<template>
    <div>
        <Head title="Egg Bookings & Queue" />

        <PageContainer>
            <PageHeader
                title="Egg Bookings & Pickup Queue"
                subtitle="Book egg orders ahead of time and see safe pickup dates based on real farm stock and daily laying."
            >
                <template #actions>
                    <Button
                        v-if="can('bookings.create')"
                        @click="openCreateModal"
                    >
                        <Plus class="size-4" />
                        New Egg Booking
                    </Button>
                </template>
            </PageHeader>

            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <StatCard
                    label="Customers Waiting"
                    :value="summary.open_bookings_count"
                    :icon="CalendarClock"
                />
                <StatCard
                    label="Crates Promised"
                    :value="summary.total_reserved_crates"
                    tone="amber"
                />
                <StatCard
                    label="Free Crates in Store"
                    :value="freeCratesNow"
                    hint="Available for walk-in sales"
                    tone="emerald"
                />
                <StatCard
                    label="Needs Attention (Late)"
                    :value="summary.at_risk_count"
                    :tone="summary.at_risk_count > 0 ? 'rose' : 'slate'"
                    :icon="AlertTriangle"
                />
            </div>

            <SectionCard
                title="Waiting Queue (Next in Line)"
                description="Customers at the top get eggs first. Managers can move orders up or down."
            >
                <div
                    v-if="openQueue.length === 0"
                    class="py-6 text-center text-sm text-muted-foreground"
                >
                    No customers waiting in the queue right now.
                </div>

                <div v-else class="space-y-3">
                    <div
                        v-for="(booking, idx) in openQueue"
                        :key="booking.id"
                        class="flex flex-col gap-3 rounded-lg border border-border bg-background p-4 sm:flex-row sm:items-center sm:justify-between"
                    >
                        <div class="space-y-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <span
                                    class="inline-flex size-6 items-center justify-center rounded-full bg-primary/15 text-xs font-bold text-primary"
                                >
                                    #{{ booking.queue_position }}
                                </span>
                                <span class="font-semibold text-foreground">
                                    {{ booking.customer_name }}
                                </span>
                                <span class="text-xs text-muted-foreground">
                                    ({{ booking.booking_reference }})
                                </span>
                                <StatusBadge
                                    :status="booking.status"
                                    :label="booking.status_label"
                                />
                                <span
                                    v-if="booking.is_at_risk"
                                    class="inline-flex items-center gap-1 rounded-full bg-rose-100 px-2 py-0.5 text-xs font-semibold text-rose-700 dark:bg-rose-950/60 dark:text-rose-300"
                                >
                                    <AlertTriangle class="size-3" />
                                    Behind Schedule
                                </span>
                            </div>

                            <p class="text-sm text-muted-foreground">
                                <strong>{{ booking.crates_remaining }}</strong>
                                of {{ booking.crates_ordered }} crates left •
                                {{ booking.grade_name }} •
                                {{ booking.farm_name }}
                                <span v-if="booking.deposit_credit > 0">
                                    • Deposit credit:
                                    {{ formatMoney(booking.deposit_credit) }}
                                </span>
                            </p>
                            <p class="text-xs text-muted-foreground">
                                Promised Date:
                                <strong>{{ booking.promised_date }}</strong>
                                (Estimated Safe Date:
                                {{ booking.safe_promised_date }})
                            </p>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            <Button
                                v-if="can('bookings.reorder')"
                                size="icon-sm"
                                variant="outline"
                                :disabled="idx === 0"
                                title="Move Up"
                                @click="moveQueueItem(idx, -1)"
                            >
                                <ArrowUp class="size-4" />
                            </Button>
                            <Button
                                v-if="can('bookings.reorder')"
                                size="icon-sm"
                                variant="outline"
                                :disabled="idx === openQueue.length - 1"
                                title="Move Down"
                                @click="moveQueueItem(idx, 1)"
                            >
                                <ArrowDown class="size-4" />
                            </Button>
                            <Button
                                v-if="can('bookings.fulfill')"
                                size="sm"
                                @click="openFulfillModal(booking)"
                            >
                                <PackageCheck class="size-4" />
                                Give Eggs
                            </Button>
                            <Button
                                v-if="can('bookings.cancel')"
                                size="sm"
                                variant="ghost"
                                class="text-destructive hover:text-destructive"
                                @click="askCancelBooking(booking)"
                            >
                                <XCircle class="size-4" />
                                Cancel
                            </Button>
                        </div>
                    </div>
                </div>
            </SectionCard>

            <DataTable
                :columns="historyColumns"
                :paginator="bookings"
                empty-title="No bookings found"
                empty-message="Create an egg booking to reserve stock and give customers a reliable pickup date."
                :empty-icon="CalendarClock"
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
                                placeholder="Search booking ref or customer..."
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
                            v-model="statusFilter"
                            class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                            @change="applyFilters"
                        >
                            <option value="">All Statuses</option>
                            <option
                                v-for="st in statuses"
                                :key="st.value"
                                :value="st.value"
                            >
                                {{ st.label }}
                            </option>
                        </select>
                        <Button type="submit" variant="secondary"
                            >Filter</Button
                        >
                        <Button
                            v-if="search || farmFilter || statusFilter"
                            type="button"
                            variant="ghost"
                            @click="clearFilters"
                        >
                            Clear
                        </Button>
                    </form>
                </template>

                <template #cell-customer_name="{ row }">
                    <div class="font-medium text-foreground">
                        {{ row.customer_name }}
                    </div>
                    <div
                        v-if="row.customer_phone"
                        class="text-xs text-muted-foreground"
                    >
                        {{ row.customer_phone }}
                    </div>
                </template>

                <template #cell-farm_name="{ row }">
                    <div>{{ row.farm_name }}</div>
                    <div class="text-xs text-muted-foreground">
                        {{ row.grade_name }}
                    </div>
                </template>

                <template #cell-crates_remaining="{ row }">
                    <span class="font-semibold">{{
                        row.crates_remaining
                    }}</span>
                    / {{ row.crates_ordered }}
                </template>

                <template #cell-status="{ row }">
                    <StatusBadge
                        :status="row.status"
                        :label="row.status_label"
                    />
                </template>

                <template #cell-actions="{ row }">
                    <div class="flex justify-end gap-2">
                        <Button
                            v-if="
                                can('bookings.fulfill') &&
                                (row.status === 'queued' ||
                                    row.status === 'partially_fulfilled')
                            "
                            size="sm"
                            variant="outline"
                            @click="openFulfillModal(row)"
                        >
                            Give Eggs
                        </Button>
                        <Button
                            v-if="
                                can('bookings.cancel') &&
                                (row.status === 'queued' ||
                                    row.status === 'partially_fulfilled')
                            "
                            size="sm"
                            variant="ghost"
                            class="text-destructive"
                            @click="askCancelBooking(row)"
                        >
                            Cancel
                        </Button>
                    </div>
                </template>
            </DataTable>
        </PageContainer>

        <Dialog v-model:open="createModalOpen">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>New Egg Booking</DialogTitle>
                    <DialogDescription>
                        Check when the farm can safely have these crates ready
                        before promising a date.
                    </DialogDescription>
                </DialogHeader>

                <form class="space-y-4" @submit.prevent="submitBooking">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="space-y-1.5 sm:col-span-2">
                            <Label for="bk-customer">Customer</Label>
                            <select
                                id="bk-customer"
                                v-model="createForm.customer_id"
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
                            <InputError
                                :message="createForm.errors.customer_id"
                            />
                        </div>

                        <div class="space-y-1.5">
                            <Label for="bk-scope">Which Farm Supplies</Label>
                            <select
                                id="bk-scope"
                                v-model="createForm.fulfillment_scope"
                                class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
                            >
                                <option
                                    v-for="s in scopes"
                                    :key="s.value"
                                    :value="s.value"
                                >
                                    {{ s.label }}
                                </option>
                            </select>
                        </div>

                        <div
                            v-if="
                                createForm.fulfillment_scope === 'single_farm'
                            "
                            class="space-y-1.5"
                        >
                            <Label for="bk-farm">Farm</Label>
                            <select
                                id="bk-farm"
                                v-model="createForm.farm_id"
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
                        </div>

                        <div v-if="grades.length > 1" class="space-y-1.5">
                            <Label for="bk-grade">Egg Type</Label>
                            <select
                                id="bk-grade"
                                v-model="createForm.egg_grade_id"
                                class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
                                @change="onSelectGradeForBooking"
                            >
                                <option value="">Fresh Eggs (Any)</option>
                                <option
                                    v-for="g in grades"
                                    :key="g.id"
                                    :value="String(g.id)"
                                >
                                    {{ g.name }}
                                </option>
                            </select>
                        </div>

                        <div class="space-y-1.5">
                            <Label for="bk-crates">Crates Needed</Label>
                            <Input
                                id="bk-crates"
                                v-model="createForm.crates_ordered"
                                type="number"
                                min="1"
                                required
                            />
                            <InputError
                                :message="createForm.errors.crates_ordered"
                            />
                        </div>
                    </div>

                    <div
                        class="space-y-2 rounded-lg border border-border bg-muted/30 p-3"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-sm font-medium">
                                Ready Date Calculator
                            </span>
                            <Button
                                type="button"
                                size="sm"
                                variant="secondary"
                                :disabled="checkingDate"
                                @click="checkReadyDate"
                            >
                                <CheckCircle2 class="size-4" />
                                {{
                                    checkingDate
                                        ? 'Checking...'
                                        : 'Check Ready Date'
                                }}
                            </Button>
                        </div>

                        <p
                            v-if="estimateError"
                            class="text-xs text-destructive"
                        >
                            {{ estimateError }}
                        </p>

                        <div
                            v-if="estimate"
                            class="grid gap-2 text-xs text-muted-foreground sm:grid-cols-2"
                        >
                            <div>
                                Eggs in store now:
                                <strong class="text-foreground"
                                    >{{
                                        estimate.current_saleable_crates
                                    }}
                                    crates</strong
                                >
                            </div>
                            <div>
                                Already promised ahead:
                                <strong class="text-foreground"
                                    >{{
                                        estimate.existing_committed_crates
                                    }}
                                    crates</strong
                                >
                            </div>
                            <div>
                                Daily laying speed:
                                <strong class="text-foreground"
                                    >{{ estimate.rolling_daily_crates }} crates
                                    / day</strong
                                >
                            </div>
                            <div>
                                Safe pickup date:
                                <strong
                                    class="text-emerald-700 dark:text-emerald-300"
                                    >{{ estimate.safe_promised_date }} ({{
                                        estimate.days_to_ready
                                    }}
                                    days)</strong
                                >
                            </div>
                        </div>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="space-y-1.5">
                            <Label for="bk-promised">Date Promised</Label>
                            <Input
                                id="bk-promised"
                                v-model="createForm.promised_date"
                                type="date"
                            />
                            <p class="text-xs text-muted-foreground">
                                Leave empty to use the safe date automatically.
                            </p>
                        </div>

                        <div class="space-y-1.5">
                            <Label for="bk-price">
                                Agreed Price / Crate (₦, Optional)
                            </Label>
                            <Input
                                id="bk-price"
                                v-model="createForm.agreed_crate_price"
                                type="number"
                                step="0.01"
                                min="0"
                            />
                        </div>

                        <div class="space-y-1.5">
                            <Label for="bk-dep">Advance Deposit (₦)</Label>
                            <Input
                                id="bk-dep"
                                v-model="createForm.deposit_amount"
                                type="number"
                                step="0.01"
                                min="0"
                            />
                        </div>

                        <div class="space-y-1.5">
                            <Label for="bk-depmethod">Deposit Method</Label>
                            <select
                                id="bk-depmethod"
                                v-model="createForm.deposit_method"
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

                        <div class="space-y-1.5 sm:col-span-2">
                            <Label for="bk-notes">Notes (Optional)</Label>
                            <Input
                                id="bk-notes"
                                v-model="createForm.notes"
                                placeholder="Any special pickup notes"
                            />
                        </div>
                    </div>

                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            @click="createModalOpen = false"
                        >
                            Cancel
                        </Button>
                        <Button type="submit" :disabled="createForm.processing">
                            Save Booking
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="fulfillModalOpen">
            <DialogContent class="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>Give Eggs for Booking</DialogTitle>
                    <DialogDescription v-if="activeBooking">
                        {{ activeBooking.booking_reference }} —
                        {{ activeBooking.customer_name }} ({{
                            activeBooking.crates_remaining
                        }}
                        crates left)
                    </DialogDescription>
                </DialogHeader>

                <form class="space-y-4" @submit.prevent="submitFulfill">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div
                            v-if="activeBooking?.fulfillment_scope === 'pooled'"
                            class="space-y-1.5"
                        >
                            <Label for="ful-farm">From Which Farm</Label>
                            <select
                                id="ful-farm"
                                v-model="fulfillForm.farm_id"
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
                            <InputError :message="fulfillForm.errors.farm_id" />
                        </div>

                        <div
                            v-if="
                                activeBooking?.egg_grade_id === null &&
                                grades.length > 1
                            "
                            class="space-y-1.5"
                        >
                            <Label for="ful-grade">Egg Type Given</Label>
                            <select
                                id="ful-grade"
                                v-model="fulfillForm.egg_grade_id"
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
                            <InputError
                                :message="fulfillForm.errors.egg_grade_id"
                            />
                        </div>

                        <div class="space-y-1.5">
                            <Label for="ful-crates">Crates Given Today</Label>
                            <Input
                                id="ful-crates"
                                v-model="fulfillForm.crates_to_fulfill"
                                type="number"
                                min="1"
                                :max="activeBooking?.crates_remaining"
                                required
                            />
                            <InputError
                                :message="fulfillForm.errors.crates_to_fulfill"
                            />
                        </div>

                        <div class="space-y-1.5">
                            <Label for="ful-price">Price per Crate (₦)</Label>
                            <Input
                                id="ful-price"
                                v-model="fulfillForm.unit_price"
                                type="number"
                                step="0.01"
                                min="0"
                                required
                            />
                        </div>

                        <div class="space-y-1.5">
                            <Label for="ful-date">Pickup Date</Label>
                            <Input
                                id="ful-date"
                                v-model="fulfillForm.fulfillment_date"
                                type="date"
                                required
                            />
                        </div>

                        <div class="space-y-1.5">
                            <Label for="ful-paid">
                                Extra Cash Paid Today (₦)
                            </Label>
                            <Input
                                id="ful-paid"
                                v-model="fulfillForm.amount_paid"
                                type="number"
                                step="0.01"
                                min="0"
                            />
                            <p
                                v-if="
                                    activeBooking &&
                                    activeBooking.deposit_credit > 0
                                "
                                class="text-xs text-emerald-700 dark:text-emerald-300"
                            >
                                Deposit credit of
                                {{ formatMoney(activeBooking.deposit_credit) }}
                                will be applied automatically.
                            </p>
                        </div>
                    </div>

                    <InputError
                        :message="
                            (fulfillForm.errors as Record<string, string>).items
                        "
                    />

                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            @click="fulfillModalOpen = false"
                        >
                            Cancel
                        </Button>
                        <Button
                            type="submit"
                            :disabled="fulfillForm.processing"
                        >
                            Complete Pickup & Create Invoice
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
            :require-reason="confirmState.requireReason"
            :reason-label="confirmState.reasonLabel"
            :reason-placeholder="confirmState.reasonPlaceholder"
            :reason="confirmState.reason"
            :reason-error="confirmState.reasonError"
            @update:open="(v) => !v && handleCancel()"
            @update:reason="(v) => (confirmState.reason = v)"
            @confirm="handleConfirm"
            @cancel="handleCancel"
        />
    </div>
</template>
