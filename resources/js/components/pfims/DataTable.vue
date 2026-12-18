<script setup lang="ts" generic="T extends Record<string, any>">
import { Link } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import type { Component } from 'vue';
import EmptyState from '@/components/pfims/EmptyState.vue';
import { Button } from '@/components/ui/button';
import type { PaginatedData } from '@/types';

export type DataTableColumn = {
    key: string;
    label: string;
    align?: 'left' | 'right' | 'center';
    wrap?: boolean;
    class?: string;
};

type Props = {
    columns: DataTableColumn[];
    paginator: PaginatedData<T>;
    emptyTitle?: string;
    emptyMessage?: string;
    emptyIcon?: Component;
    rowKey?: string;
};

const props = withDefaults(defineProps<Props>(), {
    emptyTitle: 'No records found',
    emptyMessage:
        'Try adjusting your search or filters, or create a new record.',
    rowKey: 'id',
});

function cleanLabel(label: string): string {
    return label
        .replace(/&laquo;\s*/g, '')
        .replace(/\s*&raquo;/g, '')
        .replace('Previous', 'Prev')
        .trim();
}
</script>

<template>
    <div
        class="overflow-hidden rounded-xl border border-border/90 bg-card shadow-xs"
    >
        <div
            v-if="$slots.filters"
            class="border-b border-border/70 bg-muted/25 px-5 py-4 sm:px-6"
        >
            <slot name="filters" />
        </div>

        <div v-if="paginator.data.length === 0">
            <EmptyState
                :title="emptyTitle"
                :message="emptyMessage"
                :icon="emptyIcon"
            >
                <template v-if="$slots['empty-action']" #action>
                    <slot name="empty-action" />
                </template>
            </EmptyState>
        </div>

        <div v-else class="overflow-x-auto">
            <table class="w-full border-collapse text-left text-sm">
                <thead>
                    <tr
                        class="border-b border-border/80 bg-muted/40 text-xs font-semibold tracking-wider text-muted-foreground uppercase"
                    >
                        <th
                            v-for="col in columns"
                            :key="col.key"
                            class="px-4 py-3.5 whitespace-nowrap sm:px-6"
                            :class="[
                                col.align === 'right'
                                    ? 'text-right'
                                    : col.align === 'center'
                                      ? 'text-center'
                                      : 'text-left',
                                col.class,
                            ]"
                        >
                            {{ col.label }}
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border/70">
                    <tr
                        v-for="(row, index) in paginator.data"
                        :key="row[props.rowKey] ?? index"
                        class="transition-colors hover:bg-muted/30"
                    >
                        <td
                            v-for="col in columns"
                            :key="col.key"
                            class="px-4 py-3.5 align-middle sm:px-6"
                            :class="[
                                col.wrap
                                    ? 'max-w-[260px] min-w-[180px] whitespace-normal'
                                    : 'whitespace-nowrap',
                                col.align === 'right'
                                    ? 'text-right'
                                    : col.align === 'center'
                                      ? 'text-center'
                                      : 'text-left',
                                col.class,
                            ]"
                        >
                            <slot
                                :name="`cell-${col.key}`"
                                :row="row"
                                :value="row[col.key]"
                            >
                                {{ row[col.key] ?? '—' }}
                            </slot>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div
            v-if="paginator.total > 0"
            class="flex flex-col items-center justify-between gap-3 border-t border-border/70 bg-muted/20 px-5 py-3.5 sm:flex-row sm:px-6"
        >
            <p class="text-xs text-muted-foreground">
                Showing
                <span class="font-semibold text-foreground">{{
                    paginator.from ?? 0
                }}</span>
                to
                <span class="font-semibold text-foreground">{{
                    paginator.to ?? 0
                }}</span>
                of
                <span class="font-semibold text-foreground">{{
                    paginator.total
                }}</span>
                results
            </p>

            <nav
                class="flex flex-wrap items-center gap-1"
                aria-label="Pagination"
            >
                <template v-for="(link, idx) in paginator.links" :key="idx">
                    <Button
                        v-if="!link.url"
                        variant="outline"
                        size="sm"
                        disabled
                        class="h-8 min-w-8 px-2.5 text-xs opacity-50"
                    >
                        <ChevronLeft v-if="idx === 0" class="size-3.5" />
                        <ChevronRight
                            v-else-if="idx === paginator.links.length - 1"
                            class="size-3.5"
                        />
                        <span v-else>{{ cleanLabel(link.label) }}</span>
                    </Button>

                    <Button
                        v-else
                        as-child
                        :variant="link.active ? 'default' : 'outline'"
                        size="sm"
                        class="h-8 min-w-8 px-2.5 text-xs"
                    >
                        <Link :href="link.url" preserve-scroll>
                            <ChevronLeft v-if="idx === 0" class="size-3.5" />
                            <ChevronRight
                                v-else-if="idx === paginator.links.length - 1"
                                class="size-3.5"
                            />
                            <span v-else>{{ cleanLabel(link.label) }}</span>
                        </Link>
                    </Button>
                </template>
            </nav>
        </div>
    </div>
</template>
