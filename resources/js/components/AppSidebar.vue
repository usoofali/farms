<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    ArrowRightLeft,
    BarChart3,
    Bell,
    BellRing,
    Bird,
    Building2,
    CalendarClock,
    CheckCircle2,
    ClipboardCheck,
    Contact,
    Egg,
    HeartPulse,
    History,
    Landmark,
    LayoutGrid,
    Package,
    Receipt,
    Settings,
    ShieldCheck,
    ShoppingBag,
    Stethoscope,
    Syringe,
    Truck,
    Users,
    Wallet,
    Warehouse,
} from '@lucide/vue';
import { computed, watch } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarGroup,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { usePermission } from '@/composables/usePermission';
import { dashboard } from '@/routes';
import adminRoutes from '@/routes/admin';
import alertsRoutes from '@/routes/alerts';
import batchesRoutes from '@/routes/batches';
import bookingsRoutes from '@/routes/bookings';
import customersRoutes from '@/routes/customers';
import dailyLogRoutes from '@/routes/daily-log';
import eggsRoutes from '@/routes/eggs';
import expensesRoutes from '@/routes/expenses';
import farmsRoutes from '@/routes/farms';
import financeRoutes from '@/routes/finance';
import healthRoutes from '@/routes/health';
import inventoryRoutes from '@/routes/inventory';
import mortalityRoutes from '@/routes/mortality';
import notificationsRoutes from '@/routes/notifications';
import pensRoutes from '@/routes/pens';
import procurementsRoutes from '@/routes/procurements';
import reportsRoutes from '@/routes/reports';
import salesRoutes from '@/routes/sales';
import suppliersRoutes from '@/routes/suppliers';
import type { NavItem } from '@/types';

const { can } = usePermission();
const { isCurrentUrl } = useCurrentUrl();
const page = usePage();
const { isMobile, setOpenMobile } = useSidebar();

watch(
    () => page.url,
    () => {
        if (isMobile.value) {
            setOpenMobile(false);
        }
    },
);

function closeMobileSidebar(): void {
    if (isMobile.value) {
        setOpenMobile(false);
    }
}

const overviewItems = computed<NavItem[]>(() => {
    const items: NavItem[] = [
        {
            title: 'Notifications',
            href: notificationsRoutes.index(),
            icon: Bell,
            iconColor: 'text-amber-400',
        },
    ];

    if (can('alerts.view')) {
        items.push({
            title: 'Alerts & Weather',
            href: alertsRoutes.index(),
            icon: BellRing,
            iconColor: 'text-rose-400',
        });
    }

    if (can('reports.view')) {
        items.push({
            title: 'Reports',
            href: reportsRoutes.index(),
            icon: BarChart3,
            iconColor: 'text-sky-400',
        });
    }

    return items;
});

const dailyWorkItems = computed<NavItem[]>(() => {
    const items: NavItem[] = [];

    if (can('daily-log.create')) {
        items.push({
            title: 'Daily Pen Log',
            href: dailyLogRoutes.create(),
            icon: ClipboardCheck,
            iconColor: 'text-lime-400',
        });
    }

    if (can('eggs.view')) {
        items.push({
            title: 'Eggs & Store',
            href: eggsRoutes.index(),
            icon: Egg,
            iconColor: 'text-amber-300',
        });
    }

    if (can('inventory.view')) {
        items.push({
            title: 'Feed & Store',
            href: inventoryRoutes.index(),
            icon: Package,
            iconColor: 'text-orange-400',
        });
        items.push({
            title: 'Stock Transfers',
            href: inventoryRoutes.transfers.index(),
            icon: ArrowRightLeft,
            iconColor: 'text-cyan-400',
        });
    }

    if (can('vaccinations.view')) {
        items.push({
            title: 'Vaccines',
            href: healthRoutes.vaccinations.index(),
            icon: Syringe,
            iconColor: 'text-violet-400',
        });
    }

    if (can('health.view')) {
        items.push({
            title: 'Health & Drugs',
            href: healthRoutes.records.index(),
            icon: Stethoscope,
            iconColor: 'text-pink-400',
        });
    }

    return items;
});

const salesFinanceItems = computed<NavItem[]>(() => {
    const items: NavItem[] = [];

    if (can('bookings.view')) {
        items.push({
            title: 'Egg Bookings',
            href: bookingsRoutes.index(),
            icon: CalendarClock,
            iconColor: 'text-yellow-400',
        });
    }

    if (can('sales.view')) {
        items.push({
            title: 'Sales & Invoices',
            href: salesRoutes.index(),
            icon: Receipt,
            iconColor: 'text-emerald-300',
        });
    }

    if (can('customers.view')) {
        items.push({
            title: 'Customers',
            href: customersRoutes.index(),
            icon: Contact,
            iconColor: 'text-indigo-300',
        });
    }

    if (can('suppliers.view')) {
        items.push({
            title: 'Suppliers',
            href: suppliersRoutes.index(),
            icon: Truck,
            iconColor: 'text-orange-300',
        });
    }

    if (can('procurements.view')) {
        items.push({
            title: 'Purchases',
            href: procurementsRoutes.index(),
            icon: ShoppingBag,
            iconColor: 'text-fuchsia-400',
        });
    }

    if (can('expenses.view')) {
        items.push({
            title: 'Expenses',
            href: expensesRoutes.index(),
            icon: Wallet,
            iconColor: 'text-rose-300',
        });
    }

    if (can('accounts.view')) {
        items.push({
            title: 'Cash & Bank',
            href: financeRoutes.accounts.index(),
            icon: Landmark,
            iconColor: 'text-teal-300',
        });
    }

    return items;
});

const operationsItems = computed<NavItem[]>(() => {
    const items: NavItem[] = [];

    if (can('farms.view')) {
        items.push({
            title: 'Farms',
            href: farmsRoutes.index(),
            icon: Building2,
            iconColor: 'text-sky-300',
        });
    }

    if (can('pens.view')) {
        items.push({
            title: 'Pens',
            href: pensRoutes.index(),
            icon: Warehouse,
            iconColor: 'text-amber-300',
        });
    }

    return items;
});

const flockItems = computed<NavItem[]>(() => {
    const items: NavItem[] = [];

    if (can('batches.view')) {
        items.push({
            title: 'Poultry Batches',
            href: batchesRoutes.index(),
            icon: Bird,
            iconColor: 'text-lime-300',
        });
    }

    if (can('mortality.view')) {
        items.push({
            title: 'Mortality & Culling',
            href: mortalityRoutes.index(),
            icon: HeartPulse,
            iconColor: 'text-rose-400',
        });
    }

    return items;
});

const adminItems = computed<NavItem[]>(() => {
    const items: NavItem[] = [];

    if (can('users.view')) {
        items.push({
            title: 'Users',
            href: adminRoutes.users.index(),
            icon: Users,
            iconColor: 'text-blue-400',
        });
    }

    if (can('roles.view')) {
        items.push({
            title: 'Roles & Permissions',
            href: adminRoutes.roles.index(),
            icon: ShieldCheck,
            iconColor: 'text-purple-400',
        });
    }

    if (can('approvals.view')) {
        items.push({
            title: 'Approval Queue',
            href: adminRoutes.approvals.index(),
            icon: CheckCircle2,
            iconColor: 'text-emerald-400',
        });
    }

    if (can('audit-logs.view')) {
        items.push({
            title: 'Audit Logs',
            href: adminRoutes.auditLogs.index(),
            icon: History,
            iconColor: 'text-amber-400',
        });
    }

    if (can('settings.manage')) {
        items.push({
            title: 'System Settings',
            href: adminRoutes.settings.index(),
            icon: Settings,
            iconColor: 'text-cyan-300',
        });
    }

    return items;
});
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="dashboard()" @click="closeMobileSidebar">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <SidebarGroup class="px-2 pt-2 pb-1">
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton
                            as-child
                            :is-active="isCurrentUrl(dashboard())"
                            tooltip="Dashboard"
                        >
                            <Link
                                :href="dashboard()"
                                @click="closeMobileSidebar"
                            >
                                <LayoutGrid class="shrink-0 text-emerald-400" />
                                <span>Dashboard</span>
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarGroup>
            <NavMain
                v-if="dailyWorkItems.length > 0"
                label="Daily Work"
                :items="dailyWorkItems"
                :default-open="true"
            />
            <NavMain
                v-if="salesFinanceItems.length > 0"
                label="Sales & Finance"
                :items="salesFinanceItems"
                :default-open="false"
            />
            <NavMain
                v-if="flockItems.length > 0"
                label="Flock Management"
                :items="flockItems"
                :default-open="false"
            />
            <NavMain
                v-if="overviewItems.length > 0"
                label="Alerts & Reports"
                :items="overviewItems"
                :default-open="true"
            />
            <NavMain
                v-if="operationsItems.length > 0"
                label="Farm Structure"
                :items="operationsItems"
                :default-open="false"
            />
            <NavMain
                v-if="adminItems.length > 0"
                label="Administration"
                :items="adminItems"
                :default-open="false"
            />
        </SidebarContent>

        <SidebarFooter>
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
