<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { BarChart3, Download, FileSpreadsheet, FileText } from '@lucide/vue';
import { ref } from 'vue';
import EmptyState from '@/components/pfims/EmptyState.vue';
import PageContainer from '@/components/pfims/PageContainer.vue';
import PageHeader from '@/components/pfims/PageHeader.vue';
import SectionCard from '@/components/pfims/SectionCard.vue';
import StatCard from '@/components/pfims/StatCard.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { usePermission } from '@/composables/usePermission';
import { dashboard } from '@/routes';
import reportsRoutes from '@/routes/reports';
import type { FarmSummary } from '@/types';

const props = defineProps<{
    report: {
        type: string;
        title: string;
        subtitle: string;
        columns: string[];
        rows: string[][];
        totals: Record<string, string>;
    };
    kpi: {
        survival_pct: number;
        natural_mortality_pct: number;
        culling_pct: number;
        period_hen_day_pct: number;
        feed_per_bird_day_grams: number;
        fcr_value: number | null;
        fcr_basis: string;
        feed_cost_coverage_pct: number | null;
        income_expenditure: {
            cash_collected: number;
            expenses_total: number;
            net_cash_flow: number;
        };
    };
    filters: {
        type: string;
        farm_id: number | null;
        from: string;
        to: string;
    };
    farms: FarmSummary[];
    reportTypes: Array<{ value: string; label: string }>;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Reports', href: reportsRoutes.index() },
        ],
    },
});

const { can } = usePermission();

const reportType = ref(props.filters.type);
const farmFilter = ref(
    props.filters.farm_id !== null ? String(props.filters.farm_id) : '',
);
const fromDate = ref(props.filters.from);
const toDate = ref(props.filters.to);

function loadReport(): void {
    router.get(
        reportsRoutes.index.url({
            query: {
                type: reportType.value,
                farm_id: farmFilter.value || undefined,
                from: fromDate.value,
                to: toDate.value,
            },
        }),
        {},
        { preserveState: true, replace: true },
    );
}

function csvDownloadUrl(): string {
    return reportsRoutes.export.csv.url({
        query: {
            type: reportType.value,
            farm_id: farmFilter.value || undefined,
            from: fromDate.value,
            to: toDate.value,
        },
    });
}

function pdfDownloadUrl(): string {
    return reportsRoutes.export.pdf.url({
        query: {
            type: reportType.value,
            farm_id: farmFilter.value || undefined,
            from: fromDate.value,
            to: toDate.value,
        },
    });
}

function fcrDisplay(): string {
    if (props.kpi.fcr_value === null) {
        return 'Need egg weight';
    }
    const suffix =
        props.kpi.fcr_basis === 'measured' ? ' (measured)' : ' (estimated)';
    return `${props.kpi.fcr_value}${suffix}`;
}
</script>

<template>
    <div>
        <Head title="Farm Reports" />

        <PageContainer>
            <PageHeader
                title="Farm Reports & KPIs"
                subtitle="Check production numbers, money in vs money out, and download CSV or PDF copies."
            >
                <template #actions>
                    <Button
                        v-if="can('reports.export')"
                        variant="outline"
                        as-child
                    >
                        <a :href="csvDownloadUrl()">
                            <FileSpreadsheet class="size-4" />
                            Export CSV (Excel)
                        </a>
                    </Button>
                    <Button v-if="can('reports.export')" as-child>
                        <a :href="pdfDownloadUrl()">
                            <FileText class="size-4" />
                            Download PDF
                        </a>
                    </Button>
                </template>
            </PageHeader>

            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <StatCard
                    label="30-Day Laying Rate"
                    :value="`${kpi.period_hen_day_pct}%`"
                    :hint="`Survival: ${kpi.survival_pct}%`"
                    tone="emerald"
                />
                <StatCard
                    label="30-Day Natural Deaths vs Culling"
                    :value="`${kpi.natural_mortality_pct}%`"
                    :hint="`Culled: ${kpi.culling_pct}%`"
                    tone="slate"
                />
                <StatCard
                    label="Feed Conversion (FCR)"
                    :value="fcrDisplay()"
                    :hint="`Feed/bird/day: ${kpi.feed_per_bird_day_grams}g`"
                    tone="slate"
                />
                <StatCard
                    label="Egg Value vs Feed Cost"
                    :value="
                        kpi.feed_cost_coverage_pct !== null
                            ? `${kpi.feed_cost_coverage_pct}%`
                            : '—'
                    "
                    hint=">100% means eggs cover feed"
                    :tone="
                        (kpi.feed_cost_coverage_pct ?? 100) >= 110
                            ? 'emerald'
                            : 'amber'
                    "
                />
            </div>

            <SectionCard :title="report.title" :description="report.subtitle">
                <form
                    class="mb-4 flex flex-col gap-3 rounded-lg border border-border bg-muted/20 p-3 sm:flex-row sm:items-center"
                    @submit.prevent="loadReport"
                >
                    <select
                        v-model="reportType"
                        class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                        @change="loadReport"
                    >
                        <option
                            v-for="rt in reportTypes"
                            :key="rt.value"
                            :value="rt.value"
                        >
                            {{ rt.label }}
                        </option>
                    </select>
                    <select
                        v-model="farmFilter"
                        class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                        @change="loadReport"
                    >
                        <option value="">All Farms</option>
                        <option
                            v-for="f in farms"
                            :key="f.id"
                            :value="String(f.id)"
                        >
                            {{ f.name }}
                        </option>
                    </select>
                    <Input v-model="fromDate" type="date" class="sm:w-40" />
                    <Input v-model="toDate" type="date" class="sm:w-40" />
                    <Button type="submit" variant="secondary">
                        <Download class="size-4" />
                        Run Report
                    </Button>
                </form>

                <EmptyState
                    v-if="report.rows.length === 0"
                    title="No records for this report"
                    message="Try choosing a wider date range or another farm."
                    :icon="BarChart3"
                />

                <div v-else class="space-y-4">
                    <div class="overflow-x-auto">
                        <table class="w-full border-collapse text-left text-sm">
                            <thead>
                                <tr
                                    class="border-b border-border bg-muted/40 text-xs font-semibold text-muted-foreground uppercase"
                                >
                                    <th
                                        v-for="col in report.columns"
                                        :key="col"
                                        class="px-3 py-2.5"
                                    >
                                        {{ col }}
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="(row, rIdx) in report.rows"
                                    :key="rIdx"
                                    class="border-b border-border/60 last:border-0"
                                >
                                    <td
                                        v-for="(cell, cIdx) in row"
                                        :key="cIdx"
                                        class="px-3 py-2.5"
                                    >
                                        {{ cell }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div
                        v-if="Object.keys(report.totals).length > 0"
                        class="flex flex-wrap gap-6 rounded-lg border border-border bg-muted/30 p-4 text-sm"
                    >
                        <div
                            v-for="(val, key) in report.totals"
                            :key="key"
                            class="space-y-0.5"
                        >
                            <div class="text-xs text-muted-foreground">
                                {{ key }}
                            </div>
                            <div class="font-bold text-foreground">
                                {{ val }}
                            </div>
                        </div>
                    </div>
                </div>
            </SectionCard>
        </PageContainer>
    </div>
</template>
