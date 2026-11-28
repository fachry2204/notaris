<script setup lang="ts">
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { LogOut } from '@lucide/vue';

const page = usePage();
const branding = computed(() => (page.props.branding || {}) as Record<string, string>);
</script>

<template>
    <header aria-label="Header kantor" class="flex shrink-0 items-center gap-3 bg-gradient-to-r from-[#06362b] to-[#064636] px-5 py-6 font-sans text-white md:hidden">
        <Link href="/dashboard" aria-label="Buka dashboard" class="flex min-w-0 flex-1 items-center gap-3 rounded-xl focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-amber-300">
            <span class="grid h-12 w-12 shrink-0 place-items-center overflow-hidden rounded-xl border border-amber-400 bg-[#fffdfa]">
                <img :src="branding.logoUrl || '/images/dashboard/nr-gold-logo.png'" alt="Logo kantor" class="h-full w-full object-contain" />
            </span>
            <span class="min-w-0">
                <span class="block break-words text-lg font-extrabold leading-tight">{{ branding.appName || 'NOTARIS DIGITAL' }}</span>
                <span class="mt-1 block break-words text-xs leading-5 text-emerald-100">{{ branding.officeName || 'Kantor Notaris' }}</span>
            </span>
        </Link>
        <Link href="/logout" method="post" as="button" aria-label="Keluar" title="Keluar" class="grid h-11 w-11 shrink-0 place-items-center rounded-full border border-white/30 bg-white/10 text-white transition hover:bg-white/20 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-amber-300 focus-visible:ring-offset-2 focus-visible:ring-offset-emerald-900">
            <LogOut class="h-5 w-5" />
        </Link>
    </header>
</template>
