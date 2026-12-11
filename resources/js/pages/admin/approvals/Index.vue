<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { Check, CheckCircle2, X } from '@lucide/vue';
import { ref } from 'vue';
import ConfirmModal from '@/components/pfims/ConfirmModal.vue';
import DataTable, {
    type DataTableColumn,
} from '@/components/pfims/DataTable.vue';
import PageContainer from '@/components/pfims/PageContainer.vue';
import PageHeader from '@/components/pfims/PageHeader.vue';
import StatusBadge from '@/components/pfims/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { useConfirm } from '@/composables/useConfirm';
import { usePermission } from '@/composables/usePermission';
import { dashboard } from '@/routes';
import adminRoutes from '@/routes/admin';
import type { PaginatedData } from '@/types';

type ApprovalRow = {
    id: number;
    farm_id: number;
    farm_name: string | null;
    action_type: string;
    reason: string;
    payload: Record<string, unknown>;
    status: string;
    requested_by: number;
    requester_name: string | null;
    reviewer_name: string | null;
    reviewed_at: string | null;
    review_notes: string | null;
    created_at: string | null;
};

const props = defineProps<{
    approvals: PaginatedData<ApprovalRow>;
    filters: {
        status: string;
        per_page: number;
    };
    statuses: Array<{ value: string; label: string }>;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Approval Queue', href: adminRoutes.approvals.index() },
        ],
    },
});

const page = usePage();
const { can } = usePermission();
const {
    state: confirmState,
    confirm,
    submit: confirmSubmit,
    close: confirmClose,
} = useConfirm();

const status = ref(props.filters.status);

const columns: DataTableColumn[] = [
    { key: 'action_type', label: 'Request Type' },
    { key: 'farm_name', label: 'Farm' },
    { key: 'requester_name', label: 'Requested By' },
    { key: 'reason', label: 'Reason' },
    { key: 'status', label: 'Status' },
    { key: 'actions', label: 'Review', align: 'right' },
];

function applyFilters(): void {
    router.get(
        adminRoutes.approvals.index.url(),
        { status: status.value || undefined },
        { preserveState: true, replace: true },
    );
}

function requestReview(
    item: ApprovalRow,
    decision: 'approve' | 'reject',
): void {
    const isApprove = decision === 'approve';

    confirm({
        title: isApprove ? 'Approve Request' : 'Reject Request',
        message: isApprove
            ? `Approve ${item.action_type.replace(/_/g, ' ')} requested by ${item.requester_name ?? 'staff'}?`
            : `Reject ${item.action_type.replace(/_/g, ' ')} requested by ${item.requester_name ?? 'staff'}?`,
        confirmLabel: isApprove ? 'Approve' : 'Reject',
        variant: isApprove ? 'primary' : 'danger',
        requireReason: !isApprove,
        reasonLabel: 'Rejection / Review Notes',
        reasonPlaceholder: 'Enter notes for the requester...',
        onConfirm: async (notes) => {
            const url = isApprove
                ? adminRoutes.approvals.approve.url(item.id)
                : adminRoutes.approvals.reject.url(item.id);

            await new Promise<void>((resolve) => {
                router.post(
                    url,
                    { review_notes: notes || null },
                    {
                        preserveScroll: true,
                        onFinish: () => resolve(),
                    },
                );
            });
        },
    });
}
</script>

<template>
    <Head title="Approval Queue" />

    <PageContainer>
        <PageHeader
            title="Approval Queue"
            subtitle="Review and approve requests from farm staff."
        />

        <DataTable
            :columns="columns"
            :paginator="approvals"
            empty-title="No approval requests"
            empty-message="There are no approval requests matching the selected filter."
            :empty-icon="CheckCircle2"
        >
            <template #filters>
                <div class="flex flex-wrap items-center gap-3">
                    <select
                        v-model="status"
                        aria-label="Filter by approval status"
                        class="h-9 rounded-md border border-input bg-background px-3 text-sm shadow-xs outline-none focus:border-ring"
                        @change="applyFilters"
                    >
                        <option value="">All Statuses</option>
                        <option
                            v-for="s in statuses"
                            :key="s.value"
                            :value="s.value"
                        >
                            {{ s.label }}
                        </option>
                    </select>
                </div>
            </template>

            <template #cell-action_type="{ row }">
                <span class="font-semibold text-foreground capitalize">
                    {{ row.action_type.replace(/_/g, ' ') }}
                </span>
                <span class="block text-xs text-muted-foreground">
                    {{ row.created_at }}
                </span>
            </template>

            <template #cell-reason="{ row }">
                <p class="max-w-xs text-sm text-foreground">{{ row.reason }}</p>
                <p
                    v-if="row.review_notes"
                    class="mt-0.5 text-xs text-muted-foreground"
                >
                    Review: {{ row.review_notes }}
                </p>
            </template>

            <template #cell-status="{ row }">
                <StatusBadge :status="row.status" />
            </template>

            <template #cell-actions="{ row }">
                <div
                    v-if="
                        row.status === 'pending' &&
                        can('approvals.review') &&
                        row.requested_by !== page.props.auth.user.id
                    "
                    class="flex items-center justify-end gap-1.5"
                >
                    <Button
                        type="button"
                        size="sm"
                        @click="requestReview(row, 'approve')"
                    >
                        <Check class="size-3.5" />
                        Approve
                    </Button>
                    <Button
                        type="button"
                        variant="destructive"
                        size="sm"
                        @click="requestReview(row, 'reject')"
                    >
                        <X class="size-3.5" />
                        Reject
                    </Button>
                </div>
                <span v-else class="text-xs text-muted-foreground">
                    {{
                        row.reviewer_name
                            ? `Reviewed by ${row.reviewer_name}`
                            : '—'
                    }}
                </span>
            </template>
        </DataTable>

        <ConfirmModal
            v-model:open="confirmState.open"
            v-model:reason="confirmState.reason"
            :title="confirmState.title"
            :message="confirmState.message"
            :confirm-label="confirmState.confirmLabel"
            :variant="confirmState.variant"
            :loading="confirmState.loading"
            :require-reason="confirmState.requireReason"
            :reason-label="confirmState.reasonLabel"
            :reason-placeholder="confirmState.reasonPlaceholder"
            :reason-error="confirmState.reasonError"
            @confirm="confirmSubmit"
            @cancel="confirmClose"
        />
    </PageContainer>
</template>
