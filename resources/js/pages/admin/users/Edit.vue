<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import PageContainer from '@/components/pfims/PageContainer.vue';
import PageHeader from '@/components/pfims/PageHeader.vue';
import PermissionMatrix, {
    type PermissionOption,
} from '@/components/pfims/PermissionMatrix.vue';
import SectionCard from '@/components/pfims/SectionCard.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { dashboard } from '@/routes';
import adminRoutes from '@/routes/admin';
import type { FarmSummary } from '@/types';

const props = defineProps<{
    managedUser: {
        id: number;
        name: string;
        email: string;
        phone: string | null;
        job_title: string | null;
        is_active: boolean;
        roles: string[];
        permissions: string[];
        farm_ids: number[];
        primary_farm_id: number | null;
    };
    roles: Array<{ id: number; name: string }>;
    farms: FarmSummary[];
    permissionGroups: Record<string, PermissionOption[]>;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Users', href: adminRoutes.users.index() },
            { title: 'Edit User', href: '#' },
        ],
    },
});

const form = useForm({
    name: props.managedUser.name,
    email: props.managedUser.email,
    phone: props.managedUser.phone ?? '',
    job_title: props.managedUser.job_title ?? '',
    password: '',
    password_confirmation: '',
    is_active: props.managedUser.is_active,
    roles: [...props.managedUser.roles],
    permissions: [...props.managedUser.permissions],
    farm_ids: [...props.managedUser.farm_ids],
    primary_farm_id: props.managedUser.primary_farm_id ?? '',
});

function toggleRole(roleName: string): void {
    const idx = form.roles.indexOf(roleName);
    if (idx >= 0) {
        form.roles.splice(idx, 1);
    } else {
        form.roles.push(roleName);
    }
}

function toggleFarm(farmId: number): void {
    const idx = form.farm_ids.indexOf(farmId);
    if (idx >= 0) {
        form.farm_ids.splice(idx, 1);
        if (Number(form.primary_farm_id) === farmId) {
            form.primary_farm_id = form.farm_ids[0] ?? '';
        }
    } else {
        form.farm_ids.push(farmId);
        if (!form.primary_farm_id) {
            form.primary_farm_id = farmId;
        }
    }
}

function submit(): void {
    form.put(adminRoutes.users.update.url(props.managedUser.id));
}
</script>

<template>
    <Head :title="`Edit User: ${managedUser.name}`" />

    <PageContainer>
        <PageHeader
            :title="`Edit User: ${managedUser.name}`"
            subtitle="Update staff profile, roles, assigned farms, and extra permissions."
        >
            <template #actions>
                <Button as-child variant="outline">
                    <Link :href="adminRoutes.users.index()">Back to Users</Link>
                </Button>
            </template>
        </PageHeader>

        <form class="space-y-6" @submit.prevent="submit">
            <SectionCard title="Account Profile">
                <div class="grid gap-5 sm:grid-cols-2">
                    <div class="space-y-2">
                        <Label for="name"
                            >Full Name
                            <span class="text-destructive">*</span></Label
                        >
                        <Input id="name" v-model="form.name" required />
                        <InputError :message="form.errors.name" />
                    </div>

                    <div class="space-y-2">
                        <Label for="email"
                            >Email Address
                            <span class="text-destructive">*</span></Label
                        >
                        <Input
                            id="email"
                            v-model="form.email"
                            type="email"
                            required
                        />
                        <InputError :message="form.errors.email" />
                    </div>

                    <div class="space-y-2">
                        <Label for="phone">Phone Number</Label>
                        <Input id="phone" v-model="form.phone" />
                        <InputError :message="form.errors.phone" />
                    </div>

                    <div class="space-y-2">
                        <Label for="job_title">Job Title</Label>
                        <Input id="job_title" v-model="form.job_title" />
                        <InputError :message="form.errors.job_title" />
                    </div>

                    <div class="space-y-2">
                        <Label for="password">New Password (Optional)</Label>
                        <Input
                            id="password"
                            v-model="form.password"
                            type="password"
                            placeholder="Leave blank to keep current"
                        />
                        <InputError :message="form.errors.password" />
                    </div>

                    <div class="space-y-2">
                        <Label for="password_confirmation"
                            >Confirm New Password</Label
                        >
                        <Input
                            id="password_confirmation"
                            v-model="form.password_confirmation"
                            type="password"
                        />
                    </div>
                </div>
            </SectionCard>

            <div class="grid gap-6 lg:grid-cols-2">
                <SectionCard title="Assigned Roles">
                    <InputError :message="form.errors.roles" class="mb-3" />
                    <div class="grid gap-2 sm:grid-cols-2">
                        <label
                            v-for="role in roles"
                            :key="role.id"
                            class="flex cursor-pointer items-center gap-2.5 rounded-lg border border-border/80 px-3 py-2.5 text-sm hover:bg-muted/40"
                        >
                            <input
                                type="checkbox"
                                :checked="form.roles.includes(role.name)"
                                class="size-4 rounded border-input text-primary focus:ring-ring"
                                @change="toggleRole(role.name)"
                            />
                            <span class="font-medium capitalize">{{
                                role.name.replace(/-/g, ' ')
                            }}</span>
                        </label>
                    </div>
                </SectionCard>

                <SectionCard title="Assigned Farm Locations">
                    <div class="space-y-2">
                        <label
                            v-for="farm in farms"
                            :key="farm.id"
                            class="flex cursor-pointer items-center justify-between gap-3 rounded-lg border border-border/80 px-3 py-2.5 text-sm hover:bg-muted/40"
                        >
                            <span class="flex items-center gap-2.5">
                                <input
                                    type="checkbox"
                                    :checked="form.farm_ids.includes(farm.id)"
                                    class="size-4 rounded border-input text-primary focus:ring-ring"
                                    @change="toggleFarm(farm.id)"
                                />
                                <span class="font-medium"
                                    >{{ farm.name }} ({{ farm.code }})</span
                                >
                            </span>

                            <label
                                v-if="form.farm_ids.includes(farm.id)"
                                class="flex items-center gap-1.5 text-xs text-muted-foreground"
                            >
                                <input
                                    v-model="form.primary_farm_id"
                                    type="radio"
                                    :value="farm.id"
                                    class="text-primary focus:ring-ring"
                                />
                                Primary
                            </label>
                        </label>
                    </div>
                </SectionCard>
            </div>

            <SectionCard
                title="Extra Permissions for This User"
                :description="`${form.permissions.length} extra permission(s) selected`"
            >
                <PermissionMatrix
                    v-model="form.permissions"
                    :permission-groups="permissionGroups"
                />

                <template #footer>
                    <div class="flex items-center justify-end gap-3">
                        <Button as-child type="button" variant="outline">
                            <Link :href="adminRoutes.users.index()"
                                >Cancel</Link
                            >
                        </Button>
                        <Button type="submit" :disabled="form.processing">
                            {{ form.processing ? 'Saving...' : 'Save Changes' }}
                        </Button>
                    </div>
                </template>
            </SectionCard>
        </form>
    </PageContainer>
</template>
