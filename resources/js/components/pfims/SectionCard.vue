<script setup lang="ts">
import type { HTMLAttributes } from 'vue';
import { cn } from '@/lib/utils';

type Props = {
    title?: string;
    description?: string;
    class?: HTMLAttributes['class'];
    noPadding?: boolean;
};

const props = withDefaults(defineProps<Props>(), {
    noPadding: false,
});
</script>

<template>
    <section
        :class="
            cn(
                'rounded-xl border border-border/90 bg-card text-card-foreground shadow-xs',
                props.class,
            )
        "
    >
        <header
            v-if="title || description || $slots.header || $slots.actions"
            class="flex flex-col gap-3 border-b border-border/70 px-5 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-6"
        >
            <slot name="header">
                <div class="min-w-0 space-y-0.5">
                    <h2
                        v-if="title"
                        class="text-base font-semibold text-foreground"
                    >
                        {{ title }}
                    </h2>
                    <p v-if="description" class="text-xs text-muted-foreground">
                        {{ description }}
                    </p>
                </div>
            </slot>

            <div
                v-if="$slots.actions"
                class="flex shrink-0 flex-wrap items-center gap-2"
            >
                <slot name="actions" />
            </div>
        </header>

        <div :class="noPadding ? '' : 'p-5 sm:p-6'">
            <slot />
        </div>

        <footer
            v-if="$slots.footer"
            class="rounded-b-xl border-t border-border/70 bg-muted/30 px-5 py-3.5 sm:px-6"
        >
            <slot name="footer" />
        </footer>
    </section>
</template>
