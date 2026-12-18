<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Bell, Check, CheckCheck, ExternalLink } from '@lucide/vue';
import DataTable, {
    type DataTableColumn,
} from '@/components/pfims/DataTable.vue';
import PageContainer from '@/components/pfims/PageContainer.vue';
import PageHeader from '@/components/pfims/PageHeader.vue';
import StatCard from '@/components/pfims/StatCard.vue';
import StatusBadge from '@/components/pfims/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
import notificationsRoutes from '@/routes/notifications';
import type { PaginatedData } from '@/types';

type NotificationRow = {
    id: string;
    category: string;
    severity: string;
    title: string;
    message: string;
    farm_name: string | null;
    action_url: string;
    action_label: string;
    is_read: boolean;
    read_at: string | null;
    created_at_human: string;
};

const props = defineProps<{
    notificationsList: PaginatedData<NotificationRow>;
    filters: {
        filter: 'all' | 'unread';
        per_page: number;
    };
    summary: {
        unread_count: number;
        total_count: number;
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Notifications', href: notificationsRoutes.index() },
        ],
    },
});

const columns: DataTableColumn[] = [
    { key: 'created_at_human', label: 'When' },
    { key: 'severity', label: 'Level' },
    { key: 'title', label: 'Message' },
    { key: 'is_read', label: 'Status' },
    { key: 'actions', label: 'Actions', align: 'right' },
];

function setFilter(next: 'all' | 'unread'): void {
    router.get(
        notificationsRoutes.index.url({
            query: { filter: next },
        }),
        {},
        { preserveState: true, replace: true },
    );
}

function markAsRead(id: string): void {
    router.post(notificationsRoutes.read.url(id), {}, { preserveScroll: true });
}

function markAllAsRead(): void {
    router.post(
        notificationsRoutes.readAll.url(),
        {},
        { preserveScroll: true },
    );
}
</script>

<template>
    <div>
        <Head title="Notifications" />

        <PageContainer>
            <PageHeader
                title="Notifications"
                subtitle="Important farm updates, approvals, bookings, stock transfers, and alerts."
            >
                <template #actions>
                    <Button
                        v-if="summary.unread_count > 0"
                        variant="outline"
                        @click="markAllAsRead"
                    >
                        <CheckCheck class="size-4" />
                        Mark All Read
                    </Button>
                </template>
            </PageHeader>

            <div class="grid gap-4 sm:grid-cols-2">
                <StatCard
                    label="Unread Notifications"
                    :value="summary.unread_count"
                    :icon="Bell"
                    :tone="summary.unread_count > 0 ? 'amber' : 'slate'"
                />
                <StatCard
                    label="Total Messages"
                    :value="summary.total_count"
                    tone="slate"
                />
            </div>

            <DataTable
                :columns="columns"
                :paginator="notificationsList"
                empty-title="No notifications yet"
                empty-message="You are all caught up. Important updates will show up here."
                :empty-icon="Bell"
            >
                <template #filters>
                    <div class="flex items-center gap-2">
                        <Button
                            size="sm"
                            :variant="
                                props.filters.filter === 'all'
                                    ? 'default'
                                    : 'outline'
                            "
                            @click="setFilter('all')"
                        >
                            All Notifications
                        </Button>
                        <Button
                            size="sm"
                            :variant="
                                props.filters.filter === 'unread'
                                    ? 'default'
                                    : 'outline'
                            "
                            @click="setFilter('unread')"
                        >
                            Unread Only ({{ summary.unread_count }})
                        </Button>
                    </div>
                </template>

                <template #cell-severity="{ row }">
                    <StatusBadge :status="row.severity" />
                </template>

                <template #cell-title="{ row }">
                    <div class="max-w-[260px]">
                        <div
                            class="truncate font-medium"
                            :class="
                                row.is_read
                                    ? 'text-muted-foreground'
                                    : 'text-foreground'
                            "
                            :title="row.title"
                        >
                            {{ row.title }}
                        </div>
                        <div
                            class="truncate text-xs text-muted-foreground"
                            :title="row.message"
                        >
                            {{ row.message }}
                        </div>
                        <div
                            v-if="row.farm_name"
                            class="mt-0.5 truncate text-xs text-muted-foreground"
                        >
                            {{ row.farm_name }} • {{ row.category }}
                        </div>
                    </div>
                </template>

                <template #cell-is_read="{ row }">
                    <StatusBadge
                        :status="row.is_read ? 'inactive' : 'open'"
                        :label="row.is_read ? 'Read' : 'New'"
                    />
                </template>

                <template #cell-actions="{ row }">
                    <div class="flex justify-end gap-2">
                        <Button
                            v-if="!row.is_read"
                            size="sm"
                            variant="outline"
                            @click="markAsRead(row.id)"
                        >
                            <Check class="size-4" />
                            Mark Read
                        </Button>
                        <Button size="sm" variant="ghost" as-child>
                            <Link :href="row.action_url">
                                <ExternalLink class="size-4" />
                                {{ row.action_label }}
                            </Link>
                        </Button>
                    </div>
                </template>
            </DataTable>
        </PageContainer>
    </div>
</template>
