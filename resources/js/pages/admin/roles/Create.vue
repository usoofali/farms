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

defineProps<{
    permissionGroups: Record<string, PermissionOption[]>;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Roles & Permissions', href: adminRoutes.roles.index() },
            { title: 'Create Role', href: adminRoutes.roles.create() },
        ],
    },
});

const form = useForm({
    name: '',
    permissions: [] as string[],
});

function submit(): void {
    form.post(adminRoutes.roles.store.url());
}
</script>

<template>
    <Head title="Create Role" />

    <div class="space-y-6">
        <div
            class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
        >
            <Heading
                variant="small"
                title="Create New Role"
                description="Name the role and pick what people in this role are allowed to do."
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
                        placeholder="e.g. veterinary-officer"
                        required
                    />
                    <p class="text-xs text-muted-foreground">
                        Use letters, numbers, dashes, or underscores (e.g.
                        <code>accounts-clerk</code>).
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
                            {{ form.processing ? 'Saving...' : 'Create Role' }}
                        </Button>
                    </div>
                </template>
            </SectionCard>
        </form>
    </div>
</template>
