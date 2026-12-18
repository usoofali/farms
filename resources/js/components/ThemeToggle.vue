<script setup lang="ts">
import { Moon, Sun } from '@lucide/vue';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import { useAppearance } from '@/composables/useAppearance';

const { resolvedAppearance, updateAppearance } = useAppearance();

const isDark = computed(() => resolvedAppearance.value === 'dark');

const toggleLabel = computed(() =>
    isDark.value ? 'Switch to light mode' : 'Switch to dark mode',
);

function toggleTheme(): void {
    updateAppearance(isDark.value ? 'light' : 'dark');
}
</script>

<template>
    <Button
        type="button"
        variant="outline"
        size="icon"
        class="h-9 w-9 shrink-0"
        :aria-label="toggleLabel"
        :title="toggleLabel"
        @click="toggleTheme"
    >
        <Sun v-if="isDark" class="size-4" />
        <Moon v-else class="size-4" />
    </Button>
</template>
