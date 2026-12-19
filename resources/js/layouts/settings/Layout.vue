<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { Separator } from '@/components/ui/separator';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { usePermission } from '@/composables/usePermission';
import { toUrl } from '@/lib/utils';
import adminRoutes from '@/routes/admin';
import { edit as editAppearance } from '@/routes/appearance';
import { edit as editProfile } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';
import type { NavItem } from '@/types';

const { can } = usePermission();
const page = usePage();

const isWidePage = computed(() =>
    [
        'admin/audit-logs/Index',
        'admin/roles/Index',
        'admin/roles/Create',
        'admin/roles/Edit',
    ].includes(page.component),
);

const sidebarNavItems = computed<NavItem[]>(() => {
    const items: NavItem[] = [
        {
            title: 'Profile',
            href: editProfile(),
        },
        {
            title: 'Security',
            href: editSecurity(),
        },
        {
            title: 'Appearance',
            href: editAppearance(),
        },
    ];

    if (can('roles.view')) {
        items.push({
            title: 'Roles & Permissions',
            href: adminRoutes.roles.index(),
        });
    }

    if (can('audit-logs.view')) {
        items.push({
            title: 'Audit Logs',
            href: adminRoutes.auditLogs.index(),
        });
    }

    if (can('settings.manage')) {
        items.push({
            title: 'System Settings',
            href: adminRoutes.settings.index(),
        });
    }

    return items;
});

const { isCurrentOrParentUrl } = useCurrentUrl();
</script>

<template>
    <div class="px-4 py-6">
        <Heading
            title="Settings"
            description="Manage your profile and account settings"
        />

        <div class="flex flex-col lg:flex-row lg:space-x-12">
            <aside class="w-full max-w-xl lg:w-48">
                <nav
                    class="flex flex-col space-y-1 space-x-0"
                    aria-label="Settings"
                >
                    <Button
                        v-for="item in sidebarNavItems"
                        :key="toUrl(item.href)"
                        variant="ghost"
                        :class="[
                            'w-full justify-start',
                            { 'bg-muted': isCurrentOrParentUrl(item.href) },
                        ]"
                        as-child
                    >
                        <Link :href="item.href">
                            <component :is="item.icon" class="h-4 w-4" />
                            {{ item.title }}
                        </Link>
                    </Button>
                </nav>
            </aside>

            <Separator class="my-6 lg:hidden" />

            <div
                class="min-w-0 flex-1"
                :class="isWidePage ? '' : 'md:max-w-2xl'"
            >
                <section
                    :class="isWidePage ? 'space-y-6' : 'max-w-xl space-y-12'"
                >
                    <slot />
                </section>
            </div>
        </div>
    </div>
</template>
