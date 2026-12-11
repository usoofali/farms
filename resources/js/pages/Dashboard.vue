<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    AlertTriangle,
    BellRing,
    Bird,
    Building2,
    CalendarClock,
    CheckCircle2,
    ClipboardCheck,
    CloudSun,
    Egg,
    Plus,
    TrendingUp,
    Wallet,
    Warehouse,
} from '@lucide/vue';
import {
    BarElement,
    CategoryScale,
    Chart as ChartJS,
    Legend,
    LinearScale,
    Title,
    Tooltip,
} from 'chart.js';
import { computed } from 'vue';
import { Bar } from 'vue-chartjs';
import EmptyState from '@/components/pfims/EmptyState.vue';
import PageContainer from '@/components/pfims/PageContainer.vue';
import PageHeader from '@/components/pfims/PageHeader.vue';
import SectionCard from '@/components/pfims/SectionCard.vue';
import StatCard from '@/components/pfims/StatCard.vue';
import StatusBadge from '@/components/pfims/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { usePermission } from '@/composables/usePermission';
import { dashboard } from '@/routes';
import adminRoutes from '@/routes/admin';
import alertsRoutes from '@/routes/alerts';
import bookingsRoutes from '@/routes/bookings';
import dailyLogRoutes from '@/routes/daily-log';
import farmsRoutes from '@/routes/farms';
import pensRoutes from '@/routes/pens';
import reportsRoutes from '@/routes/reports';

ChartJS.register(
    CategoryScale,
    LinearScale,
    BarElement,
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

const chartData = computed(() => ({
    labels: props.eggTrend.labels,
    datasets: [
        {
            label: 'Egg Crates Collected',
            backgroundColor: '#0f766e',
            borderRadius: 6,
            data: props.eggTrend.crates,
        },
    ],
}));

const chartOptions = {
    responsive: true,
    maintainAspectRatio: false,
    plugins: {
        legend: { display: false },
    },
    scales: {
        y: {
            beginAtZero: true,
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
                subtitle="Daily bird counts, egg laying, cash flow, weather risk, and urgent alerts."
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
                    <Button
                        v-if="can('farms.create')"
                        as-child
                        variant="outline"
                    >
                        <Link :href="farmsRoutes.create()">
                            <Plus class="size-4" />
                            Add Farm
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
                    label="Eggs Collected Today"
                    :value="`${kpi.today_crates} crates`"
                    :hint="`Laying rate: ${kpi.today_hen_day_pct}% • 30-day total: ${kpi.period_crates} crates`"
                    :icon="Egg"
                    tone="emerald"
                />
                <StatCard
                    label="Open Alerts"
                    :value="openAlerts.length"
                    :hint="
                        kpi.feed_days_remaining !== null
                            ? `Feed left: ~${kpi.feed_days_remaining} day(s)`
                            : 'Check feed, health, & weather'
                    "
                    :icon="BellRing"
                    :tone="openAlerts.length > 0 ? 'amber' : 'slate'"
                />
                <StatCard
                    v-if="can('sales.view') || can('expenses.view')"
                    label="30-Day Cash In vs Out"
                    :value="formatMoney(kpi.income_expenditure.net_cash_flow)"
                    :hint="`In: ${formatMoney(kpi.income_expenditure.cash_collected)} • Owed: ${formatMoney(kpi.income_expenditure.customer_receivables)}`"
                    :icon="Wallet"
                    :tone="
                        kpi.income_expenditure.net_cash_flow >= 0
                            ? 'emerald'
                            : 'rose'
                    "
                />
                <StatCard
                    v-else
                    label="Active Pens"
                    :value="stats.active_pens"
                    :hint="`Out of ${stats.total_pens} total pens`"
                    :icon="Warehouse"
                    tone="slate"
                />
            </div>

            <div class="grid gap-6 lg:grid-cols-12">
                <SectionCard
                    class="lg:col-span-7"
                    title="7-Day Egg Collection (Crates)"
                    description="Total crates collected each day across your farms."
                >
                    <div class="h-64">
                        <Bar :data="chartData" :options="chartOptions" />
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
