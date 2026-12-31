<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    ArrowDownLeft,
    ArrowRight,
    ChartNoAxesCombined,
    Check,
    Layers3,
    ReceiptText,
    UsersRound,
} from '@lucide/vue';
import { dashboard, login, register } from '@/routes';
import XliteLogo from '@/components/XliteLogo.vue';
import NetworkStatus from '@/components/NetworkStatus.vue';

const year = new Date().getFullYear();
</script>

<template>
    <NetworkStatus />
    <Head title="Xlite — Household spending, made simple">
        <meta
            name="description"
            content="Keep track of household expenses together with Xlite."
        />
    </Head>
    <div
        class="landing min-h-screen overflow-hidden bg-[#f3f6ed] text-[#193d31]"
    >
        <div
            class="landing-glow pointer-events-none absolute inset-x-0 top-0 h-[850px]"
            aria-hidden="true"
        ></div>
        <div class="relative mx-auto max-w-[1440px] px-5 sm:px-8 lg:px-14">
            <header
                class="flex h-24 items-center justify-between gap-4 border-b border-[#b9cbbd]/60"
            >
                <a
                    href="/"
                    class="flex items-center gap-2.5"
                    aria-label="Xlite home"
                >
                    <XliteLogo class="w-36 sm:w-40" />
                </a>
                <nav
                    aria-label="Main navigation"
                    class="flex items-center gap-3 sm:gap-7"
                >
                    <a
                        href="#features"
                        class="hidden text-sm font-medium text-[#466558] transition hover:text-[#173d30] sm:block"
                        >How it helps</a
                    >
                    <Link
                        v-if="$page.props.auth.user"
                        :href="dashboard()"
                        class="rounded-full bg-[#205d45] px-5 py-3 text-sm font-semibold text-white transition hover:bg-[#174a37]"
                        >Go to dashboard</Link
                    >
                    <template v-else>
                        <Link
                            :href="login()"
                            class="px-2 py-3 text-sm font-semibold text-[#315a48] hover:text-[#173d30]"
                            >Log in</Link
                        >
                        <Link
                            :href="register()"
                            class="inline-flex items-center gap-2 rounded-full bg-[#205d45] px-5 py-3 text-sm font-semibold text-white transition hover:bg-[#174a37]"
                            >Get started
                            <ArrowRight class="size-4" aria-hidden="true"
                        /></Link>
                    </template>
                </nav>
            </header>

            <main>
                <section
                    class="grid items-center gap-12 py-16 sm:py-24 lg:min-h-[650px] lg:grid-cols-[1fr_0.9fr] lg:gap-16 lg:py-20"
                >
                    <div class="max-w-[650px]">
                        <div
                            class="mb-7 inline-flex items-center gap-2 rounded-full border border-[#d2ddc9] bg-white/55 px-4 py-2 text-xs font-semibold tracking-[0.08em] text-[#557c5d] uppercase backdrop-blur-sm"
                        >
                            <span
                                class="size-2 rounded-full bg-[#7ba766]"
                            ></span>
                            A little more clarity, together
                        </div>
                        <h1
                            class="text-[clamp(3.25rem,6.6vw,6.1rem)] leading-[0.99] font-semibold tracking-[-0.065em] text-[#173f31]"
                        >
                            Home expenses,<br /><span class="text-[#81a66f]"
                                >in harmony.</span
                            >
                        </h1>
                        <p
                            class="mt-7 max-w-md text-base leading-8 text-[#61796c] sm:text-lg"
                        >
                            A simpler way to keep track of the little things and
                            the big things your household spends on.
                        </p>
                        <div class="mt-9 flex flex-wrap items-center gap-5">
                            <Link
                                :href="
                                    $page.props.auth.user
                                        ? dashboard()
                                        : register()
                                "
                                class="inline-flex items-center gap-3 rounded-full bg-[#205d45] px-6 py-4 text-sm font-semibold text-white shadow-[0_12px_24px_rgba(32,93,69,0.18)] transition hover:-translate-y-0.5 hover:bg-[#174a37]"
                                >{{
                                    $page.props.auth.user
                                        ? 'Go to dashboard'
                                        : 'Start tracking'
                                }}
                                <ArrowRight class="size-4"
                            /></Link>
                            <a
                                href="#features"
                                class="inline-flex items-center gap-2 text-sm font-semibold text-[#476956] hover:text-[#173d30]"
                                >See how it works
                                <span aria-hidden="true">↓</span></a
                            >
                        </div>
                        <div
                            class="mt-12 flex items-center gap-3 text-sm text-[#6c8172]"
                        >
                            <span
                                class="flex size-7 items-center justify-center rounded-full bg-[#dcebd5] text-[#4b8055]"
                                ><Check class="size-4"
                            /></span>
                            Made for the way households spend
                        </div>
                    </div>

                    <div
                        class="relative mx-auto w-full max-w-[520px] py-6 sm:px-5"
                    >
                        <div
                            class="absolute top-0 right-2 size-40 rounded-full bg-[#b8d995]/60 blur-2xl"
                            aria-hidden="true"
                        ></div>
                        <div
                            class="absolute bottom-0 left-0 size-44 rounded-full bg-[#b6d9c5]/70 blur-3xl"
                            aria-hidden="true"
                        ></div>
                        <div
                            class="landing-card glass-panel relative rounded-[30px] border border-white/80 bg-white/55 p-6 shadow-[0_24px_80px_rgba(53,93,64,0.13)] backdrop-blur-xl sm:p-8"
                        >
                            <div class="flex items-center justify-between">
                                <div>
                                    <p
                                        class="text-xs font-semibold tracking-[0.12em] text-[#789385] uppercase"
                                    >
                                        Your household
                                    </p>
                                    <h2
                                        class="mt-2 text-xl font-semibold tracking-tight"
                                    >
                                        A clearer picture
                                    </h2>
                                </div>
                                <span
                                    class="rounded-full bg-[#d9ead4] px-3 py-1.5 text-xs font-semibold text-[#427450]"
                                    >Example</span
                                >
                            </div>
                            <div
                                class="mt-7 rounded-2xl bg-[#214f3c] p-5 text-white shadow-[0_12px_32px_rgba(31,79,59,0.18)]"
                            >
                                <div
                                    class="flex items-center justify-between text-xs text-[#c7dfcb]"
                                >
                                    <span>Household spending</span
                                    ><span>This month</span>
                                </div>
                                <p
                                    class="mt-3 text-3xl font-semibold tracking-tight sm:text-4xl"
                                >
                                    UGX 285,000
                                </p>
                                <div
                                    class="mt-6 flex items-end gap-2"
                                    aria-hidden="true"
                                >
                                    <span
                                        class="h-5 flex-1 rounded-t-md bg-[#82b58c]/45"
                                    ></span
                                    ><span
                                        class="h-9 flex-1 rounded-t-md bg-[#82b58c]/60"
                                    ></span
                                    ><span
                                        class="h-7 flex-1 rounded-t-md bg-[#82b58c]/45"
                                    ></span
                                    ><span
                                        class="h-12 flex-1 rounded-t-md bg-[#82b58c]/70"
                                    ></span
                                    ><span
                                        class="h-8 flex-1 rounded-t-md bg-[#82b58c]/50"
                                    ></span
                                    ><span
                                        class="h-14 flex-1 rounded-t-md bg-[#c9e9bd]"
                                    ></span
                                    ><span
                                        class="h-10 flex-1 rounded-t-md bg-[#82b58c]/60"
                                    ></span>
                                </div>
                            </div>
                            <div class="mt-6 flex items-center justify-between">
                                <span class="text-sm font-semibold"
                                    >Recent expenses</span
                                ><span class="text-xs text-[#789385]"
                                    >Example activity</span
                                >
                            </div>
                            <div class="mt-3 divide-y divide-[#d9e4d8]">
                                <div class="flex items-center gap-3 py-3">
                                    <span
                                        class="flex size-10 items-center justify-center rounded-xl bg-[#e2eddf] text-[#598166]"
                                        ><ReceiptText class="size-4"
                                    /></span>
                                    <div class="flex-1">
                                        <p class="text-sm font-semibold">
                                            Groceries
                                        </p>
                                        <p class="text-xs text-[#85978a]">
                                            Household expense
                                        </p>
                                    </div>
                                    <span class="text-sm font-semibold"
                                        >UGX 85,000</span
                                    >
                                </div>
                                <div class="flex items-center gap-3 pt-3">
                                    <span
                                        class="flex size-10 items-center justify-center rounded-xl bg-[#f3eadb] text-[#ad8a5b]"
                                        ><ArrowDownLeft class="size-4"
                                    /></span>
                                    <div class="flex-1">
                                        <p class="text-sm font-semibold">
                                            Electricity
                                        </p>
                                        <p class="text-xs text-[#85978a]">
                                            Household expense
                                        </p>
                                    </div>
                                    <span class="text-sm font-semibold"
                                        >UGX 50,000</span
                                    >
                                </div>
                            </div>
                        </div>
                    </div>
                </section>

                <section
                    id="features"
                    class="border-t border-[#c4d4c5]/70 py-16 sm:py-20"
                >
                    <div class="flex flex-wrap items-end justify-between gap-4">
                        <div>
                            <p
                                class="text-xs font-bold tracking-[0.16em] text-[#719378] uppercase"
                            >
                                Less guesswork, more living
                            </p>
                            <h2
                                class="mt-3 text-3xl font-semibold tracking-[-0.04em] sm:text-4xl"
                            >
                                Everything in its place.
                            </h2>
                        </div>
                        <p class="max-w-sm text-sm leading-6 text-[#6c8172]">
                            From everyday purchases to monthly bills, keep your
                            household spending easy to follow.
                        </p>
                    </div>
                    <div class="mt-9 grid gap-4 md:grid-cols-3">
                        <article
                            class="landing-card rounded-[24px] border border-white/80 bg-white/45 p-6 backdrop-blur-sm"
                        >
                            <span
                                class="flex size-11 items-center justify-center rounded-2xl bg-[#dfeedd] text-[#4c7b57]"
                                ><ReceiptText class="size-5"
                            /></span>
                            <h3 class="mt-6 text-lg font-semibold">
                                Keep a shared record
                            </h3>
                            <p class="mt-2 text-sm leading-6 text-[#6c8172]">
                                Record expenses and see each payment whenever
                                you need it.
                            </p>
                        </article>
                        <article
                            class="landing-card rounded-[24px] border border-white/80 bg-white/45 p-6 backdrop-blur-sm"
                        >
                            <span
                                class="flex size-11 items-center justify-center rounded-2xl bg-[#e9ebd9] text-[#758a59]"
                                ><ChartNoAxesCombined class="size-5"
                            /></span>
                            <h3 class="mt-6 text-lg font-semibold">
                                See where it goes
                            </h3>
                            <p class="mt-2 text-sm leading-6 text-[#6c8172]">
                                Explore spending totals and find the details
                                behind them.
                            </p>
                        </article>
                        <article
                            class="landing-card rounded-[24px] border border-white/80 bg-white/45 p-6 backdrop-blur-sm"
                        >
                            <span
                                class="flex size-11 items-center justify-center rounded-2xl bg-[#dfeae3] text-[#5e8874]"
                                ><UsersRound class="size-5"
                            /></span>
                            <h3 class="mt-6 text-lg font-semibold">
                                Better together
                            </h3>
                            <p class="mt-2 text-sm leading-6 text-[#6c8172]">
                                Invite household members and keep everyone on
                                the same page.
                            </p>
                        </article>
                    </div>
                </section>
                <section
                    class="mb-16 flex flex-wrap items-center justify-between gap-7 rounded-[28px] border border-white/80 bg-white/55 p-8 backdrop-blur-lg sm:p-10"
                >
                    <div>
                        <div
                            class="flex items-center gap-2 text-xs font-semibold tracking-[0.12em] text-[#789379] uppercase"
                        >
                            <Layers3 class="size-4" /> A little clarity goes a
                            long way
                        </div>
                        <h2
                            class="mt-3 text-2xl font-semibold tracking-tight sm:text-3xl"
                        >
                            Ready to make room for simpler?
                        </h2>
                    </div>
                    <Link
                        :href="$page.props.auth.user ? dashboard() : register()"
                        class="inline-flex items-center gap-3 rounded-full bg-[#205d45] px-6 py-3.5 text-sm font-semibold text-white transition hover:bg-[#174a37]"
                        >{{
                            $page.props.auth.user
                                ? 'Go to dashboard'
                                : 'Get started'
                        }}
                        <ArrowRight class="size-4"
                    /></Link>
                </section>
            </main>
            <footer
                class="flex flex-wrap items-center justify-between gap-4 border-t border-[#c4d4c5]/70 py-7 text-xs text-[#71887a]"
            >
                <span>© {{ year }} KamaTrust AI. All rights reserved.</span
                ><span>Made for the place you call home.</span>
            </footer>
        </div>
    </div>
</template>

<style scoped>
.landing {
    position: relative;
}
.landing-glow {
    background:
        radial-gradient(
            ellipse at 78% 12%,
            rgba(201, 228, 180, 0.7),
            transparent 48%
        ),
        radial-gradient(
            ellipse at 20% 35%,
            rgba(226, 237, 218, 0.85),
            transparent 50%
        );
}
@media (prefers-reduced-motion: no-preference) {
    .landing-card {
        animation: rise-in 650ms ease-out both;
        transition:
            transform 220ms ease,
            box-shadow 220ms ease;
    }
    .landing-card:hover {
        transform: translateY(-5px);
        box-shadow: 0 18px 38px rgba(53, 93, 64, 0.12);
    }
    @keyframes rise-in {
        from {
            opacity: 0;
            transform: translateY(16px);
        }
        to {
            opacity: 1;
            transform: translateY(0);
        }
    }
}
</style>
