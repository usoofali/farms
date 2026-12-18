<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import {
    AlertTriangle,
    BellRing,
    Check,
    CloudSun,
    Eye,
    RefreshCw,
    SlidersHorizontal,
} from '@lucide/vue';
import { ref } from 'vue';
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
import alertsRoutes from '@/routes/alerts';
import type { FarmSummary, PaginatedData } from '@/types';

type AlertRow = {
    id: number;
    farm_name: string;
    alert_type: string;
    alert_type_label: string;
    severity: string;
    severity_label: string;
    status: string;
    status_label: string;
    title: string;
    message: string;
    triggered_at: string;
    acknowledged_by: string | null;
    resolved_by: string | null;
    resolution_notes: string | null;
};

type ForecastRow = {
    id: number;
    farm_name: string;
    forecast_date: string;
    temp_max_c: number;
    temp_min_c: number;
    humidity_max_pct: number;
    precipitation_mm: number;
    wind_speed_max_kmh: number;
    thi_max: number;
    stress_level: string;
    stress_level_label: string;
    advisory_summary: string;
    fetched_at: string;
};

type RuleRow = {
    id: number;
    code: string;
    name: string;
    alert_type_label: string;
    severity: string;
    severity_label: string;
    criteria: Record<string, number | boolean>;
    notify_email: boolean;
    is_active: boolean;
    description: string | null;
};

const props = defineProps<{
    alerts: PaginatedData<AlertRow>;
    forecasts: ForecastRow[];
    rules: RuleRow[];
    filters: {
        farm_id: number | null;
        status: string;
        per_page: number;
    };
    summary: {
        open_count: number;
        critical_open_count: number;
        acknowledged_count: number;
    };
    farms: FarmSummary[];
    severities: Array<{ value: string; label: string }>;
    statuses: Array<{ value: string; label: string }>;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Alerts & Weather', href: alertsRoutes.index() },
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

const farmFilter = ref(
    props.filters.farm_id !== null ? String(props.filters.farm_id) : '',
);
const statusFilter = ref(props.filters.status);

const ruleModalOpen = ref(false);
const activeRule = ref<RuleRow | null>(null);
const detailAlert = ref<AlertRow | null>(null);

const ruleForm = useForm({
    name: '',
    severity: 'warning',
    notify_email: true,
    is_active: true,
    criteria: {} as Record<string, number | boolean>,
});

const columns: DataTableColumn[] = [
    { key: 'triggered_at', label: 'When' },
    { key: 'severity', label: 'Priority' },
    { key: 'farm_name', label: 'Farm' },
    { key: 'title', label: 'Alert Details' },
    { key: 'status', label: 'Status' },
    { key: 'actions', label: 'Actions', align: 'right' },
];

function applyFilters(): void {
    router.get(
        alertsRoutes.index.url({
            query: {
                farm_id: farmFilter.value || undefined,
                status: statusFilter.value || undefined,
            },
        }),
        {},
        { preserveState: true, replace: true },
    );
}

function runCheckNow(): void {
    router.post(alertsRoutes.evaluate.url(), {}, { preserveScroll: true });
}

function refreshWeatherNow(): void {
    router.post(
        alertsRoutes.weather.refresh.url(),
        {},
        { preserveScroll: true },
    );
}

function markSeen(alert: AlertRow): void {
    router.post(
        alertsRoutes.acknowledge.url(alert.id),
        {},
        { preserveScroll: true },
    );
}

function askResolve(alert: AlertRow): void {
    confirm({
        title: 'Mark Alert Done',
        message: `Confirm "${alert.title}" has been handled.`,
        confirmLabel: 'Mark Done',
        variant: 'primary',
        requireReason: true,
        reasonLabel: 'What action was taken?',
        reasonPlaceholder: 'e.g. Vet checked flock and gave vitamins',
        onConfirm: (reason) => {
            router.post(
                alertsRoutes.resolve.url(alert.id),
                { resolution_notes: reason },
                { preserveScroll: true },
            );
        },
    });
}

function openRuleModal(rule: RuleRow): void {
    activeRule.value = rule;
    ruleForm.clearErrors();
    ruleForm.name = rule.name;
    ruleForm.severity = rule.severity;
    ruleForm.notify_email = rule.notify_email;
    ruleForm.is_active = rule.is_active;
    ruleForm.criteria = { ...rule.criteria };
    ruleModalOpen.value = true;
}

function saveRule(): void {
    if (!activeRule.value) {
        return;
    }

    ruleForm.put(alertsRoutes.rules.update.url(activeRule.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            ruleModalOpen.value = false;
        },
    });
}

function formatCriteriaLabel(key: string): string {
    return key.replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase());
}
</script>

<template>
    <div>
        <Head title="Alerts & Weather" />

        <PageContainer>
            <PageHeader
                title="Farm Alerts & Weather Forecast"
                subtitle="Catch health drops, low feed, missed vaccines, late bookings, and risky weather early."
            >
                <template #actions>
                    <Button
                        v-if="can('alerts.manage')"
                        variant="outline"
                        @click="refreshWeatherNow"
                    >
                        <CloudSun class="size-4" />
                        Refresh Weather
                    </Button>
                    <Button v-if="can('alerts.manage')" @click="runCheckNow">
                        <RefreshCw class="size-4" />
                        Check Alerts Now
                    </Button>
                </template>
            </PageHeader>

            <div class="grid gap-4 sm:grid-cols-3">
                <StatCard
                    label="Open Alerts"
                    :value="summary.open_count"
                    :icon="BellRing"
                    :tone="summary.open_count > 0 ? 'amber' : 'slate'"
                />
                <StatCard
                    label="Urgent Alerts"
                    :value="summary.critical_open_count"
                    :icon="AlertTriangle"
                    :tone="summary.critical_open_count > 0 ? 'rose' : 'slate'"
                />
                <StatCard
                    label="Marked as Seen"
                    :value="summary.acknowledged_count"
                    :icon="Eye"
                    tone="slate"
                />
            </div>

            <DataTable
                :columns="columns"
                :paginator="alerts"
                empty-title="No alerts match your filter"
                empty-message="All clear! Click Check Alerts Now to scan your farms."
                :empty-icon="BellRing"
            >
                <template #filters>
                    <div class="flex flex-wrap items-center gap-3">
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
                            <option value="all">All Statuses</option>
                            <option
                                v-for="st in statuses"
                                :key="st.value"
                                :value="st.value"
                            >
                                {{ st.label }}
                            </option>
                        </select>
                    </div>
                </template>

                <template #cell-severity="{ row }">
                    <StatusBadge
                        :status="row.severity"
                        :label="row.severity_label"
                    />
                </template>

                <template #cell-title="{ row }">
                    <button
                        type="button"
                        class="max-w-[240px] truncate text-left font-medium text-foreground hover:text-primary hover:underline"
                        :title="row.title"
                        @click="detailAlert = row"
                    >
                        {{ row.title }}
                    </button>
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
                            size="sm"
                            variant="ghost"
                            @click="detailAlert = row"
                        >
                            Details
                        </Button>
                        <Button
                            v-if="
                                can('alerts.acknowledge') &&
                                row.status === 'open'
                            "
                            size="sm"
                            variant="outline"
                            @click="markSeen(row)"
                        >
                            <Eye class="size-4" />
                            Seen
                        </Button>
                        <Button
                            v-if="
                                can('alerts.manage') &&
                                row.status !== 'resolved'
                            "
                            size="sm"
                            @click="askResolve(row)"
                        >
                            <Check class="size-4" />
                            Done
                        </Button>
                    </div>
                </template>
            </DataTable>

            <SectionCard
                title="4-Day Outside Weather Forecast"
                description="External weather forecast risk indicator for each farm location (not inside-pen sensors)."
            >
                <div
                    v-if="forecasts.length === 0"
                    class="py-6 text-center text-sm text-muted-foreground"
                >
                    No forecast saved yet. Click Refresh Weather above to pull
                    the latest 4-day forecast.
                </div>
                <div v-else class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <div
                        v-for="f in forecasts"
                        :key="f.id"
                        class="space-y-1.5 rounded-lg border border-border bg-muted/20 p-3"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs font-semibold">
                                {{ f.farm_name }} • {{ f.forecast_date }}
                            </span>
                            <StatusBadge
                                :status="f.stress_level"
                                :label="f.stress_level_label"
                            />
                        </div>
                        <div class="text-sm font-bold">
                            {{ f.temp_min_c }}°C – {{ f.temp_max_c }}°C
                            <span
                                class="text-xs font-normal text-muted-foreground"
                            >
                                (THI {{ f.thi_max }})
                            </span>
                        </div>
                        <div class="text-xs text-muted-foreground">
                            Humidity {{ f.humidity_max_pct }}% • Rain
                            {{ f.precipitation_mm }}mm • Wind
                            {{ f.wind_speed_max_kmh }} km/h
                        </div>
                        <p class="text-xs text-foreground">
                            {{ f.advisory_summary }}
                        </p>
                    </div>
                </div>
            </SectionCard>

            <SectionCard
                v-if="can('alerts.manage')"
                title="Alert Rules & Thresholds"
                description="Turn automatic alerts on or off and change age or percentage numbers."
            >
                <div class="grid gap-3 md:grid-cols-2 lg:grid-cols-3">
                    <div
                        v-for="rule in rules"
                        :key="rule.id"
                        class="flex flex-col justify-between space-y-3 rounded-lg border border-border p-4"
                    >
                        <div class="space-y-1">
                            <div
                                class="flex items-center justify-between gap-2"
                            >
                                <span class="text-sm font-semibold">
                                    {{ rule.name }}
                                </span>
                                <StatusBadge
                                    :status="
                                        rule.is_active ? 'active' : 'inactive'
                                    "
                                />
                            </div>
                            <p class="text-xs text-muted-foreground">
                                {{ rule.description }}
                            </p>
                        </div>
                        <div class="flex items-center justify-between pt-2">
                            <span class="text-xs text-muted-foreground">
                                Email: {{ rule.notify_email ? 'On' : 'Off' }}
                            </span>
                            <Button
                                size="sm"
                                variant="outline"
                                @click="openRuleModal(rule)"
                            >
                                <SlidersHorizontal class="size-3.5" />
                                Adjust
                            </Button>
                        </div>
                    </div>
                </div>
            </SectionCard>
        </PageContainer>

        <Dialog
            :open="detailAlert !== null"
            @update:open="(val) => !val && (detailAlert = null)"
        >
            <DialogContent class="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>{{ detailAlert?.title }}</DialogTitle>
                    <DialogDescription>
                        {{ detailAlert?.farm_name }} •
                        {{ detailAlert?.triggered_at }}
                    </DialogDescription>
                </DialogHeader>
                <div v-if="detailAlert" class="space-y-4 text-sm">
                    <div class="flex flex-wrap items-center gap-2">
                        <StatusBadge
                            :status="detailAlert.severity"
                            :label="detailAlert.severity_label"
                        />
                        <StatusBadge
                            :status="detailAlert.status"
                            :label="detailAlert.status_label"
                        />
                        <span class="text-xs text-muted-foreground">
                            {{ detailAlert.alert_type_label }}
                        </span>
                    </div>

                    <div
                        class="rounded-lg border border-border/80 bg-muted/20 p-3 text-sm leading-relaxed text-foreground"
                    >
                        {{ detailAlert.message }}
                    </div>

                    <div
                        v-if="
                            detailAlert.acknowledged_by ||
                            detailAlert.resolved_by
                        "
                        class="space-y-1 text-xs text-muted-foreground"
                    >
                        <div v-if="detailAlert.acknowledged_by">
                            Seen by:
                            <strong class="text-foreground">{{
                                detailAlert.acknowledged_by
                            }}</strong>
                        </div>
                        <div v-if="detailAlert.resolved_by">
                            Resolved by:
                            <strong class="text-foreground">{{
                                detailAlert.resolved_by
                            }}</strong>
                        </div>
                    </div>

                    <div
                        v-if="detailAlert.resolution_notes"
                        class="rounded-lg border border-emerald-200 bg-emerald-50/60 p-3 text-xs text-emerald-900 dark:border-emerald-900/50 dark:bg-emerald-950/30 dark:text-emerald-200"
                    >
                        <div class="font-semibold">Action Taken</div>
                        <p class="mt-0.5">{{ detailAlert.resolution_notes }}</p>
                    </div>
                </div>
                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        @click="detailAlert = null"
                    >
                        Close
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="ruleModalOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Adjust Alert Rule</DialogTitle>
                    <DialogDescription v-if="activeRule">
                        {{ activeRule.alert_type_label }}
                    </DialogDescription>
                </DialogHeader>
                <form class="space-y-4" @submit.prevent="saveRule">
                    <div class="space-y-1.5">
                        <Label for="rule-name">Rule Name</Label>
                        <Input
                            id="rule-name"
                            v-model="ruleForm.name"
                            required
                        />
                    </div>
                    <div class="space-y-1.5">
                        <Label for="rule-sev">Priority Level</Label>
                        <select
                            id="rule-sev"
                            v-model="ruleForm.severity"
                            class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
                        >
                            <option
                                v-for="s in severities"
                                :key="s.value"
                                :value="s.value"
                            >
                                {{ s.label }}
                            </option>
                        </select>
                    </div>
                    <div
                        v-for="(val, key) in ruleForm.criteria"
                        :key="key"
                        class="space-y-1.5"
                    >
                        <Label :for="`crit-${key}`">
                            {{ formatCriteriaLabel(String(key)) }}
                        </Label>
                        <input
                            v-if="typeof val === 'boolean'"
                            :id="`crit-${key}`"
                            v-model="ruleForm.criteria[key]"
                            type="checkbox"
                            class="ml-2 size-4 rounded border-input"
                        />
                        <Input
                            v-else
                            :id="`crit-${key}`"
                            :model-value="Number(val)"
                            type="number"
                            step="any"
                            @update:model-value="
                                (v) => (ruleForm.criteria[key] = Number(v))
                            "
                        />
                    </div>
                    <div class="flex items-center gap-4">
                        <label class="flex items-center gap-2 text-sm">
                            <input
                                v-model="ruleForm.is_active"
                                type="checkbox"
                                class="size-4 rounded border-input"
                            />
                            Rule Enabled
                        </label>
                        <label class="flex items-center gap-2 text-sm">
                            <input
                                v-model="ruleForm.notify_email"
                                type="checkbox"
                                class="size-4 rounded border-input"
                            />
                            Send Email Alerts
                        </label>
                    </div>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            @click="ruleModalOpen = false"
                            >Cancel</Button
                        >
                        <Button type="submit" :disabled="ruleForm.processing"
                            >Save Rule</Button
                        >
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
