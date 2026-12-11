<script setup lang="ts">
import type { HTMLAttributes } from 'vue';

defineOptions({
    inheritAttrs: false,
});

type Props = {
    className?: HTMLAttributes['class'];
};

defineProps<Props>();
</script>

<template>
    <svg
        xmlns="http://www.w3.org/2000/svg"
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        stroke-width="2"
        stroke-linecap="round"
        stroke-linejoin="round"
        :class="className"
        v-bind="$attrs"
    >
        <path
            d="M12 3c-4.2 0-7 4.7-7 9.5A7 7 0 0 0 12 20a7 7 0 0 0 7-7.5C19 7.7 16.2 3 12 3Z"
        />
        <path d="M9.5 13.5c.6 1.2 1.8 2 3.2 2" />
    </svg>
</template>
