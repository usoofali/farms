<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Bird, Building2, CheckCircle2, Plus, Warehouse } from '@lucide/vue';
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
import farmsRoutes from '@/routes/farms';
import pensRoutes from '@/routes/pens';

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

defineProps<{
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
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Dashboard',
                href: dashboard(),
            },
        ],
    },
});

const { can } = usePermission();
</script>

<template>
    <Head title="Dashboard" />

    <PageContainer>
        <PageHeader
            title="Home"
            subtitle="Quick overview of your farms, pens, and birds."
        >
            <template #actions>
                <Button v-if="can('farms.create')" as-child size="sm">
                    <Link :href="farmsRoutes.create()">
                        <Plus class="size-4" />
                        Add Farm
                    </Link>
                </Button>
                <Button
                    v-if="can('pens.create')"
                    as-child
                    variant="outline"
                    size="sm"
                >
                    <Link :href="pensRoutes.create()">
                        <Plus class="size-4" />
                        Add Pen
                    </Link>
                </Button>
            </template>
        </PageHeader>

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <StatCard
                label="Your Farms"
                :value="stats.farms_count"
                hint="Active farm locations"
                :icon="Building2"
                tone="emerald"
            />
            <StatCard
                label="Working Pens"
                :value="`${stats.active_pens} / ${stats.total_pens}`"
                hint="Active out of total pens"
                :icon="Warehouse"
                tone="slate"
            />
            <StatCard
                label="Pen Space (Active)"
                :value="stats.active_capacity.toLocaleString()"
                :hint="`Planned total: ${stats.projected_capacity.toLocaleString()} birds`"
                :icon="Bird"
                tone="amber"
            />
            <StatCard
                label="Waiting Approval"
                :value="stats.pending_approvals"
                hint="Needs manager review"
                :icon="CheckCircle2"
                :tone="stats.pending_approvals > 0 ? 'rose' : 'emerald'"
            />
        </div>

        <div class="grid gap-6 lg:grid-cols-3">
            <SectionCard
                title="Farms & Pen Space"
                description="How many birds and pens each farm can hold."
                class="lg:col-span-2"
            >
                <EmptyState
                    v-if="farms.length === 0"
                    title="No farms assigned"
                    message="Ask your admin to assign a farm to your account."
                />

                <div v-else class="grid gap-4 sm:grid-cols-2">
                    <div
                        v-for="farm in farms"
                        :key="farm.id"
                        class="flex flex-col justify-between rounded-xl border border-border/80 bg-muted/20 p-4 transition-colors hover:border-primary/40"
                    >
                        <div class="space-y-2">
                            <div class="flex items-start justify-between gap-2">
                                <div>
                                    <p
                                        class="text-xs font-semibold tracking-wider text-primary uppercase"
                                    >
                                        {{ farm.code }}
                                    </p>
                                    <h3
                                        class="text-base font-bold text-foreground"
                                    >
                                        {{ farm.name }}
                                    </h3>
                                    <p class="text-xs text-muted-foreground">
                                        {{ farm.location }}
                                    </p>
                                </div>
                                <StatusBadge :status="farm.status" />
                            </div>

                            <div class="grid grid-cols-2 gap-2 pt-2 text-xs">
                                <div
                                    class="rounded-lg border border-border/60 bg-card p-2.5"
                                >
                                    <span class="text-muted-foreground"
                                        >Pens</span
                                    >
                                    <p
                                        class="mt-0.5 text-sm font-bold text-foreground"
                                    >
                                        {{ farm.pens_count }}
                                    </p>
                                </div>
                                <div
                                    class="rounded-lg border border-border/60 bg-card p-2.5"
                                >
                                    <span class="text-muted-foreground"
                                        >Capacity</span
                                    >
                                    <p
                                        class="mt-0.5 text-sm font-bold text-foreground"
                                    >
                                        {{ farm.capacity.toLocaleString() }}
                                    </p>
                                </div>
                            </div>
                        </div>

                        <div class="mt-4 space-y-1.5">
                            <div
                                class="flex items-center justify-between text-xs"
                            >
                                <span class="text-muted-foreground"
                                    >Space Used</span
                                >
                                <span class="font-semibold text-foreground">
                                    {{
                                        farm.current_population.toLocaleString()
                                    }}
                                    ({{ farm.utilization_pct }}%)
                                </span>
                            </div>
                            <div
                                class="h-2 w-full overflow-hidden rounded-full bg-muted"
                            >
                                <div
                                    class="h-full rounded-full bg-primary transition-all"
                                    :style="{
                                        width: `${Math.min(100, farm.utilization_pct)}%`,
                                    }"
                                />
                            </div>

                            <div v-if="can('farms.view')" class="pt-2">
                                <Button
                                    as-child
                                    variant="outline"
                                    size="sm"
                                    class="w-full"
                                >
                                    <Link :href="farmsRoutes.show(farm.id)">
                                        View Farm Details
                                    </Link>
                                </Button>
                            </div>
                        </div>
                    </div>
                </div>
            </SectionCard>

            <SectionCard
                title="Recent Activity"
                description="Latest updates made by staff."
            >
                <template v-if="can('audit-logs.view')" #actions>
                    <Button as-child variant="ghost" size="sm">
                        <Link :href="adminRoutes.auditLogs.index()"
                            >View All</Link
                        >
                    </Button>
                </template>

                <EmptyState
                    v-if="
                        !can('audit-logs.view') || recentAuditLogs.length === 0
                    "
                    title="No recent activity"
                    :message="
                        can('audit-logs.view')
                            ? 'Updates made by staff will show up here.'
                            : 'Only managers and admins can view activity logs.'
                    "
                />

                <ul v-else class="divide-y divide-border/70">
                    <li
                        v-for="entry in recentAuditLogs"
                        :key="entry.id"
                        class="flex items-start justify-between gap-3 py-3 first:pt-0 last:pb-0"
                    >
                        <div class="min-w-0 space-y-0.5">
                            <div class="flex items-center gap-2">
                                <StatusBadge :status="entry.action" />
                                <span
                                    class="truncate text-xs font-semibold text-foreground"
                                >
                                    {{ entry.auditable_type }}
                                    <template v-if="entry.auditable_id"
                                        >#{{ entry.auditable_id }}</template
                                    >
                                </span>
                            </div>
                            <p class="truncate text-xs text-muted-foreground">
                                By {{ entry.user_name }}
                                <template v-if="entry.farm_name">
                                    · {{ entry.farm_name }}</template
                                >
                            </p>
                        </div>
                        <span
                            class="shrink-0 text-[11px] text-muted-foreground"
                        >
                            {{ entry.created_at }}
                        </span>
                    </li>
                </ul>
            </SectionCard>
        </div>
    </PageContainer>
</template>
