<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import PermissionMatrix, {
    type PermissionOption,
} from '@/components/pfims/PermissionMatrix.vue';
import SectionCard from '@/components/pfims/SectionCard.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { dashboard } from '@/routes';
import adminRoutes from '@/routes/admin';

const props = defineProps<{
    role: {
        id: number;
        name: string;
        is_protected: boolean;
        permissions: string[];
    };
    permissionGroups: Record<string, PermissionOption[]>;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Roles & Permissions', href: adminRoutes.roles.index() },
            { title: 'Edit Role', href: '#' },
        ],
    },
});

const form = useForm({
    name: props.role.name,
    permissions: [...props.role.permissions],
});

function submit(): void {
    form.put(adminRoutes.roles.update.url(Number(props.role.id)));
}
</script>

<template>
    <Head :title="`Edit Role: ${role.name}`" />

    <div class="space-y-6">
        <div
            class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
        >
            <Heading
                variant="small"
                :title="`Edit Role: ${role.name}`"
                description="Choose what people in this role are allowed to do."
            />
            <Button as-child variant="outline" size="sm">
                <Link :href="adminRoutes.roles.index()">Back to Roles</Link>
            </Button>
        </div>

        <form class="space-y-6" @submit.prevent="submit">
            <SectionCard title="Role Name">
                <div class="max-w-md space-y-2">
                    <Label for="name"
                        >Role Name
                        <span class="text-destructive">*</span></Label
                    >
                    <Input
                        id="name"
                        v-model="form.name"
                        :readonly="role.is_protected"
                        required
                    />
                    <p
                        v-if="role.is_protected"
                        class="text-xs text-muted-foreground"
                    >
                        The core <code>system-admin</code> role name is locked.
                    </p>
                    <InputError :message="form.errors.name" />
                </div>
            </SectionCard>

            <SectionCard
                title="Permissions"
                :description="`${form.permissions.length} permission(s) selected`"
            >
                <InputError :message="form.errors.permissions" class="mb-4" />
                <PermissionMatrix
                    v-model="form.permissions"
                    :permission-groups="permissionGroups"
                />

                <template #footer>
                    <div class="flex items-center justify-end gap-3">
                        <Button as-child type="button" variant="outline">
                            <Link :href="adminRoutes.roles.index()"
                                >Cancel</Link
                            >
                        </Button>
                        <Button type="submit" :disabled="form.processing">
                            {{
                                form.processing
                                    ? 'Saving...'
                                    : 'Save Role Permissions'
                            }}
                        </Button>
                    </div>
                </template>
            </SectionCard>
        </form>
    </div>
</template>
