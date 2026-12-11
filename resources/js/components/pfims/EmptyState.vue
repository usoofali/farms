<script setup lang="ts">
import { Inbox } from '@lucide/vue';
import type { Component } from 'vue';

type Props = {
    title?: string;
    message?: string;
    icon?: Component;
};

withDefaults(defineProps<Props>(), {
    title: 'No records found',
    message: 'There are no items to display right now.',
});
</script>

<template>
    <div
        class="flex flex-col items-center justify-center px-6 py-12 text-center"
    >
        <div
            class="mb-3 flex size-12 items-center justify-center rounded-full bg-muted text-muted-foreground"
        >
            <component :is="icon ?? Inbox" class="size-6" />
        </div>
        <h3 class="text-sm font-semibold text-foreground">
            {{ title }}
        </h3>
        <p class="mt-1 max-w-sm text-sm text-muted-foreground">
            {{ message }}
        </p>
        <div v-if="$slots.action" class="mt-4">
            <slot name="action" />
        </div>
    </div>
</template>
