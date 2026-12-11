<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import PageContainer from '@/components/pfims/PageContainer.vue';
import PageHeader from '@/components/pfims/PageHeader.vue';
import SectionCard from '@/components/pfims/SectionCard.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { dashboard } from '@/routes';
import farmsRoutes from '@/routes/farms';

type FarmEditModel = {
    id: number;
    code: string;
    name: string;
    location: string;
    address: string | null;
    latitude: string | number | null;
    longitude: string | number | null;
    phone: string | null;
    status: string;
    established_year: number | null;
    notes: string | null;
};

const props = defineProps<{
    farm: FarmEditModel;
    statuses: Array<{ value: string; label: string }>;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Farms', href: farmsRoutes.index() },
            { title: 'Edit Farm', href: '#' },
        ],
    },
});

const form = useForm({
    code: props.farm.code,
    name: props.farm.name,
    location: props.farm.location,
    address: props.farm.address ?? '',
    latitude: props.farm.latitude !== null ? String(props.farm.latitude) : '',
    longitude:
        props.farm.longitude !== null ? String(props.farm.longitude) : '',
    phone: props.farm.phone ?? '',
    status: props.farm.status,
    established_year:
        props.farm.established_year !== null
            ? String(props.farm.established_year)
            : '',
    notes: props.farm.notes ?? '',
});

function submit(): void {
    form.put(farmsRoutes.update.url(props.farm.id));
}
</script>

<template>
    <Head :title="`Edit ${farm.name}`" />

    <PageContainer narrow>
        <PageHeader
            :title="`Edit ${farm.name}`"
            subtitle="Update farm profile, GPS coordinates, and operational status."
        >
            <template #actions>
                <Button as-child variant="outline">
                    <Link :href="farmsRoutes.show(farm.id)">Back to Farm</Link>
                </Button>
            </template>
        </PageHeader>

        <SectionCard title="Farm Details">
            <form class="space-y-5" @submit.prevent="submit">
                <div class="grid gap-5 sm:grid-cols-2">
                    <div class="space-y-2">
                        <Label for="code"
                            >Farm Code
                            <span class="text-destructive">*</span></Label
                        >
                        <Input id="code" v-model="form.code" required />
                        <InputError :message="form.errors.code" />
                    </div>

                    <div class="space-y-2">
                        <Label for="name"
                            >Farm Name
                            <span class="text-destructive">*</span></Label
                        >
                        <Input id="name" v-model="form.name" required />
                        <InputError :message="form.errors.name" />
                    </div>

                    <div class="space-y-2">
                        <Label for="location"
                            >Location
                            <span class="text-destructive">*</span></Label
                        >
                        <Input id="location" v-model="form.location" required />
                        <InputError :message="form.errors.location" />
                    </div>

                    <div class="space-y-2">
                        <Label for="status"
                            >Status
                            <span class="text-destructive">*</span></Label
                        >
                        <select
                            id="status"
                            v-model="form.status"
                            class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm shadow-xs outline-none focus:border-ring"
                        >
                            <option
                                v-for="s in statuses"
                                :key="s.value"
                                :value="s.value"
                            >
                                {{ s.label }}
                            </option>
                        </select>
                        <InputError :message="form.errors.status" />
                    </div>

                    <div class="space-y-2 sm:col-span-2">
                        <Label for="address">Street / Site Address</Label>
                        <Input id="address" v-model="form.address" />
                        <InputError :message="form.errors.address" />
                    </div>

                    <div class="space-y-2">
                        <Label for="latitude">Latitude</Label>
                        <Input
                            id="latitude"
                            v-model="form.latitude"
                            type="number"
                            step="0.0000001"
                        />
                        <InputError :message="form.errors.latitude" />
                    </div>

                    <div class="space-y-2">
                        <Label for="longitude">Longitude</Label>
                        <Input
                            id="longitude"
                            v-model="form.longitude"
                            type="number"
                            step="0.0000001"
                        />
                        <InputError :message="form.errors.longitude" />
                    </div>

                    <div class="space-y-2">
                        <Label for="phone">Contact Phone</Label>
                        <Input id="phone" v-model="form.phone" />
                        <InputError :message="form.errors.phone" />
                    </div>

                    <div class="space-y-2">
                        <Label for="established_year">Established Year</Label>
                        <Input
                            id="established_year"
                            v-model="form.established_year"
                            type="number"
                            min="1950"
                            max="2100"
                        />
                        <InputError :message="form.errors.established_year" />
                    </div>

                    <div class="space-y-2 sm:col-span-2">
                        <Label for="notes">Operational Notes</Label>
                        <textarea
                            id="notes"
                            v-model="form.notes"
                            rows="3"
                            class="w-full rounded-md border border-input bg-background px-3 py-2 text-sm shadow-xs outline-none focus:border-ring"
                        />
                        <InputError :message="form.errors.notes" />
                    </div>
                </div>

                <div
                    class="flex items-center justify-end gap-3 border-t border-border/70 pt-4"
                >
                    <Button as-child type="button" variant="outline">
                        <Link :href="farmsRoutes.show(farm.id)">Cancel</Link>
                    </Button>
                    <Button type="submit" :disabled="form.processing">
                        {{ form.processing ? 'Saving...' : 'Save Changes' }}
                    </Button>
                </div>
            </form>
        </SectionCard>
    </PageContainer>
</template>
