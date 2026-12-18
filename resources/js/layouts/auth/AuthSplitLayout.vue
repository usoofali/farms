<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Building2, CalendarClock, ClipboardCheck } from '@lucide/vue';
import ThemeToggle from '@/components/ThemeToggle.vue';
import { home } from '@/routes';

defineProps<{
    title?: string;
    description?: string;
}>();

const currentYear = new Date().getFullYear();
</script>

<template>
    <div class="grid min-h-dvh bg-background lg:grid-cols-2">
        <div
            class="relative hidden flex-col justify-between overflow-hidden border-r border-emerald-800/60 bg-gradient-to-br from-emerald-950 via-emerald-900 to-emerald-950 p-10 text-white lg:flex xl:p-14"
        >
            <div
                class="pointer-events-none absolute -top-24 -left-24 size-96 rounded-full bg-amber-400/15 blur-3xl"
            />
            <div
                class="pointer-events-none absolute -right-24 -bottom-24 size-96 rounded-full bg-emerald-400/15 blur-3xl"
            />

            <Link
                :href="home()"
                class="relative z-10 inline-flex items-center gap-3 self-start"
            >
                <div
                    class="flex size-11 items-center justify-center rounded-xl bg-white p-1.5 shadow-sm ring-1 ring-white/25"
                >
                    <img
                        src="/logo.png"
                        alt="Anka Integrated Farms"
                        class="h-full w-auto object-contain"
                    />
                </div>
                <div>
                    <div class="text-base font-semibold tracking-tight">
                        Anka Integrated Farms
                    </div>
                    <div class="text-xs text-emerald-200/80">
                        Zamfara State, Nigeria
                    </div>
                </div>
            </Link>

            <div class="relative z-10 my-auto max-w-lg space-y-8 py-10">
                <div class="flex flex-col items-start gap-6">
                    <div
                        class="rounded-3xl bg-white p-4 shadow-xl ring-4 ring-amber-400/25"
                    >
                        <img
                            src="/logo.png"
                            alt="Anka Integrated Farms Crest"
                            class="h-32 w-auto object-contain"
                        />
                    </div>
                    <div class="space-y-3">
                        <h2
                            class="text-3xl leading-tight font-bold tracking-tight text-white"
                        >
                            Your Poultry Farms, Clear &amp; Under Control
                        </h2>
                        <p class="text-sm leading-relaxed text-emerald-100/85">
                            Track daily egg laying, bird health, feed stock,
                            customer bookings, and farm cash across Gusau and
                            Anka in one place.
                        </p>
                    </div>
                </div>

                <div class="grid gap-3 sm:grid-cols-3">
                    <div
                        class="rounded-xl border border-white/15 bg-white/10 p-3.5 backdrop-blur-xs"
                    >
                        <ClipboardCheck class="mb-2 size-5 text-amber-300" />
                        <div class="text-xs font-semibold text-white">
                            Daily Pen Log
                        </div>
                        <div class="mt-0.5 text-[11px] text-emerald-100/80">
                            Fast egg, feed &amp; bird counts
                        </div>
                    </div>

                    <div
                        class="rounded-xl border border-white/15 bg-white/10 p-3.5 backdrop-blur-xs"
                    >
                        <CalendarClock class="mb-2 size-5 text-amber-300" />
                        <div class="text-xs font-semibold text-white">
                            Egg Bookings
                        </div>
                        <div class="mt-0.5 text-[11px] text-emerald-100/80">
                            Reliable pickup dates
                        </div>
                    </div>

                    <div
                        class="rounded-xl border border-white/15 bg-white/10 p-3.5 backdrop-blur-xs"
                    >
                        <Building2 class="mb-2 size-5 text-amber-300" />
                        <div class="text-xs font-semibold text-white">
                            Multi-Farm
                        </div>
                        <div class="mt-0.5 text-[11px] text-emerald-100/80">
                            Gusau &amp; Anka live view
                        </div>
                    </div>
                </div>
            </div>

            <div
                class="relative z-10 flex items-center justify-between border-t border-white/15 pt-5 text-xs text-emerald-200/80"
            >
                <span
                    >&copy; {{ currentYear }} Anka Integrated Farms
                    Limited</span
                >
                <span>Poultry Management System</span>
            </div>
        </div>

        <div
            class="relative flex flex-col items-center justify-center p-6 sm:p-10 lg:p-12"
        >
            <div class="absolute top-4 right-4 sm:top-6 sm:right-6">
                <ThemeToggle />
            </div>

            <div class="mb-6 flex flex-col items-center lg:hidden">
                <Link
                    :href="home()"
                    class="rounded-2xl border border-border/70 bg-white p-2.5 shadow-sm"
                >
                    <img
                        src="/logo.png"
                        alt="Anka Integrated Farms"
                        class="h-24 w-auto object-contain"
                    />
                </Link>
            </div>

            <div
                class="w-full max-w-md space-y-6 rounded-2xl border border-border/80 bg-card p-6 shadow-sm sm:p-8"
            >
                <div class="flex flex-col space-y-1.5 text-center">
                    <h1
                        v-if="title"
                        class="text-2xl font-semibold tracking-tight text-foreground"
                    >
                        {{ title }}
                    </h1>
                    <p v-if="description" class="text-sm text-muted-foreground">
                        {{ description }}
                    </p>
                </div>
                <slot />
            </div>
        </div>
    </div>
</template>
