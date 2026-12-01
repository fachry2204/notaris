<script setup lang="ts">
import { ref } from "vue";
import { ChevronDown } from "@lucide/vue";

/**
 * Isi (mis. formulir filter) dilipat di layar kecil agar tidak memakan tinggi layar: yang tampil hanya
 * ringkasan dan tombol buka. Di layar md ke atas isi selalu terbuka dan tombolnya tidak muncul.
 */
defineProps<{ summary: string; openLabel?: string; closeLabel?: string }>();
const open = ref(false);
</script>

<template>
    <div>
        <div class="mt-2 flex items-center justify-between gap-3 md:hidden">
            <span class="min-w-0 text-xs text-stone-500">{{ summary }}</span>
            <button type="button" :aria-expanded="open" class="inline-flex shrink-0 items-center gap-1 rounded-xl border border-[#c8ad7f] bg-white px-3 py-1.5 text-xs font-bold text-[#806329]" @click="open = !open">
                {{ open ? (closeLabel || "Tutup") : (openLabel || "Ubah filter") }}
                <ChevronDown class="h-3.5 w-3.5 transition-transform" :class="open ? 'rotate-180' : ''" aria-hidden="true" />
            </button>
        </div>
        <div :class="open ? 'mt-3 block' : 'hidden md:block'"><slot /></div>
    </div>
</template>
