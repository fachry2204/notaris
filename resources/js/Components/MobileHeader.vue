<script setup lang="ts">
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { Bell, LogOut } from '@lucide/vue';
import TrashLink from '@/Components/TrashLink.vue';

const page = usePage();
const branding = computed(() => (page.props.branding || {}) as Record<string, string>);
const canManageTrash = computed(() => (page.props.auth as any)?.canManageTrash === true);
</script>

<template>
    <header aria-label="Header kantor" class="office-mobile-header flex shrink-0 items-center gap-3 bg-gradient-to-r from-[#06362b] to-[#064636] px-5 py-6 font-sans text-white md:hidden">
        <Link href="/dashboard" aria-label="Buka dashboard" class="flex min-w-0 flex-1 items-center gap-3 rounded-xl focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-amber-300">
            <span class="grid h-12 w-12 shrink-0 place-items-center overflow-hidden rounded-xl border border-amber-400 bg-[#fffdfa]">
                <img :src="branding.logoUrl || '/images/dashboard/nr-gold-logo.png'" alt="Logo kantor" :class="branding.logoUrl ? 'h-full w-full object-contain' : 'h-[140%] w-full self-start object-cover object-top'" />
            </span>
            <span class="min-w-0">
                <span class="block break-words text-lg font-extrabold leading-tight">{{ branding.appName || 'NOTARIS DIGITAL' }}</span>
                <span class="mt-1 block break-words text-xs leading-5 text-emerald-100">{{ branding.officeName || 'Kantor Notaris' }}</span>
            </span>
        </Link>
        <div v-if="canManageTrash" class="office-mobile-actions flex shrink-0 items-center gap-0.5">
            <TrashLink light />
            <button type="button" aria-label="Notifikasi" title="Notifikasi" class="grid h-11 w-11 place-items-center rounded-xl text-white hover:bg-white/15"><Bell aria-hidden="true" class="h-5 w-5" /></button>
        </div>
        <Link href="/logout" method="post" as="button" aria-label="Keluar" title="Keluar" class="grid h-11 w-11 shrink-0 place-items-center rounded-full border border-white/30 bg-white/10 text-white transition hover:bg-white/20 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-amber-300 focus-visible:ring-offset-2 focus-visible:ring-offset-emerald-900">
            <LogOut class="h-5 w-5" />
        </Link>
    </header>
</template>

<style scoped>
@media (max-width: 359px) {
    .office-mobile-header { flex-wrap: wrap; row-gap: 4px; padding-top: 16px; padding-bottom: 12px; }
    .office-mobile-actions { order: 3; width: 100%; justify-content: flex-end; }
}
</style>
