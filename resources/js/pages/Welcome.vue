<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    Bird,
    Building2,
    CalendarCheck,
    CheckCircle2,
    Clock,
    Egg,
    Mail,
    MapPin,
    Phone,
    ShieldCheck,
    Sprout,
    Truck,
} from '@lucide/vue';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import { dashboard, login } from '@/routes';

type PublicFarm = {
    id: number;
    name: string;
    location: string;
    address: string | null;
    phone: string | null;
    established_year: number | null;
};

type PublicEggGrade = {
    id: number;
    name: string;
    eggs_per_crate: number;
};

const props = withDefaults(
    defineProps<{
        farms?: PublicFarm[];
        eggGrades?: PublicEggGrade[];
    }>(),
    {
        farms: () => [],
        eggGrades: () => [],
    },
);

const currentYear = new Date().getFullYear();

const displayFarms = computed<PublicFarm[]>(() => {
    if (props.farms.length > 0) {
        return props.farms;
    }

    return [
        {
            id: 1,
            name: 'Gusau Farm',
            location: 'Gusau, Zamfara State',
            address: 'Gusau Poultry Operations Site, Zamfara State',
            phone: null,
            established_year: 2016,
        },
        {
            id: 2,
            name: 'Anka Farm',
            location: 'Anka, Zamfara State',
            address: 'Anka Poultry Operations Site, Zamfara State',
            phone: null,
            established_year: 2024,
        },
    ];
});

const displayEggSizes = computed<string>(() => {
    if (props.eggGrades.length > 0) {
        return props.eggGrades.map((grade) => grade.name).join(', ');
    }

    return 'Jumbo, Large, Medium, Small, Pullet';
});
</script>

<template>
    <div class="min-h-screen bg-background text-foreground">
        <Head title="Anka Integrated Farms Limited — Fresh Eggs & Poultry" />

        <header
            class="sticky top-0 z-30 border-b border-border/80 bg-card/90 backdrop-blur-xs"
        >
            <div
                class="mx-auto flex max-w-6xl items-center justify-between gap-4 px-4 py-3 sm:px-6 lg:px-8"
            >
                <a href="#" class="flex items-center gap-3">
                    <div
                        class="flex size-11 shrink-0 items-center justify-center rounded-xl border border-border/70 bg-white p-1 shadow-xs"
                    >
                        <img
                            src="/logo.png"
                            alt="Anka Integrated Farms"
                            class="h-full w-auto object-contain"
                        />
                    </div>
                    <div>
                        <div
                            class="text-sm font-bold tracking-tight text-foreground sm:text-base"
                        >
                            Anka Integrated Farms
                        </div>
                        <div class="text-[11px] text-muted-foreground">
                            Zamfara State, Nigeria
                        </div>
                    </div>
                </a>

                <nav
                    class="hidden items-center gap-6 text-sm font-medium text-muted-foreground md:flex"
                >
                    <a
                        href="#products"
                        class="transition-colors hover:text-foreground"
                    >
                        What We Sell
                    </a>
                    <a
                        href="#about"
                        class="transition-colors hover:text-foreground"
                    >
                        About Us
                    </a>
                    <a
                        href="#how-to-order"
                        class="transition-colors hover:text-foreground"
                    >
                        How to Order
                    </a>
                    <a
                        href="#contact"
                        class="transition-colors hover:text-foreground"
                    >
                        Our Farms &amp; Contact
                    </a>
                </nav>

                <div class="flex items-center gap-2">
                    <Button v-if="$page.props.auth.user" as-child size="sm">
                        <Link :href="dashboard()">Open Dashboard</Link>
                    </Button>
                    <Button v-else as-child size="sm">
                        <Link :href="login()">Staff Login</Link>
                    </Button>
                </div>
            </div>
        </header>

        <section
            class="relative overflow-hidden bg-gradient-to-br from-emerald-950 via-emerald-900 to-emerald-950 text-white"
        >
            <div
                class="pointer-events-none absolute -top-24 -left-24 size-96 rounded-full bg-amber-400/15 blur-3xl"
            />
            <div
                class="pointer-events-none absolute -right-24 -bottom-24 size-96 rounded-full bg-emerald-400/15 blur-3xl"
            />

            <div
                class="relative mx-auto grid max-w-6xl items-center gap-10 px-4 py-14 sm:px-6 lg:grid-cols-12 lg:px-8 lg:py-20"
            >
                <div class="space-y-6 lg:col-span-7">
                    <div
                        class="inline-flex items-center gap-2 rounded-full border border-amber-300/30 bg-white/10 px-3.5 py-1 text-xs font-medium text-amber-200 backdrop-blur-xs"
                    >
                        Modern Poultry &bull; Healthy Birds &bull; Quality Eggs
                    </div>

                    <h1
                        class="text-3xl leading-tight font-bold tracking-tight text-white sm:text-5xl"
                    >
                        Fresh, Graded Farm Eggs Straight from Zamfara.
                    </h1>

                    <p
                        class="max-w-2xl text-base leading-relaxed text-emerald-100/90 sm:text-lg"
                    >
                        Anka Integrated Farms Limited runs commercial layer
                        farms in Gusau and Anka, supplying clean, freshly
                        collected eggs and poultry products to wholesale
                        dealers, bakeries, shops, and families across Northern
                        Nigeria.
                    </p>

                    <div class="flex flex-wrap items-center gap-3 pt-1">
                        <Button
                            as-child
                            size="lg"
                            class="bg-amber-500 text-emerald-950 hover:bg-amber-400"
                        >
                            <a href="#contact">Contact &amp; Order</a>
                        </Button>
                        <Button
                            as-child
                            size="lg"
                            variant="outline"
                            class="border-white/25 bg-white/10 text-white hover:bg-white/20 hover:text-white"
                        >
                            <a href="#products">See What We Sell</a>
                        </Button>
                    </div>
                </div>

                <div class="flex justify-center lg:col-span-5 lg:justify-end">
                    <div
                        class="w-full max-w-sm rounded-3xl border border-white/15 bg-white/10 p-6 text-center backdrop-blur-xs"
                    >
                        <div
                            class="mx-auto mb-5 inline-flex rounded-3xl bg-white p-4 shadow-xl ring-4 ring-amber-400/25"
                        >
                            <img
                                src="/logo.png"
                                alt="Anka Integrated Farms Crest"
                                class="h-36 w-auto object-contain"
                            />
                        </div>
                        <div class="text-lg font-bold text-white">
                            Anka Integrated Farms Limited
                        </div>
                        <p class="mt-1 text-xs text-emerald-100/80">
                            Northwest&rsquo;s Finest Poultry &bull; Gusau &amp;
                            Anka
                        </p>
                    </div>
                </div>
            </div>

            <div class="border-t border-white/10 bg-black/20">
                <div
                    class="mx-auto grid max-w-6xl gap-4 px-4 py-5 text-xs sm:grid-cols-2 sm:px-6 lg:grid-cols-4 lg:px-8"
                >
                    <div class="flex items-center gap-2.5 text-emerald-100">
                        <Building2 class="size-4 shrink-0 text-amber-300" />
                        <span
                            >{{ displayFarms.length }} Farm Sites (Gusau &amp;
                            Anka)</span
                        >
                    </div>
                    <div class="flex items-center gap-2.5 text-emerald-100">
                        <Egg class="size-4 shrink-0 text-amber-300" />
                        <span>Collected &amp; Graded Fresh Daily</span>
                    </div>
                    <div class="flex items-center gap-2.5 text-emerald-100">
                        <Truck class="size-4 shrink-0 text-amber-300" />
                        <span>Wholesale &amp; Retail Orders</span>
                    </div>
                    <div class="flex items-center gap-2.5 text-emerald-100">
                        <ShieldCheck class="size-4 shrink-0 text-amber-300" />
                        <span>Clean Biosecurity &amp; Vet Care</span>
                    </div>
                </div>
            </div>
        </section>

        <section
            id="products"
            class="mx-auto max-w-6xl px-4 py-14 sm:px-6 lg:px-8 lg:py-16"
        >
            <div class="max-w-2xl space-y-2">
                <h2 class="text-2xl font-bold tracking-tight sm:text-3xl">
                    What We Sell
                </h2>
                <p class="text-sm text-muted-foreground sm:text-base">
                    Quality poultry products carefully sorted and packed at our
                    farms every day.
                </p>
            </div>

            <div class="mt-8 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                <div
                    class="rounded-2xl border border-border bg-card p-6 shadow-xs"
                >
                    <div
                        class="mb-4 inline-flex size-11 items-center justify-center rounded-xl bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300"
                    >
                        <Egg class="size-5" />
                    </div>
                    <h3 class="text-base font-semibold">
                        Fresh Graded Table Eggs
                    </h3>
                    <p class="mt-2 text-sm text-muted-foreground">
                        Clean, fresh eggs packed 30 per crate in clear sizes:
                        <strong class="text-foreground">{{
                            displayEggSizes
                        }}</strong
                        >.
                    </p>
                </div>

                <div
                    class="rounded-2xl border border-border bg-card p-6 shadow-xs"
                >
                    <div
                        class="mb-4 inline-flex size-11 items-center justify-center rounded-xl bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-300"
                    >
                        <Truck class="size-5" />
                    </div>
                    <h3 class="text-base font-semibold">
                        Wholesale Bulk Bookings
                    </h3>
                    <p class="mt-2 text-sm text-muted-foreground">
                        Depots, markets, hotels, and bakeries can book large
                        crate orders ahead of time and get a clear pickup date.
                    </p>
                </div>

                <div
                    class="rounded-2xl border border-border bg-card p-6 shadow-xs"
                >
                    <div
                        class="mb-4 inline-flex size-11 items-center justify-center rounded-xl bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300"
                    >
                        <Bird class="size-5" />
                    </div>
                    <h3 class="text-base font-semibold">Spent Layer Birds</h3>
                    <p class="mt-2 text-sm text-muted-foreground">
                        Healthy matured laying hens sold live in batches when a
                        laying flock completes its cycle.
                    </p>
                </div>

                <div
                    class="rounded-2xl border border-border bg-card p-6 shadow-xs"
                >
                    <div
                        class="mb-4 inline-flex size-11 items-center justify-center rounded-xl bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-300"
                    >
                        <Sprout class="size-5" />
                    </div>
                    <h3 class="text-base font-semibold">
                        Organic Poultry Manure
                    </h3>
                    <p class="mt-2 text-sm text-muted-foreground">
                        Dry, nutrient-rich bagged poultry manure available for
                        crop farmers and gardeners.
                    </p>
                </div>
            </div>
        </section>

        <section
            id="about"
            class="border-y border-border/70 bg-muted/30 py-14 lg:py-16"
        >
            <div
                class="mx-auto grid max-w-6xl gap-10 px-4 sm:px-6 lg:grid-cols-12 lg:px-8"
            >
                <div class="space-y-4 lg:col-span-6">
                    <h2 class="text-2xl font-bold tracking-tight sm:text-3xl">
                        About Anka Integrated Farms
                    </h2>
                    <p
                        class="text-sm leading-relaxed text-muted-foreground sm:text-base"
                    >
                        Started in Gusau in 2016 and expanded to Anka in 2024,
                        our company focuses on clean poultry housing, steady
                        feeding, timely vaccinations, and honest weights and
                        grading.
                    </p>
                    <ul class="space-y-2.5 text-sm text-foreground">
                        <li class="flex items-start gap-2.5">
                            <CheckCircle2
                                class="mt-0.5 size-4 shrink-0 text-primary"
                            />
                            <span>
                                Eggs are collected daily, sorted by size, and
                                stored in clean crates ready for dispatch.
                            </span>
                        </li>
                        <li class="flex items-start gap-2.5">
                            <CheckCircle2
                                class="mt-0.5 size-4 shrink-0 text-primary"
                            />
                            <span>
                                Every flock follows a veterinary vaccination
                                schedule and daily health checks.
                            </span>
                        </li>
                        <li class="flex items-start gap-2.5">
                            <CheckCircle2
                                class="mt-0.5 size-4 shrink-0 text-primary"
                            />
                            <span>
                                Clear invoices and receipts are issued for every
                                customer pickup and advance booking.
                            </span>
                        </li>
                    </ul>
                </div>

                <div
                    id="how-to-order"
                    class="rounded-2xl border border-border bg-card p-6 shadow-xs lg:col-span-6"
                >
                    <h3 class="text-lg font-bold tracking-tight">
                        How to Buy or Book Eggs
                    </h3>
                    <p class="mt-1 text-sm text-muted-foreground">
                        Buying for your shop or household is straightforward:
                    </p>

                    <div class="mt-5 space-y-4">
                        <div class="flex items-start gap-3">
                            <span
                                class="flex size-7 shrink-0 items-center justify-center rounded-full bg-primary text-xs font-bold text-primary-foreground"
                            >
                                1
                            </span>
                            <div>
                                <div class="text-sm font-semibold">
                                    Call or Visit Either Farm
                                </div>
                                <p class="text-xs text-muted-foreground">
                                    Let our sales team know the egg size and
                                    number of crates you need.
                                </p>
                            </div>
                        </div>

                        <div class="flex items-start gap-3">
                            <span
                                class="flex size-7 shrink-0 items-center justify-center rounded-full bg-primary text-xs font-bold text-primary-foreground"
                            >
                                2
                            </span>
                            <div>
                                <div class="text-sm font-semibold">
                                    Buy Ready Stock or Book Ahead
                                </div>
                                <p class="text-xs text-muted-foreground">
                                    Small orders can be picked up right away if
                                    available. Bulk orders get a confirmed
                                    pickup date in our queue.
                                </p>
                            </div>
                        </div>

                        <div class="flex items-start gap-3">
                            <span
                                class="flex size-7 shrink-0 items-center justify-center rounded-full bg-primary text-xs font-bold text-primary-foreground"
                            >
                                3
                            </span>
                            <div>
                                <div class="text-sm font-semibold">
                                    Load Fresh Crates with Official Invoice
                                </div>
                                <p class="text-xs text-muted-foreground">
                                    Pick up from Gusau or Anka farm and receive
                                    your printed or PDF invoice.
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <section
            id="contact"
            class="mx-auto max-w-6xl px-4 py-14 sm:px-6 lg:px-8 lg:py-16"
        >
            <div class="max-w-2xl space-y-2">
                <h2 class="text-2xl font-bold tracking-tight sm:text-3xl">
                    Our Farms &amp; Contact Information
                </h2>
                <p class="text-sm text-muted-foreground sm:text-base">
                    Visit or reach out to our sales desk at either Zamfara
                    location for prices and crate availability.
                </p>
            </div>

            <div class="mt-8 grid gap-6 lg:grid-cols-12">
                <div class="grid gap-5 sm:grid-cols-2 lg:col-span-8">
                    <div
                        v-for="farm in displayFarms"
                        :key="farm.id"
                        class="flex flex-col justify-between rounded-2xl border border-border bg-card p-6 shadow-xs"
                    >
                        <div class="space-y-3">
                            <div
                                class="flex items-center justify-between gap-2"
                            >
                                <h3 class="text-lg font-bold text-foreground">
                                    {{ farm.name }}
                                </h3>
                                <span
                                    v-if="farm.established_year"
                                    class="rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300"
                                >
                                    Since {{ farm.established_year }}
                                </span>
                            </div>

                            <div
                                class="space-y-2 text-sm text-muted-foreground"
                            >
                                <div class="flex items-start gap-2">
                                    <MapPin
                                        class="mt-0.5 size-4 shrink-0 text-primary"
                                    />
                                    <span>{{
                                        farm.address || farm.location
                                    }}</span>
                                </div>
                                <div class="flex items-center gap-2">
                                    <Phone
                                        class="size-4 shrink-0 text-primary"
                                    />
                                    <span v-if="farm.phone">{{
                                        farm.phone
                                    }}</span>
                                    <span v-else
                                        >Contact farm sales office on site</span
                                    >
                                </div>
                            </div>
                        </div>

                        <div
                            class="mt-5 border-t border-border/70 pt-3 text-xs text-muted-foreground"
                        >
                            Walk-in sales &amp; booked wholesale pickups
                        </div>
                    </div>
                </div>

                <div
                    class="rounded-2xl border border-emerald-900/20 bg-emerald-950 p-6 text-white shadow-xs lg:col-span-4"
                >
                    <h3 class="text-lg font-bold">Company Head Office</h3>
                    <p class="mt-1 text-xs text-emerald-200/80">
                        Anka Integrated Farms Limited
                    </p>

                    <div class="mt-5 space-y-3.5 text-sm text-emerald-100">
                        <div class="flex items-start gap-2.5">
                            <MapPin
                                class="mt-0.5 size-4 shrink-0 text-amber-300"
                            />
                            <span
                                >Gusau &amp; Anka, Zamfara State, Nigeria</span
                            >
                        </div>
                        <div class="flex items-start gap-2.5">
                            <Clock
                                class="mt-0.5 size-4 shrink-0 text-amber-300"
                            />
                            <div>
                                <div class="font-medium text-white">
                                    Sales &amp; Pickup Hours
                                </div>
                                <div class="text-xs text-emerald-200/80">
                                    Monday &ndash; Saturday: 7:30 AM &ndash;
                                    5:30 PM
                                </div>
                            </div>
                        </div>
                        <div class="flex items-center gap-2.5">
                            <Mail class="size-4 shrink-0 text-amber-300" />
                            <span>info@ankafarms.com</span>
                        </div>
                        <div class="flex items-center gap-2.5">
                            <CalendarCheck
                                class="size-4 shrink-0 text-amber-300"
                            />
                            <span>Advance bulk orders welcome</span>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <footer class="border-t border-border bg-card">
            <div
                class="mx-auto flex max-w-6xl flex-col items-center justify-between gap-4 px-4 py-6 text-xs text-muted-foreground sm:flex-row sm:px-6 lg:px-8"
            >
                <div class="flex items-center gap-2.5">
                    <img
                        src="/logo.png"
                        alt="Anka Integrated Farms"
                        class="h-7 w-auto object-contain"
                    />
                    <span
                        >&copy; {{ currentYear }} Anka Integrated Farms Limited.
                        All rights reserved.</span
                    >
                </div>

                <div class="flex items-center gap-4">
                    <span>Northwest&rsquo;s Finest Poultry</span>
                    <Link
                        :href="$page.props.auth.user ? dashboard() : login()"
                        class="font-medium text-foreground hover:text-primary"
                    >
                        {{
                            $page.props.auth.user
                                ? 'Open Dashboard'
                                : 'Staff Portal'
                        }}
                    </Link>
                </div>
            </div>
        </footer>
    </div>
</template>
