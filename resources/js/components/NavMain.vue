<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ChevronRight } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import type { NavItem } from '@/types';

const props = withDefaults(
    defineProps<{
        items: NavItem[];
        label?: string;
        defaultOpen?: boolean;
    }>(),
    {
        label: 'Platform',
        defaultOpen: true,
    },
);

const { isCurrentUrl } = useCurrentUrl();
const { isMobile, setOpenMobile, state } = useSidebar();

const hasActiveItem = computed(() =>
    props.items.some((item) => isCurrentUrl(item.href)),
);

const isOpen = ref(props.defaultOpen || hasActiveItem.value);

watch(hasActiveItem, (active) => {
    if (active) {
        isOpen.value = true;
    }
});

const effectiveOpen = computed({
    get: () =>
        state.value === 'collapsed' && !isMobile.value ? true : isOpen.value,
    set: (value: boolean) => {
        isOpen.value = value;
    },
});

function handleItemClick(): void {
    if (isMobile.value) {
        setOpenMobile(false);
    }
}
</script>

<template>
    <Collapsible
        v-if="items.length > 0"
        v-model:open="effectiveOpen"
        as-child
        class="group/collapsible"
    >
        <SidebarGroup class="px-2 py-1">
            <SidebarGroupLabel as-child>
                <CollapsibleTrigger
                    type="button"
                    class="flex w-full cursor-pointer items-center justify-between rounded-md text-left hover:bg-sidebar-accent/50 hover:text-sidebar-foreground"
                >
                    <span>{{ label }}</span>
                    <ChevronRight
                        class="ml-auto size-4 shrink-0 transition-transform duration-200 group-data-[state=open]/collapsible:rotate-90"
                    />
                </CollapsibleTrigger>
            </SidebarGroupLabel>
            <CollapsibleContent>
                <SidebarMenu>
                    <SidebarMenuItem v-for="item in items" :key="item.title">
                        <SidebarMenuButton
                            as-child
                            :is-active="isCurrentUrl(item.href)"
                            :tooltip="item.title"
                        >
                            <Link :href="item.href" @click="handleItemClick">
                                <component
                                    :is="item.icon"
                                    :class="['shrink-0', item.iconColor]"
                                />
                                <span>{{ item.title }}</span>
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </CollapsibleContent>
        </SidebarGroup>
    </Collapsible>
</template>
