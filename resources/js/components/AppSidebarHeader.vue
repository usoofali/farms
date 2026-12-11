<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { Bell, CheckCheck, MapPin } from '@lucide/vue';
import { computed } from 'vue';
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { SidebarTrigger } from '@/components/ui/sidebar';
import activeFarmRoutes from '@/routes/active-farm';
import notificationsRoutes from '@/routes/notifications';
import type { BreadcrumbItem } from '@/types';
import type { NotificationPreview } from '@/types/global';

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
const unreadCount = computed(() => page.props.notifications?.unread_count ?? 0);
const recentNotifications = computed(
    () => page.props.notifications?.recent ?? [],
);

function switchFarm(event: Event): void {
    const value = (event.target as HTMLSelectElement).value;
    const farmId = value === '' ? null : Number(value);

    router.post(
        activeFarmRoutes.switch.url(),
        { farm_id: farmId },
        { preserveScroll: true },
    );
}

function openNotification(item: NotificationPreview): void {
    if (!item.is_read) {
        router.post(
            notificationsRoutes.read.url(item.id),
            {},
            {
                preserveScroll: true,
                onSuccess: () => {
                    router.visit(item.action_url);
                },
            },
        );
        return;
    }

    router.visit(item.action_url);
}

function markAllRead(): void {
    router.post(
        notificationsRoutes.readAll.url(),
        {},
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

        <div class="flex shrink-0 items-center gap-2 sm:gap-3">
            <div v-if="farms.length > 0" class="flex items-center gap-2">
                <MapPin class="hidden size-4 text-primary sm:block" />
                <select
                    aria-label="Active farm scope"
                    :value="activeFarmId === null ? '' : String(activeFarmId)"
                    class="h-9 max-w-[160px] rounded-lg border border-input bg-background px-2.5 text-xs font-medium text-foreground shadow-xs outline-none focus:border-ring focus:ring-2 focus:ring-ring/30 sm:max-w-[220px]"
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

            <DropdownMenu>
                <DropdownMenuTrigger as-child>
                    <Button
                        variant="outline"
                        size="icon"
                        class="relative h-9 w-9"
                        aria-label="Notifications"
                    >
                        <Bell class="size-4" />
                        <span
                            v-if="unreadCount > 0"
                            class="absolute -top-1 -right-1 flex h-4 min-w-4 items-center justify-center rounded-full bg-rose-600 px-1 text-[10px] font-bold text-white"
                        >
                            {{ unreadCount > 9 ? '9+' : unreadCount }}
                        </span>
                    </Button>
                </DropdownMenuTrigger>

                <DropdownMenuContent align="end" class="w-80">
                    <DropdownMenuLabel
                        class="flex items-center justify-between gap-2"
                    >
                        <span>Notifications</span>
                        <button
                            v-if="unreadCount > 0"
                            type="button"
                            class="inline-flex items-center gap-1 text-xs font-medium text-primary hover:underline"
                            @click="markAllRead"
                        >
                            <CheckCheck class="size-3.5" />
                            Mark all read
                        </button>
                    </DropdownMenuLabel>
                    <DropdownMenuSeparator />

                    <div
                        v-if="recentNotifications.length === 0"
                        class="px-3 py-6 text-center text-xs text-muted-foreground"
                    >
                        No notifications right now.
                    </div>

                    <template v-else>
                        <DropdownMenuItem
                            v-for="item in recentNotifications"
                            :key="item.id"
                            class="flex cursor-pointer flex-col items-start gap-0.5 py-2.5"
                            @click="openNotification(item)"
                        >
                            <div
                                class="flex w-full items-center justify-between gap-2"
                            >
                                <span
                                    class="truncate text-xs font-semibold"
                                    :class="
                                        item.is_read
                                            ? 'text-muted-foreground'
                                            : 'text-foreground'
                                    "
                                >
                                    {{ item.title }}
                                </span>
                                <span
                                    v-if="!item.is_read"
                                    class="size-2 shrink-0 rounded-full bg-primary"
                                />
                            </div>
                            <p
                                class="line-clamp-2 text-xs text-muted-foreground"
                            >
                                {{ item.message }}
                            </p>
                            <span class="text-[10px] text-muted-foreground">
                                {{ item.created_at_human }}
                                <span v-if="item.farm_name">
                                    • {{ item.farm_name }}
                                </span>
                            </span>
                        </DropdownMenuItem>
                    </template>

                    <DropdownMenuSeparator />
                    <DropdownMenuItem as-child>
                        <Link
                            :href="notificationsRoutes.index()"
                            class="w-full justify-center text-xs font-semibold text-primary"
                        >
                            View All Notifications
                        </Link>
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </div>
    </header>
</template>
