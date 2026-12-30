<script setup lang="ts">
import { reactive, ref } from 'vue';

// Filter rentang tanggal rekap absensi: tombol cepat + dua tanggal. Memanggil `apply` dengan start/end (YYYY-MM-DD).
const props = defineProps<{ start: string; end: string }>();
const emit = defineEmits<{ apply: [start: string, end: string] }>();
const range = reactive({ start: props.start, end: props.end });
const error = ref('');
const iso = (d: Date) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
const presets = [
    { label: 'Hari ini', get: () => { const t = new Date(); return [t, t]; } },
    { label: '7 hari terakhir', get: () => { const t = new Date(); const s = new Date(); s.setDate(t.getDate() - 6); return [s, t]; } },
    { label: 'Bulan ini', get: () => { const t = new Date(); return [new Date(t.getFullYear(), t.getMonth(), 1), t]; } },
    { label: 'Bulan lalu', get: () => { const t = new Date(); return [new Date(t.getFullYear(), t.getMonth() - 1, 1), new Date(t.getFullYear(), t.getMonth(), 0)]; } },
];
const submit = () => {
    error.value = '';
    if (!range.start || !range.end) { error.value = 'Isi tanggal mulai dan tanggal akhir.'; return; }
    if (range.start > range.end) { error.value = 'Tanggal akhir tidak boleh sebelum tanggal mulai.'; return; }
    emit('apply', range.start, range.end);
};
const pick = (p: (typeof presets)[number]) => { const [s, e] = p.get(); range.start = iso(s); range.end = iso(e); submit(); };
</script>

<template>
    <section aria-label="Filter rentang tanggal" class="rounded-2xl border border-[#EAE3D2] bg-white p-4 shadow-sm">
        <div class="flex flex-wrap gap-2" role="group" aria-label="Pilihan cepat rentang tanggal">
            <button v-for="p in presets" :key="p.label" type="button" class="rounded-full border border-[#EAE3D2] bg-[#FBF7EE] px-3 py-1.5 text-xs font-bold text-[#806329] hover:border-[#c8ad7f]" @click="pick(p)">{{ p.label }}</button>
        </div>
        <form class="mt-3 flex flex-wrap items-center gap-2" @submit.prevent="submit">
            <input v-model="range.start" type="date" aria-label="Tanggal mulai" class="h-10 min-w-[9.5rem] flex-1 rounded-xl border border-slate-200 bg-white px-3 text-sm font-medium sm:flex-none" />
            <span class="hidden text-sm text-stone-500 sm:inline">s/d</span>
            <input v-model="range.end" type="date" aria-label="Tanggal akhir" class="h-10 min-w-[9.5rem] flex-1 rounded-xl border border-slate-200 bg-white px-3 text-sm font-medium sm:flex-none" />
            <button type="submit" class="h-10 rounded-xl bg-[#B8923B] px-4 text-sm font-bold text-white hover:bg-[#A9802F]">Terapkan</button>
        </form>
        <p v-if="error" role="alert" class="mt-2 text-sm font-semibold text-rose-700">{{ error }}</p>
    </section>
</template>
