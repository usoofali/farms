<script setup lang="ts">
import type { Component } from 'vue';

type Props = {
    label: string;
    value: string | number;
    hint?: string;
    icon?: Component;
    tone?: 'emerald' | 'amber' | 'slate' | 'rose';
};

const props = withDefaults(defineProps<Props>(), {
    tone: 'emerald',
});

const toneClasses: Record<NonNullable<Props['tone']>, string> = {
    emerald:
        'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300',
    amber: 'bg-amber-50 text-amber-700 dark:bg-amber-950/60 dark:text-amber-300',
    slate: 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300',
    rose: 'bg-rose-50 text-rose-700 dark:bg-rose-950/60 dark:text-rose-300',
};
</script>

<template>
    <div
        class="rounded-xl border border-border/90 bg-card p-5 shadow-xs transition-colors hover:border-primary/30"
    >
        <div class="flex items-start justify-between gap-3">
            <div class="min-w-0 space-y-1">
                <p
                    class="text-xs font-medium tracking-wider text-muted-foreground uppercase"
                >
                    {{ label }}
                </p>
                <p class="text-2xl font-bold tracking-tight text-foreground">
                    {{ value }}
                </p>
                <p v-if="hint" class="text-xs text-muted-foreground">
                    {{ hint }}
                </p>
            </div>

            <div
                v-if="icon"
                class="flex size-10 shrink-0 items-center justify-center rounded-lg"
                :class="toneClasses[props.tone]"
            >
                <component :is="icon" class="size-5" />
            </div>
        </div>
    </div>
</template>
