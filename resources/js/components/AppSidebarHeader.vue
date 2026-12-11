<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { MapPin } from '@lucide/vue';
import { computed } from 'vue';
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import { SidebarTrigger } from '@/components/ui/sidebar';
import activeFarmRoutes from '@/routes/active-farm';
import type { BreadcrumbItem } from '@/types';

withDefaults(
    defineProps<{
        breadcrumbs?: BreadcrumbItem[];
    }>(),
    {
        breadcrumbs: () => [],
    },
);

const page = usePage();

const farms = computed(() => page.props.auth?.farms ?? []);
const hasAllFarmsAccess = computed(
    () => page.props.auth?.hasAllFarmsAccess ?? false,
);
const activeFarmId = computed(() => page.props.activeFarmId);

function switchFarm(event: Event): void {
    const value = (event.target as HTMLSelectElement).value;
    const farmId = value === '' ? null : Number(value);

    router.post(
        activeFarmRoutes.switch.url(),
        { farm_id: farmId },
        { preserveScroll: true },
    );
}
</script>

<template>
    <header
        class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-border/80 bg-card/80 px-4 backdrop-blur-xs transition-[width,height] ease-linear group-has-data-[collapsible=icon]/sidebar-wrapper:h-12 sm:px-6"
    >
        <div class="flex min-w-0 items-center gap-2">
            <SidebarTrigger class="-ml-1" />
            <template v-if="breadcrumbs && breadcrumbs.length > 0">
                <Breadcrumbs :breadcrumbs="breadcrumbs" />
            </template>
        </div>

        <div v-if="farms.length > 0" class="flex shrink-0 items-center gap-2">
            <MapPin class="hidden size-4 text-primary sm:block" />
            <select
                aria-label="Active farm scope"
                :value="activeFarmId === null ? '' : String(activeFarmId)"
                class="h-9 max-w-[180px] rounded-lg border border-input bg-background px-2.5 text-xs font-medium text-foreground shadow-xs outline-none focus:border-ring focus:ring-2 focus:ring-ring/30 sm:max-w-[220px]"
                @change="switchFarm"
            >
                <option v-if="hasAllFarmsAccess" value="">All Farms</option>
                <option
                    v-for="farm in farms"
                    :key="farm.id"
                    :value="String(farm.id)"
                >
                    {{ farm.name }} ({{ farm.code }})
                </option>
            </select>
        </div>
    </header>
</template>
