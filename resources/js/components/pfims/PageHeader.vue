<script setup lang="ts">
type Props = {
    title: string;
    subtitle?: string;
};

defineProps<Props>();
</script>

<template>
    <div
        class="flex flex-col gap-4 border-b border-border/80 pb-5 sm:flex-row sm:items-center sm:justify-between"
    >
        <div class="min-w-0 space-y-1">
            <h1 class="text-2xl font-bold tracking-tight text-foreground">
                {{ title }}
            </h1>
            <p v-if="subtitle" class="text-sm text-muted-foreground">
                {{ subtitle }}
            </p>
        </div>

        <div
            v-if="$slots.actions"
            class="flex shrink-0 flex-wrap items-center gap-2.5"
        >
            <slot name="actions" />
        </div>
    </div>
</template>
