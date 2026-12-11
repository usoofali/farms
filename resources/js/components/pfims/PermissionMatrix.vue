<script setup lang="ts">
import { computed } from 'vue';
import { Button } from '@/components/ui/button';

export type PermissionOption = {
    name: string;
    label: string;
};

const props = defineProps<{
    permissionGroups: Record<string, PermissionOption[]>;
    modelValue: string[];
}>();

const emit = defineEmits<{
    'update:modelValue': [value: string[]];
}>();

const selectedSet = computed(() => new Set(props.modelValue));

function togglePermission(name: string): void {
    const next = new Set(props.modelValue);
    if (next.has(name)) {
        next.delete(name);
    } else {
        next.add(name);
    }
    emit('update:modelValue', Array.from(next));
}

function isModuleAllSelected(items: PermissionOption[]): boolean {
    return (
        items.length > 0 &&
        items.every((item) => selectedSet.value.has(item.name))
    );
}

function toggleModule(items: PermissionOption[]): void {
    const next = new Set(props.modelValue);
    const allSelected = isModuleAllSelected(items);

    for (const item of items) {
        if (allSelected) {
            next.delete(item.name);
        } else {
            next.add(item.name);
        }
    }

    emit('update:modelValue', Array.from(next));
}
</script>

<template>
    <div class="grid gap-4 md:grid-cols-2">
        <div
            v-for="(items, moduleName) in permissionGroups"
            :key="moduleName"
            class="rounded-xl border border-border/80 bg-muted/20 p-4"
        >
            <div
                class="mb-3 flex items-center justify-between gap-2 border-b border-border/60 pb-2.5"
            >
                <h3 class="text-sm font-semibold text-foreground">
                    {{ moduleName }}
                </h3>
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    class="h-7 px-2 text-xs text-primary"
                    @click="toggleModule(items)"
                >
                    {{
                        isModuleAllSelected(items) ? 'Clear All' : 'Select All'
                    }}
                </Button>
            </div>

            <div class="space-y-2">
                <label
                    v-for="item in items"
                    :key="item.name"
                    class="flex cursor-pointer items-start gap-2.5 rounded-md px-2 py-1.5 text-sm transition-colors hover:bg-card"
                >
                    <input
                        type="checkbox"
                        :checked="selectedSet.has(item.name)"
                        class="mt-0.5 size-4 rounded border-input text-primary focus:ring-ring"
                        @change="togglePermission(item.name)"
                    />
                    <span class="min-w-0 leading-snug">
                        <span class="block font-medium text-foreground">{{
                            item.label
                        }}</span>
                        <span
                            class="block font-mono text-[11px] text-muted-foreground"
                        >
                            {{ item.name }}
                        </span>
                    </span>
                </label>
            </div>
        </div>
    </div>
</template>
