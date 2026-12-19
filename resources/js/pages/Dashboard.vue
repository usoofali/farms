<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    AlertTriangle,
    Bird,
    Building2,
    CalendarClock,
    CheckCircle2,
    ClipboardCheck,
    CloudSun,
    Egg,
    FileText,
    HeartPulse,
    Package,
    Receipt,
    TrendingUp,
} from '@lucide/vue';
import {
    CategoryScale,
    Chart as ChartJS,
    type ChartOptions,
    Filler,
    Legend,
    LinearScale,
    LineElement,
    PointElement,
    type ScriptableContext,
    Title,
    Tooltip,
} from 'chart.js';
import { computed, ref, watch } from 'vue';
import { Line } from 'vue-chartjs';
import EmptyState from '@/components/pfims/EmptyState.vue';
import PageContainer from '@/components/pfims/PageContainer.vue';
import PageHeader from '@/components/pfims/PageHeader.vue';
import SectionCard from '@/components/pfims/SectionCard.vue';
import StatCard from '@/components/pfims/StatCard.vue';
import StatusBadge from '@/components/pfims/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { usePermission } from '@/composables/usePermission';
import { dashboard } from '@/routes';
import adminRoutes from '@/routes/admin';
import alertsRoutes from '@/routes/alerts';
import bookingsRoutes from '@/routes/bookings';
import dailyLogRoutes from '@/routes/daily-log';
import expensesRoutes from '@/routes/expenses';
import farmsRoutes from '@/routes/farms';
import mortalityRoutes from '@/routes/mortality';
import pensRoutes from '@/routes/pens';
import reportsRoutes from '@/routes/reports';

ChartJS.register(
    CategoryScale,
    LinearScale,
    LineElement,
    PointElement,
    Filler,
    Title,
    Tooltip,
    Legend,
);

type FarmOverview = {
    id: number;
    code: string;
    name: string;
    location: string;
    status: string;
    pens_count: number;
    capacity: number;
    current_population: number;
    utilization_pct: number;
};

type AuditPreview = {
    id: number;
    action: string;
    auditable_type: string;
    auditable_id: number | null;
    user_name: string;
    farm_name: string | null;
    created_at: string;
};

type WeatherCard = {
    id: number;
    farm_name: string;
    forecast_date: string;
    temp_max_c: number;
    temp_min_c: number;
    humidity_max_pct: number;
    stress_level: string;
    stress_level_label: string;
    advisory_summary: string;
};

type SummaryPeriod = 'daily' | 'weekly' | 'monthly';

type DailyPenSummaryRow = {
    pen_id: number;
    farm_id: number;
    farm_name: string;
    farm_code: string;
    pen_name: string;
    pen_code: string;
    date: string;
    age_weeks: number | null;
    age_label: string;
    total_eggs: number;
    fresh_eggs: number;
    cracked_eggs: number;
    crates_whole: number;
    loose_eggs: number;
    crates_decimal: number;
    opening_birds: number;
    natural_dead: number;
    culled: number;
    mortality_count: number;
    remaining_birds: number;
    production_pct: number;
    feed_bags: number;
    feed_kg: number;
    drugs: string;
    has_entry: boolean;
};

type DailyPenSummaryTotals = {
    total_eggs: number;
    fresh_eggs: number;
    cracked_eggs: number;
    crates_whole: number;
    loose_eggs: number;
    crates_decimal: number;
    opening_birds: number;
    natural_dead: number;
    culled: number;
    mortality_count: number;
    remaining_birds: number;
    production_pct: number;
    feed_bags: number;
    feed_kg: number;
    feed_balance_bags: number;
};

type MortalityBucket = {
    dead: number;
    culled: number;
    total: number;
};

type MortalitySummary = {
    scope_label: string;
    rate_30d_pct: number;
    selected_date: MortalityBucket;
    week: MortalityBucket;
    last_30_days: MortalityBucket;
    all_time: MortalityBucket;
    by_farm: Array<{
        farm_id: number;
        farm_name: string;
        selected_date_total: number;
        week_total: number;
        last_30_days_total: number;
        all_time_total: number;
    }>;
};

type ExpenseSummary = {
    selected_date_total: number;
    selected_date_count: number;
    this_week_total: number;
    this_week_count: number;
    daily_breakdown: Array<{
        date: string;
        day_label: string;
        count: number;
        total: number;
        is_selected: boolean;
    }>;
    weekly_breakdown: Array<{
        week_start: string;
        week_end: string;
        week_label: string;
        count: number;
        total: number;
        is_current_week: boolean;
    }>;
};

const props = defineProps<{
    stats: {
        farms_count: number;
        total_pens: number;
        active_pens: number;
        active_capacity: number;
        projected_capacity: number;
        current_population: number;
        pending_approvals: number;
    };
    farms: FarmOverview[];
    summaryPeriod: SummaryPeriod;
    summaryDate: string;
    summaryMonth: string;
    activeFarmId: number | null;
    dailyPenSummary: {
        period: SummaryPeriod;
        range_label: string;
        start_date: string;
        end_date: string;
        date: string;
        rows: DailyPenSummaryRow[];
        totals: DailyPenSummaryTotals;
    } | null;
    todayPenTotals: DailyPenSummaryTotals | null;
    mortalitySummary: MortalitySummary | null;
    expenseSummary: ExpenseSummary | null;
    recentAuditLogs: AuditPreview[];
    kpi: {
        period_days: number;
        live_birds: number;
        survival_pct: number;
        natural_deaths: number;
        cullings: number;
        natural_mortality_pct: number;
        today_eggs: number;
        today_crates: number;
        today_hen_day_pct: number;
        period_crates: number;
        feed_stock_kg: number;
        feed_days_remaining: number | null;
        fcr_value: number | null;
        fcr_basis: string;
        feed_cost_coverage_pct: number | null;
        income_expenditure: {
            sales_billed: number;
            cash_collected: number;
            customer_receivables: number;
            purchases_total: number;
            supplier_paid: number;
            supplier_payables: number;
            expenses_total: number;
            net_cash_flow: number;
        };
    };
    eggTrend: {
        labels: string[];
        crates: number[];
    };
    farmComparison: Array<{
        farm_id: number;
        code: string;
        name: string;
        location: string;
        live_birds: number;
        today_crates: number;
        today_hen_day_pct: number;
        period_crates: number;
        natural_mortality_pct: number;
        feed_days_remaining: number | null;
        cash_collected: number;
        expenses_total: number;
        net_cash_flow: number;
    }>;
    weatherForecasts: WeatherCard[];
    openAlerts: Array<{
        id: number;
        farm_name: string;
        severity: string;
        severity_label: string;
        title: string;
        triggered_at: string;
    }>;
    upcomingBookings: Array<{
        id: number;
        booking_reference: string;
        customer_name: string;
        farm_name: string;
        crates_remaining: number;
        promised_date: string;
        is_at_risk: boolean;
    }>;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Dashboard', href: dashboard() }],
    },
});

const { can } = usePermission();

const selectedPeriod = ref<SummaryPeriod>(props.summaryPeriod);
const selectedDate = ref(props.summaryDate);
const selectedMonth = ref(props.summaryMonth);

watch(
    () => props.summaryPeriod,
    (val) => {
        selectedPeriod.value = val;
    },
);
watch(
    () => props.summaryDate,
    (val) => {
        selectedDate.value = val;
    },
);
watch(
    () => props.summaryMonth,
    (val) => {
        selectedMonth.value = val;
    },
);

const periodTabs: Array<{ value: SummaryPeriod; label: string }> = [
    { value: 'daily', label: 'Daily' },
    { value: 'weekly', label: 'Weekly' },
    { value: 'monthly', label: 'Monthly' },
];

const summaryTitle = computed(() => {
    if (selectedPeriod.value === 'weekly') {
        return 'Weekly Pen Summary';
    }
    if (selectedPeriod.value === 'monthly') {
        return 'Monthly Pen Summary';
    }
    return 'Daily Pen Summary';
});

const summaryDescription = computed(() => {
    const range = props.dailyPenSummary?.range_label ?? selectedDate.value;
    if (selectedPeriod.value === 'weekly') {
        return `${range} (Mon–Sun) — bird age, eggs, avg prod. %, feed bags, birds left, deaths, and drugs per pen.`;
    }
    if (selectedPeriod.value === 'monthly') {
        return `${range} — bird age, eggs, avg prod. %, feed bags, birds left, deaths, and drugs per pen.`;
    }
    return `${range} — bird age, eggs, production %, feed bags, bird balance, deaths, and drugs for each pen.`;
});

const summaryReportType = computed(() => {
    if (selectedPeriod.value === 'weekly') {
        return 'weekly_pen_summary';
    }
    if (selectedPeriod.value === 'monthly') {
        return 'monthly_pen_summary';
    }
    return 'daily_pen_summary';
});

function navigateSummary(period: SummaryPeriod = selectedPeriod.value): void {
    const query: Record<string, string> = { period };
    if (period === 'monthly') {
        query.month = selectedMonth.value;
    } else {
        query.date = selectedDate.value;
    }

    router.get(
        dashboard.url({ query }),
        {},
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

function selectSummaryPeriod(period: SummaryPeriod): void {
    if (selectedPeriod.value === period) {
        return;
    }
    selectedPeriod.value = period;
    navigateSummary(period);
}

function changeSummaryDate(): void {
    navigateSummary(selectedPeriod.value);
}

function productionBadgeClass(pct: number, hasEntry: boolean): string {
    if (!hasEntry) {
        return 'bg-muted text-muted-foreground';
    }
    if (pct >= 75) {
        return 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300';
    }
    if (pct >= 55) {
        return 'bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-300';
    }
    return 'bg-rose-100 text-rose-800 dark:bg-rose-950/60 dark:text-rose-300';
}

const eggTrendTotal = computed(() =>
    props.eggTrend.crates.reduce((sum, val) => sum + Number(val || 0), 0),
);

const eggTrendAvg = computed(() => {
    const count = props.eggTrend.crates.length;
    if (count === 0) {
        return 0;
    }
    return Math.round((eggTrendTotal.value / count) * 10) / 10;
});

const eggTrendPeak = computed(() => {
    if (props.eggTrend.crates.length === 0) {
        return 0;
    }
    return Math.max(...props.eggTrend.crates.map((v) => Number(v || 0)));
});

const chartData = computed(() => ({
    labels: props.eggTrend.labels,
    datasets: [
        {
            label: 'Crates Produced',
            data: props.eggTrend.crates,
            borderColor: '#10b981',
            borderWidth: 2.5,
            tension: 0.38,
            fill: true,
            backgroundColor: (context: ScriptableContext<'line'>) => {
                const { ctx, chartArea } = context.chart;
                if (!chartArea) {
                    return 'rgba(16, 185, 129, 0.14)';
                }
                const gradient = ctx.createLinearGradient(
                    0,
                    chartArea.top,
                    0,
                    chartArea.bottom,
                );
                gradient.addColorStop(0, 'rgba(16, 185, 129, 0.28)');
                gradient.addColorStop(1, 'rgba(16, 185, 129, 0.01)');
                return gradient;
            },
            pointBackgroundColor: '#10b981',
            pointBorderColor: '#ffffff',
            pointBorderWidth: 2,
            pointRadius: 4,
            pointHoverRadius: 6,
            pointHoverBackgroundColor: '#059669',
            pointHoverBorderColor: '#ffffff',
            pointHoverBorderWidth: 2.5,
        },
        {
            label: 'Daily Average',
            data: props.eggTrend.labels.map(() => eggTrendAvg.value),
            borderColor: 'rgba(148, 163, 184, 0.65)',
            borderWidth: 1.5,
            borderDash: [5, 5],
            pointRadius: 0,
            pointHoverRadius: 0,
            fill: false,
            tension: 0,
        },
    ],
}));

const chartOptions: ChartOptions<'line'> = {
    responsive: true,
    maintainAspectRatio: false,
    interaction: {
        mode: 'index',
        intersect: false,
    },
    plugins: {
        legend: { display: false },
        tooltip: {
            backgroundColor: 'rgba(15, 23, 42, 0.94)',
            titleColor: '#f8fafc',
            bodyColor: '#e2e8f0',
            borderColor: 'rgba(148, 163, 184, 0.2)',
            borderWidth: 1,
            padding: 12,
            cornerRadius: 10,
            displayColors: true,
            boxPadding: 5,
            callbacks: {
                label: (ctx) => {
                    const value = Number(ctx.parsed.y ?? 0).toLocaleString();
                    return ` ${ctx.dataset.label}: ${value} crates`;
                },
            },
        },
    },
    scales: {
        x: {
            grid: { display: false },
            border: { display: false },
            ticks: {
                color: '#64748b',
                font: { size: 11, weight: 500 },
                padding: 8,
            },
        },
        y: {
            beginAtZero: true,
            border: { display: false, dash: [4, 4] },
            grid: {
                color: 'rgba(148, 163, 184, 0.16)',
            },
            ticks: {
                color: '#64748b',
                font: { size: 11 },
                padding: 8,
                maxTicksLimit: 5,
            },
        },
    },
};

function formatMoney(amount: number): string {
    return `₦${amount.toLocaleString('en-NG', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
}
</script>

<template>
    <div>
        <Head title="Dashboard" />

        <PageContainer>
            <PageHeader
                title="Farm Overview"
                subtitle="Daily bird counts, egg production, mortality, feed usage, and cash flow."
            >
                <template #actions>
                    <Button v-if="can('daily-log.create')" as-child>
                        <Link :href="dailyLogRoutes.create()">
                            <ClipboardCheck class="size-4" />
                            Daily Pen Log
                        </Link>
                    </Button>
                    <Button
                        v-if="can('reports.view')"
                        as-child
                        variant="outline"
                    >
                        <Link :href="reportsRoutes.index()">
                            <TrendingUp class="size-4" />
                            Reports
                        </Link>
                    </Button>
                </template>
            </PageHeader>

            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <StatCard
                    label="Live Birds"
                    :value="kpi.live_birds.toLocaleString()"
                    :hint="`Survival: ${kpi.survival_pct}% (${stats.active_pens} active pens)`"
                    :icon="Bird"
                    tone="emerald"
                />
                <StatCard
                    label="Production Today"
                    :value="`${kpi.today_crates} crates`"
                    :hint="`Production rate: ${kpi.today_hen_day_pct}% • 30-day total: ${kpi.period_crates} crates`"
                    :icon="Egg"
                    tone="emerald"
                />
                <StatCard
                    v-if="mortalitySummary"
                    label="Mortality Today"
                    :value="
                        mortalitySummary.selected_date.total.toLocaleString()
                    "
                    :hint="`${mortalitySummary.selected_date.dead} dead • ${mortalitySummary.selected_date.culled} culled • Week: ${mortalitySummary.week.total.toLocaleString()}`"
                    :icon="HeartPulse"
                    :tone="
                        mortalitySummary.selected_date.total > 0
                            ? 'rose'
                            : 'slate'
                    "
                />
                <StatCard
                    v-if="todayPenTotals"
                    label="Daily Feed Used"
                    :value="`${todayPenTotals.feed_bags} bags`"
                    :hint="`${todayPenTotals.feed_kg} kg • Store bal: ${todayPenTotals.feed_balance_bags} bags`"
                    :icon="Package"
                    tone="amber"
                />
            </div>

            <SectionCard
                v-if="dailyPenSummary"
                :title="summaryTitle"
                :description="summaryDescription"
            >
                <template #actions>
                    <div class="flex flex-wrap items-center gap-2">
                        <div
                            class="inline-flex rounded-lg border border-border bg-muted/40 p-0.5"
                            role="tablist"
                            aria-label="Pen summary period"
                        >
                            <button
                                v-for="tab in periodTabs"
                                :key="tab.value"
                                type="button"
                                role="tab"
                                :aria-selected="selectedPeriod === tab.value"
                                class="rounded-md px-2.5 py-1 text-xs font-medium transition-colors"
                                :class="
                                    selectedPeriod === tab.value
                                        ? 'bg-background text-foreground shadow-xs'
                                        : 'text-muted-foreground hover:text-foreground'
                                "
                                @click="selectSummaryPeriod(tab.value)"
                            >
                                {{ tab.label }}
                            </button>
                        </div>
                        <Input
                            v-if="selectedPeriod === 'monthly'"
                            v-model="selectedMonth"
                            type="month"
                            aria-label="Choose summary month"
                            class="h-9 w-40"
                            @change="changeSummaryDate"
                        />
                        <Input
                            v-else
                            v-model="selectedDate"
                            type="date"
                            aria-label="Choose summary date"
                            class="h-9 w-40"
                            @change="changeSummaryDate"
                        />
                        <Button
                            v-if="can('reports.view')"
                            as-child
                            variant="outline"
                            size="sm"
                        >
                            <Link
                                :href="
                                    reportsRoutes.index({
                                        query: {
                                            type: summaryReportType,
                                            from: dailyPenSummary.start_date,
                                            to: dailyPenSummary.end_date,
                                            ...(activeFarmId
                                                ? { farm_id: activeFarmId }
                                                : {}),
                                        },
                                    })
                                "
                            >
                                <FileText class="size-4" />
                                Full Report
                            </Link>
                        </Button>
                    </div>
                </template>

                <EmptyState
                    v-if="dailyPenSummary.rows.length === 0"
                    title="No active pens for this selection"
                    message="Place birds into an active pen or enter a Daily Pen Log to see daily figures here."
                    :icon="ClipboardCheck"
                />

                <div v-else class="space-y-4">
                    <!-- Mobile Card View -->
                    <div class="space-y-3 md:hidden">
                        <div
                            v-for="row in dailyPenSummary.rows"
                            :key="`card-${row.date}-${row.pen_id}`"
                            class="space-y-3 rounded-xl border border-border/80 bg-muted/20 p-4"
                        >
                            <div
                                class="flex items-start justify-between gap-2 border-b border-border/60 pb-2.5"
                            >
                                <div class="min-w-0">
                                    <div
                                        class="truncate font-semibold text-foreground"
                                    >
                                        {{ row.pen_name }}
                                    </div>
                                    <div class="text-xs text-muted-foreground">
                                        <span v-if="farms.length > 1">
                                            {{ row.farm_name }} •
                                        </span>
                                        {{ row.date }}
                                        <span
                                            v-if="row.age_label !== '—'"
                                            class="font-medium text-foreground/80"
                                        >
                                            • {{ row.age_label }}
                                        </span>
                                    </div>
                                </div>
                                <span
                                    class="inline-flex shrink-0 rounded-full px-2.5 py-0.5 text-xs font-semibold"
                                    :class="
                                        productionBadgeClass(
                                            row.production_pct,
                                            row.has_entry,
                                        )
                                    "
                                >
                                    {{ row.production_pct.toFixed(1) }}%
                                </span>
                            </div>

                            <div class="grid grid-cols-2 gap-3 text-sm">
                                <div>
                                    <div
                                        class="text-[11px] font-medium text-muted-foreground uppercase"
                                    >
                                        Eggs Produced
                                    </div>
                                    <div class="font-semibold text-foreground">
                                        {{ row.crates_whole.toLocaleString() }}
                                        cr
                                        <span
                                            v-if="row.loose_eggs > 0"
                                            class="text-xs font-normal text-muted-foreground"
                                        >
                                            + {{ row.loose_eggs }}
                                        </span>
                                    </div>
                                    <div class="text-xs text-muted-foreground">
                                        {{ row.total_eggs.toLocaleString() }}
                                        eggs
                                    </div>
                                </div>

                                <div>
                                    <div
                                        class="text-[11px] font-medium text-muted-foreground uppercase"
                                    >
                                        Feed Used
                                    </div>
                                    <div class="font-semibold text-foreground">
                                        {{ row.feed_bags }} bags
                                    </div>
                                    <div class="text-xs text-muted-foreground">
                                        {{ row.feed_kg }} kg
                                    </div>
                                </div>

                                <div>
                                    <div
                                        class="text-[11px] font-medium text-muted-foreground uppercase"
                                    >
                                        Birds Left
                                    </div>
                                    <div class="font-semibold text-foreground">
                                        {{
                                            row.remaining_birds.toLocaleString()
                                        }}
                                    </div>
                                    <div class="text-xs text-muted-foreground">
                                        Start:
                                        {{ row.opening_birds.toLocaleString() }}
                                    </div>
                                </div>

                                <div>
                                    <div
                                        class="text-[11px] font-medium text-muted-foreground uppercase"
                                    >
                                        Mortality
                                    </div>
                                    <div
                                        class="font-semibold"
                                        :class="
                                            row.mortality_count > 0
                                                ? 'text-rose-600 dark:text-rose-400'
                                                : 'text-foreground'
                                        "
                                    >
                                        {{
                                            row.mortality_count.toLocaleString()
                                        }}
                                    </div>
                                    <div class="text-xs text-muted-foreground">
                                        <template v-if="row.culled > 0">
                                            {{ row.natural_dead }}d ·
                                            {{ row.culled }}c
                                        </template>
                                        <template v-else>Dead birds</template>
                                    </div>
                                </div>
                            </div>

                            <div
                                v-if="row.drugs"
                                class="rounded-lg bg-background/80 px-3 py-2 text-xs text-foreground ring-1 ring-border/70"
                            >
                                <span class="font-semibold">Drugs:</span>
                                {{ row.drugs }}
                            </div>
                        </div>

                        <div
                            class="rounded-xl border border-border bg-muted/40 p-4"
                        >
                            <div
                                class="flex items-center justify-between border-b border-border/60 pb-2"
                            >
                                <span
                                    class="text-sm font-semibold text-foreground"
                                >
                                    All Pens Total
                                </span>
                                <span
                                    class="text-xs font-semibold text-primary"
                                >
                                    {{
                                        dailyPenSummary.totals.production_pct.toFixed(
                                            1,
                                        )
                                    }}% prod.
                                </span>
                            </div>
                            <div class="mt-2.5 grid grid-cols-2 gap-2 text-xs">
                                <div>
                                    <span class="text-muted-foreground"
                                        >Crates:</span
                                    >
                                    <strong class="ml-1 text-foreground">
                                        {{
                                            dailyPenSummary.totals.crates_whole.toLocaleString()
                                        }}
                                        cr
                                        <template
                                            v-if="
                                                dailyPenSummary.totals
                                                    .loose_eggs > 0
                                            "
                                        >
                                            +
                                            {{
                                                dailyPenSummary.totals
                                                    .loose_eggs
                                            }}
                                        </template>
                                    </strong>
                                </div>
                                <div>
                                    <span class="text-muted-foreground"
                                        >Feed:</span
                                    >
                                    <strong class="ml-1 text-foreground">
                                        {{ dailyPenSummary.totals.feed_bags }}
                                        bags
                                    </strong>
                                </div>
                                <div>
                                    <span class="text-muted-foreground"
                                        >Birds Left:</span
                                    >
                                    <strong class="ml-1 text-foreground">
                                        {{
                                            dailyPenSummary.totals.remaining_birds.toLocaleString()
                                        }}
                                    </strong>
                                </div>
                                <div>
                                    <span class="text-muted-foreground"
                                        >Dead:</span
                                    >
                                    <strong
                                        class="ml-1"
                                        :class="
                                            dailyPenSummary.totals
                                                .mortality_count > 0
                                                ? 'text-rose-600 dark:text-rose-400'
                                                : 'text-foreground'
                                        "
                                    >
                                        {{
                                            dailyPenSummary.totals.mortality_count.toLocaleString()
                                        }}
                                    </strong>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Desktop Table View -->
                    <div class="hidden overflow-x-auto md:block">
                        <table class="w-full border-collapse text-left text-sm">
                            <thead>
                                <tr
                                    class="border-b border-border text-xs font-semibold text-muted-foreground uppercase"
                                >
                                    <th class="py-2 pr-3 whitespace-nowrap">
                                        {{
                                            selectedPeriod === 'daily'
                                                ? 'Date'
                                                : 'Period'
                                        }}
                                    </th>
                                    <th class="py-2 pr-3 whitespace-nowrap">
                                        Pen
                                    </th>
                                    <th class="py-2 pr-3 whitespace-nowrap">
                                        Age
                                    </th>
                                    <th
                                        class="py-2 pr-3 text-right whitespace-nowrap"
                                    >
                                        Crates
                                    </th>
                                    <th
                                        class="py-2 pr-3 text-right whitespace-nowrap"
                                    >
                                        {{
                                            selectedPeriod === 'daily'
                                                ? 'Prod. %'
                                                : 'Avg Prod. %'
                                        }}
                                    </th>
                                    <th
                                        class="py-2 pr-3 text-right whitespace-nowrap"
                                    >
                                        Feed (Bags)
                                    </th>
                                    <th
                                        class="py-2 pr-3 text-right whitespace-nowrap"
                                    >
                                        Birds
                                    </th>
                                    <th
                                        class="py-2 pr-3 text-right whitespace-nowrap"
                                    >
                                        Dead
                                    </th>
                                    <th
                                        class="py-2 text-left whitespace-nowrap"
                                    >
                                        Drugs Taken
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="row in dailyPenSummary.rows"
                                    :key="`${row.date}-${row.pen_id}`"
                                    class="border-b border-border/60 last:border-0"
                                >
                                    <td
                                        class="py-2.5 pr-3 whitespace-nowrap text-muted-foreground"
                                    >
                                        {{ row.date }}
                                    </td>
                                    <td class="py-2.5 pr-3 whitespace-nowrap">
                                        <div
                                            class="font-medium text-foreground"
                                        >
                                            {{ row.pen_name }}
                                        </div>
                                        <div
                                            v-if="farms.length > 1"
                                            class="text-xs text-muted-foreground"
                                        >
                                            {{ row.farm_name }}
                                        </div>
                                    </td>
                                    <td
                                        class="py-2.5 pr-3 text-xs font-medium whitespace-nowrap text-muted-foreground"
                                    >
                                        {{ row.age_label }}
                                    </td>
                                    <td
                                        class="py-2.5 pr-3 text-right whitespace-nowrap"
                                    >
                                        <div
                                            class="font-semibold text-foreground"
                                        >
                                            {{
                                                row.crates_whole.toLocaleString()
                                            }}
                                            cr
                                            <span
                                                v-if="row.loose_eggs > 0"
                                                class="text-xs font-normal text-muted-foreground"
                                            >
                                                + {{ row.loose_eggs }}
                                            </span>
                                        </div>
                                        <div
                                            class="text-xs text-muted-foreground"
                                        >
                                            {{
                                                row.total_eggs.toLocaleString()
                                            }}
                                            eggs
                                        </div>
                                    </td>
                                    <td
                                        class="py-2.5 pr-3 text-right whitespace-nowrap"
                                    >
                                        <span
                                            class="inline-flex rounded-full px-2 py-0.5 text-xs font-semibold"
                                            :class="
                                                productionBadgeClass(
                                                    row.production_pct,
                                                    row.has_entry,
                                                )
                                            "
                                        >
                                            {{ row.production_pct.toFixed(1) }}%
                                        </span>
                                    </td>
                                    <td
                                        class="py-2.5 pr-3 text-right whitespace-nowrap"
                                    >
                                        <div
                                            class="font-medium text-foreground"
                                        >
                                            {{ row.feed_bags }}
                                        </div>
                                        <div
                                            class="text-xs text-muted-foreground"
                                        >
                                            {{ row.feed_kg }} kg
                                        </div>
                                    </td>
                                    <td
                                        class="py-2.5 pr-3 text-right whitespace-nowrap"
                                    >
                                        <div
                                            class="font-semibold text-foreground"
                                        >
                                            {{
                                                row.remaining_birds.toLocaleString()
                                            }}
                                            left
                                        </div>
                                        <div
                                            class="text-xs text-muted-foreground"
                                        >
                                            of
                                            {{
                                                row.opening_birds.toLocaleString()
                                            }}
                                        </div>
                                    </td>
                                    <td
                                        class="py-2.5 pr-3 text-right whitespace-nowrap"
                                    >
                                        <div
                                            :class="
                                                row.mortality_count > 0
                                                    ? 'font-semibold text-rose-600 dark:text-rose-400'
                                                    : 'text-muted-foreground'
                                            "
                                        >
                                            {{
                                                row.mortality_count.toLocaleString()
                                            }}
                                        </div>
                                        <div
                                            v-if="row.culled > 0"
                                            class="text-xs text-muted-foreground"
                                        >
                                            {{ row.natural_dead }}d ·
                                            {{ row.culled }}c
                                        </div>
                                    </td>
                                    <td
                                        class="max-w-[200px] truncate py-2.5 text-xs text-foreground"
                                        :title="row.drugs || ''"
                                    >
                                        {{ row.drugs || '—' }}
                                    </td>
                                </tr>
                            </tbody>
                            <tfoot>
                                <tr
                                    class="border-t-2 border-border bg-muted/30 font-semibold text-foreground"
                                >
                                    <td class="py-2.5 pr-3" colspan="3">
                                        Total
                                    </td>
                                    <td
                                        class="py-2.5 pr-3 text-right whitespace-nowrap"
                                    >
                                        {{
                                            dailyPenSummary.totals.crates_whole.toLocaleString()
                                        }}
                                        cr
                                        <span
                                            v-if="
                                                dailyPenSummary.totals
                                                    .loose_eggs > 0
                                            "
                                            class="text-xs font-normal text-muted-foreground"
                                        >
                                            +
                                            {{
                                                dailyPenSummary.totals
                                                    .loose_eggs
                                            }}
                                        </span>
                                    </td>
                                    <td
                                        class="py-2.5 pr-3 text-right whitespace-nowrap"
                                    >
                                        {{
                                            dailyPenSummary.totals.production_pct.toFixed(
                                                1,
                                            )
                                        }}%
                                    </td>
                                    <td
                                        class="py-2.5 pr-3 text-right whitespace-nowrap"
                                    >
                                        {{ dailyPenSummary.totals.feed_bags }}
                                    </td>
                                    <td
                                        class="py-2.5 pr-3 text-right whitespace-nowrap"
                                    >
                                        <div>
                                            {{
                                                dailyPenSummary.totals.remaining_birds.toLocaleString()
                                            }}
                                            left
                                        </div>
                                        <div
                                            class="text-xs font-normal text-muted-foreground"
                                        >
                                            of
                                            {{
                                                dailyPenSummary.totals.opening_birds.toLocaleString()
                                            }}
                                        </div>
                                    </td>
                                    <td
                                        class="py-2.5 pr-3 text-right whitespace-nowrap"
                                        :class="
                                            dailyPenSummary.totals
                                                .mortality_count > 0
                                                ? 'text-rose-600 dark:text-rose-400'
                                                : ''
                                        "
                                    >
                                        {{
                                            dailyPenSummary.totals.mortality_count.toLocaleString()
                                        }}
                                    </td>
                                    <td class="py-2.5" />
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            </SectionCard>

            <SectionCard
                v-if="mortalitySummary"
                title="Mortality Summary"
                :description="`${mortalitySummary.scope_label} — dead and removed (culled) birds.`"
            >
                <template #actions>
                    <Button
                        v-if="can('mortality.view')"
                        as-child
                        variant="ghost"
                        size="sm"
                    >
                        <Link :href="mortalityRoutes.index()">
                            <HeartPulse class="size-4" />
                            View Records
                        </Link>
                    </Button>
                </template>

                <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                    <div
                        class="rounded-lg border border-border/80 bg-muted/20 p-3.5"
                    >
                        <div class="text-xs font-medium text-muted-foreground">
                            Selected Day ({{ summaryDate }})
                        </div>
                        <div class="mt-1 text-xl font-bold text-foreground">
                            {{
                                mortalitySummary.selected_date.total.toLocaleString()
                            }}
                        </div>
                        <div class="mt-0.5 text-xs text-muted-foreground">
                            {{ mortalitySummary.selected_date.dead }} dead ·
                            {{ mortalitySummary.selected_date.culled }} culled
                        </div>
                    </div>
                    <div
                        class="rounded-lg border border-border/80 bg-muted/20 p-3.5"
                    >
                        <div class="text-xs font-medium text-muted-foreground">
                            This Week
                        </div>
                        <div class="mt-1 text-xl font-bold text-foreground">
                            {{ mortalitySummary.week.total.toLocaleString() }}
                        </div>
                        <div class="mt-0.5 text-xs text-muted-foreground">
                            {{ mortalitySummary.week.dead }} dead ·
                            {{ mortalitySummary.week.culled }} culled
                        </div>
                    </div>
                    <div
                        class="rounded-lg border border-border/80 bg-muted/20 p-3.5"
                    >
                        <div class="text-xs font-medium text-muted-foreground">
                            Last 30 Days
                        </div>
                        <div class="mt-1 text-xl font-bold text-foreground">
                            {{
                                mortalitySummary.last_30_days.total.toLocaleString()
                            }}
                        </div>
                        <div class="mt-0.5 text-xs text-muted-foreground">
                            Natural rate: {{ mortalitySummary.rate_30d_pct }}%
                        </div>
                    </div>
                    <div
                        class="rounded-lg border border-border/80 bg-muted/20 p-3.5"
                    >
                        <div class="text-xs font-medium text-muted-foreground">
                            All-Time Total
                        </div>
                        <div class="mt-1 text-xl font-bold text-foreground">
                            {{
                                mortalitySummary.all_time.total.toLocaleString()
                            }}
                        </div>
                        <div class="mt-0.5 text-xs text-muted-foreground">
                            {{ mortalitySummary.all_time.dead }} dead ·
                            {{ mortalitySummary.all_time.culled }} culled
                        </div>
                    </div>
                </div>

                <div
                    v-if="mortalitySummary.by_farm.length > 1"
                    class="mt-4 overflow-x-auto"
                >
                    <table class="w-full border-collapse text-left text-sm">
                        <thead>
                            <tr
                                class="border-b border-border text-xs font-semibold text-muted-foreground uppercase"
                            >
                                <th class="py-2 pr-4">Farm</th>
                                <th class="py-2 pr-4 text-right">
                                    Selected Day
                                </th>
                                <th class="py-2 pr-4 text-right">This Week</th>
                                <th class="py-2 pr-4 text-right">
                                    Last 30 Days
                                </th>
                                <th class="py-2 text-right">All-Time</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="farmRow in mortalitySummary.by_farm"
                                :key="farmRow.farm_id"
                                class="border-b border-border/60 last:border-0"
                            >
                                <td class="py-2 pr-4 font-medium">
                                    {{ farmRow.farm_name }}
                                </td>
                                <td class="py-2 pr-4 text-right">
                                    {{
                                        farmRow.selected_date_total.toLocaleString()
                                    }}
                                </td>
                                <td class="py-2 pr-4 text-right">
                                    {{ farmRow.week_total.toLocaleString() }}
                                </td>
                                <td class="py-2 pr-4 text-right">
                                    {{
                                        farmRow.last_30_days_total.toLocaleString()
                                    }}
                                </td>
                                <td
                                    class="py-2 text-right font-semibold text-foreground"
                                >
                                    {{
                                        farmRow.all_time_total.toLocaleString()
                                    }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </SectionCard>

            <SectionCard
                v-if="can('expenses.view') && expenseSummary"
                title="Daily & Weekly Expenses"
                description="Daily spending for the selected week and weekly totals for the last 6 weeks."
            >
                <template #actions>
                    <Button as-child variant="ghost" size="sm">
                        <Link :href="expensesRoutes.index()">
                            <Receipt class="size-4" />
                            View Expenses
                        </Link>
                    </Button>
                </template>

                <div class="mb-4 grid gap-3 sm:grid-cols-3">
                    <div
                        class="rounded-lg border border-border/80 bg-muted/20 p-3.5"
                    >
                        <div class="text-xs font-medium text-muted-foreground">
                            Expenses on {{ summaryDate }}
                        </div>
                        <div class="mt-1 text-xl font-bold text-foreground">
                            {{
                                formatMoney(expenseSummary.selected_date_total)
                            }}
                        </div>
                        <div class="mt-0.5 text-xs text-muted-foreground">
                            {{ expenseSummary.selected_date_count }} entries
                        </div>
                    </div>
                    <div
                        class="rounded-lg border border-border/80 bg-muted/20 p-3.5"
                    >
                        <div class="text-xs font-medium text-muted-foreground">
                            This Week Total
                        </div>
                        <div class="mt-1 text-xl font-bold text-foreground">
                            {{ formatMoney(expenseSummary.this_week_total) }}
                        </div>
                        <div class="mt-0.5 text-xs text-muted-foreground">
                            {{ expenseSummary.this_week_count }} entries ·
                            Mon–Sun
                        </div>
                    </div>
                    <div
                        v-if="can('sales.view') || can('expenses.view')"
                        class="rounded-lg border border-border/80 bg-muted/20 p-3.5"
                    >
                        <div class="text-xs font-medium text-muted-foreground">
                            30-Day Cash In vs Out
                        </div>
                        <div
                            class="mt-1 text-xl font-bold"
                            :class="
                                kpi.income_expenditure.net_cash_flow >= 0
                                    ? 'text-emerald-700 dark:text-emerald-400'
                                    : 'text-rose-600 dark:text-rose-400'
                            "
                        >
                            {{
                                formatMoney(
                                    kpi.income_expenditure.net_cash_flow,
                                )
                            }}
                        </div>
                        <div class="mt-0.5 text-xs text-muted-foreground">
                            In:
                            {{
                                formatMoney(
                                    kpi.income_expenditure.cash_collected,
                                )
                            }}
                            · Owed:
                            {{
                                formatMoney(
                                    kpi.income_expenditure.customer_receivables,
                                )
                            }}
                        </div>
                    </div>
                </div>

                <div class="grid gap-6 lg:grid-cols-2">
                    <div class="overflow-x-auto">
                        <h4
                            class="mb-2 text-xs font-semibold text-muted-foreground uppercase"
                        >
                            Daily Expenses (This Week)
                        </h4>
                        <table class="w-full border-collapse text-left text-sm">
                            <thead>
                                <tr
                                    class="border-b border-border text-xs font-semibold text-muted-foreground uppercase"
                                >
                                    <th class="py-2 pr-3">Day</th>
                                    <th class="py-2 pr-3 text-right">
                                        Entries
                                    </th>
                                    <th class="py-2 text-right">Amount</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="day in expenseSummary.daily_breakdown"
                                    :key="day.date"
                                    class="border-b border-border/60 last:border-0"
                                    :class="
                                        day.is_selected ? 'bg-primary/5' : ''
                                    "
                                >
                                    <td class="py-2 pr-3 font-medium">
                                        {{ day.day_label }}
                                        <span
                                            v-if="day.is_selected"
                                            class="ml-1 rounded bg-primary/15 px-1.5 py-0.5 text-[10px] font-semibold text-primary"
                                        >
                                            Selected
                                        </span>
                                    </td>
                                    <td
                                        class="py-2 pr-3 text-right text-muted-foreground"
                                    >
                                        {{ day.count }}
                                    </td>
                                    <td class="py-2 text-right font-medium">
                                        {{ formatMoney(day.total) }}
                                    </td>
                                </tr>
                            </tbody>
                            <tfoot>
                                <tr
                                    class="border-t-2 border-border bg-muted/30 font-semibold"
                                >
                                    <td class="py-2 pr-3">This Week Total</td>
                                    <td class="py-2 pr-3 text-right">
                                        {{ expenseSummary.this_week_count }}
                                    </td>
                                    <td class="py-2 text-right">
                                        {{
                                            formatMoney(
                                                expenseSummary.this_week_total,
                                            )
                                        }}
                                    </td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>

                    <div class="overflow-x-auto">
                        <h4
                            class="mb-2 text-xs font-semibold text-muted-foreground uppercase"
                        >
                            Weekly Expenses (Last 6 Weeks)
                        </h4>
                        <table class="w-full border-collapse text-left text-sm">
                            <thead>
                                <tr
                                    class="border-b border-border text-xs font-semibold text-muted-foreground uppercase"
                                >
                                    <th class="py-2 pr-3">Week</th>
                                    <th class="py-2 pr-3 text-right">
                                        Entries
                                    </th>
                                    <th class="py-2 text-right">Amount</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="wk in expenseSummary.weekly_breakdown"
                                    :key="wk.week_start"
                                    class="border-b border-border/60 last:border-0"
                                    :class="
                                        wk.is_current_week ? 'bg-primary/5' : ''
                                    "
                                >
                                    <td class="py-2 pr-3 font-medium">
                                        {{ wk.week_label }}
                                        <span
                                            v-if="wk.is_current_week"
                                            class="ml-1 rounded bg-primary/15 px-1.5 py-0.5 text-[10px] font-semibold text-primary"
                                        >
                                            Current
                                        </span>
                                    </td>
                                    <td
                                        class="py-2 pr-3 text-right text-muted-foreground"
                                    >
                                        {{ wk.count }}
                                    </td>
                                    <td class="py-2 text-right font-semibold">
                                        {{ formatMoney(wk.total) }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </SectionCard>

            <div class="grid gap-6 lg:grid-cols-12">
                <SectionCard
                    class="lg:col-span-7"
                    title="7-Day Egg Production"
                    description="Smooth daily trend compared to your 7-day average (crates)."
                >
                    <template #actions>
                        <div class="flex flex-wrap items-center gap-2 text-xs">
                            <span
                                class="inline-flex items-center gap-1 rounded-full bg-emerald-500/10 px-2.5 py-1 font-semibold text-emerald-700 dark:text-emerald-300"
                            >
                                Total: {{ eggTrendTotal.toLocaleString() }}
                            </span>
                            <span
                                class="inline-flex items-center gap-1 rounded-full bg-muted px-2.5 py-1 font-medium text-muted-foreground"
                            >
                                Avg: {{ eggTrendAvg.toLocaleString() }}/day
                            </span>
                            <span
                                class="inline-flex items-center gap-1 rounded-full bg-amber-500/10 px-2.5 py-1 font-medium text-amber-700 dark:text-amber-300"
                            >
                                Peak: {{ eggTrendPeak.toLocaleString() }}
                            </span>
                        </div>
                    </template>

                    <div class="h-64 pt-2">
                        <Line :data="chartData" :options="chartOptions" />
                    </div>
                </SectionCard>

                <SectionCard
                    v-if="can('alerts.view')"
                    class="lg:col-span-5"
                    title="Needs Your Attention"
                    description="Latest open farm alerts and warnings."
                >
                    <template #actions>
                        <Button as-child variant="ghost" size="sm">
                            <Link :href="alertsRoutes.index()">View All</Link>
                        </Button>
                    </template>

                    <div
                        v-if="openAlerts.length === 0"
                        class="py-8 text-center text-sm text-muted-foreground"
                    >
                        No open alerts right now. Everything looks normal.
                    </div>
                    <div v-else class="space-y-3">
                        <div
                            v-for="alert in openAlerts"
                            :key="alert.id"
                            class="flex items-start justify-between gap-3 rounded-lg border border-border/80 bg-muted/20 p-3"
                        >
                            <div class="space-y-0.5">
                                <div
                                    class="text-sm font-medium text-foreground"
                                >
                                    {{ alert.title }}
                                </div>
                                <div class="text-xs text-muted-foreground">
                                    {{ alert.farm_name }} •
                                    {{ alert.triggered_at }}
                                </div>
                            </div>
                            <StatusBadge
                                :status="alert.severity"
                                :label="alert.severity_label"
                            />
                        </div>
                    </div>
                </SectionCard>
            </div>

            <SectionCard
                v-if="weatherForecasts.length > 0"
                title="4-Day Outside Weather Forecast"
                description="External weather forecast for your farms (not inside-pen temperature sensors) to help prepare curtains and cool water early."
            >
                <template #actions>
                    <Button
                        v-if="can('alerts.view')"
                        as-child
                        variant="outline"
                        size="sm"
                    >
                        <Link :href="alertsRoutes.index()">
                            <CloudSun class="size-4" />
                            Full Weather & Alerts
                        </Link>
                    </Button>
                </template>

                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <div
                        v-for="w in weatherForecasts.slice(0, 4)"
                        :key="w.id"
                        class="space-y-1.5 rounded-lg border border-border bg-muted/20 p-3"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs font-semibold text-foreground">
                                {{ w.farm_name }} • {{ w.forecast_date }}
                            </span>
                            <StatusBadge
                                :status="w.stress_level"
                                :label="w.stress_level_label"
                            />
                        </div>
                        <div class="text-sm font-bold text-foreground">
                            {{ w.temp_min_c }}°C – {{ w.temp_max_c }}°C
                            <span
                                class="text-xs font-normal text-muted-foreground"
                            >
                                ({{ w.humidity_max_pct }}% humidity)
                            </span>
                        </div>
                        <p class="text-xs text-muted-foreground">
                            {{ w.advisory_summary }}
                        </p>
                    </div>
                </div>
            </SectionCard>

            <SectionCard
                v-if="farmComparison.length > 0"
                title="Farm Comparison (Last 30 Days)"
                description="Side-by-side summary of birds, egg laying, feed stock, and cash flow."
            >
                <div class="overflow-x-auto">
                    <table class="w-full border-collapse text-left text-sm">
                        <thead>
                            <tr
                                class="border-b border-border text-xs font-semibold text-muted-foreground uppercase"
                            >
                                <th class="py-2 pr-4">Farm</th>
                                <th class="py-2 pr-4 text-right">Live Birds</th>
                                <th class="py-2 pr-4 text-right">
                                    Today Crates
                                </th>
                                <th class="py-2 pr-4 text-right">
                                    Laying Rate
                                </th>
                                <th class="py-2 pr-4 text-right">
                                    Natural Deaths %
                                </th>
                                <th class="py-2 pr-4 text-right">Feed Left</th>
                                <th
                                    v-if="
                                        can('sales.view') ||
                                        can('expenses.view')
                                    "
                                    class="py-2 text-right"
                                >
                                    Net Cash (30d)
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="row in farmComparison"
                                :key="row.farm_id"
                                class="border-b border-border/60 last:border-0"
                            >
                                <td class="py-2.5 pr-4 font-medium">
                                    {{ row.name }}
                                    <span class="text-xs text-muted-foreground">
                                        ({{ row.code }})
                                    </span>
                                </td>
                                <td class="py-2.5 pr-4 text-right">
                                    {{ row.live_birds.toLocaleString() }}
                                </td>
                                <td class="py-2.5 pr-4 text-right">
                                    {{ row.today_crates }}
                                </td>
                                <td class="py-2.5 pr-4 text-right">
                                    {{ row.today_hen_day_pct }}%
                                </td>
                                <td class="py-2.5 pr-4 text-right">
                                    {{ row.natural_mortality_pct }}%
                                </td>
                                <td class="py-2.5 pr-4 text-right">
                                    {{
                                        row.feed_days_remaining !== null
                                            ? `~${row.feed_days_remaining} days`
                                            : '—'
                                    }}
                                </td>
                                <td
                                    v-if="
                                        can('sales.view') ||
                                        can('expenses.view')
                                    "
                                    class="py-2.5 text-right font-semibold"
                                >
                                    {{ formatMoney(row.net_cash_flow) }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </SectionCard>

            <div class="grid gap-6 lg:grid-cols-12">
                <SectionCard
                    class="lg:col-span-6"
                    title="Farm Locations & Pens"
                    description="Capacity and bird numbers at each farm."
                >
                    <EmptyState
                        v-if="farms.length === 0"
                        title="No farms assigned"
                        message="Ask an administrator to assign you to a farm."
                        :icon="Building2"
                    />
                    <div v-else class="space-y-4">
                        <div
                            v-for="farm in farms"
                            :key="farm.id"
                            class="rounded-lg border border-border/80 bg-muted/20 p-4"
                        >
                            <div class="flex items-start justify-between gap-2">
                                <div>
                                    <Link
                                        :href="farmsRoutes.show(farm.id)"
                                        class="font-semibold text-foreground hover:text-primary"
                                    >
                                        {{ farm.name }}
                                    </Link>
                                    <p class="text-xs text-muted-foreground">
                                        {{ farm.location }} •
                                        {{ farm.pens_count }} pens
                                    </p>
                                </div>
                                <StatusBadge :status="farm.status" />
                            </div>
                            <div
                                class="mt-3 flex justify-between text-xs text-muted-foreground"
                            >
                                <span
                                    >{{
                                        farm.current_population.toLocaleString()
                                    }}
                                    /
                                    {{ farm.capacity.toLocaleString() }}
                                    birds</span
                                >
                                <span class="font-semibold text-foreground"
                                    >{{ farm.utilization_pct }}%</span
                                >
                            </div>
                            <div
                                class="mt-1.5 h-2 overflow-hidden rounded-full bg-muted"
                            >
                                <div
                                    class="h-full rounded-full bg-primary"
                                    :style="{
                                        width: `${Math.min(farm.utilization_pct, 100)}%`,
                                    }"
                                />
                            </div>
                        </div>
                    </div>
                </SectionCard>

                <SectionCard
                    v-if="can('bookings.view')"
                    class="lg:col-span-6"
                    title="Next Customer Egg Pickups"
                    description="Waiting egg bookings at the top of the queue."
                >
                    <template #actions>
                        <Button as-child variant="ghost" size="sm">
                            <Link :href="bookingsRoutes.index()">
                                <CalendarClock class="size-4" />
                                Open Queue
                            </Link>
                        </Button>
                    </template>

                    <div
                        v-if="upcomingBookings.length === 0"
                        class="py-8 text-center text-sm text-muted-foreground"
                    >
                        No customer egg bookings waiting right now.
                    </div>
                    <div v-else class="space-y-3">
                        <div
                            v-for="bk in upcomingBookings"
                            :key="bk.id"
                            class="flex items-center justify-between rounded-lg border border-border/80 bg-muted/20 p-3 text-sm"
                        >
                            <div>
                                <div class="font-medium text-foreground">
                                    {{ bk.customer_name }}
                                    <span class="text-xs text-muted-foreground"
                                        >({{ bk.booking_reference }})</span
                                    >
                                </div>
                                <div class="text-xs text-muted-foreground">
                                    {{ bk.crates_remaining }} crates left •
                                    {{ bk.farm_name }} • Promised
                                    {{ bk.promised_date }}
                                </div>
                            </div>
                            <span
                                v-if="bk.is_at_risk"
                                class="inline-flex items-center gap-1 rounded-full bg-rose-100 px-2 py-0.5 text-xs font-semibold text-rose-700 dark:bg-rose-950/60 dark:text-rose-300"
                            >
                                <AlertTriangle class="size-3" />
                                Late Risk
                            </span>
                            <CheckCircle2
                                v-else
                                class="size-4 text-emerald-600"
                            />
                        </div>
                    </div>
                </SectionCard>

                <SectionCard
                    v-else-if="can('audit-logs.view')"
                    class="lg:col-span-6"
                    title="Recent Activity"
                >
                    <template #actions>
                        <Button as-child variant="ghost" size="sm">
                            <Link :href="adminRoutes.auditLogs.index()"
                                >View All</Link
                            >
                        </Button>
                    </template>
                    <div class="space-y-2 text-sm">
                        <div
                            v-for="entry in recentAuditLogs"
                            :key="entry.id"
                            class="flex items-center justify-between border-b border-border/60 py-1.5 last:border-0"
                        >
                            <span
                                >{{ entry.auditable_type }} —
                                {{ entry.user_name }}</span
                            >
                            <StatusBadge :status="entry.action" />
                        </div>
                    </div>
                </SectionCard>
            </div>
        </PageContainer>
    </div>
</template>
