<script setup lang="ts">
import { Head, Link } from "@inertiajs/vue3";
import AppLayout from "@/Layouts/AppLayout.vue";
import { FileCheck2, Files, ScrollText, ArrowRight, BriefcaseBusiness } from '@lucide/vue';

const props = defineProps<{
    selectedClientId?: string;
    sourceInvoiceId?: string;
}>();
const items = [
    {
        type: "badan_hukum",
        title: "Badan Hukum / Usaha",
        desc: "PT, PMA, CV, Koperasi, Yayasan, Perkumpulan, Firma",
    },
    {
        type: "non_badan_hukum",
        title: "Non Badan Hukum",
        desc: "Perjanjian, waris, kuasa, wasiat, dan fidusia",
    },
    {
        type: "ppat",
        title: "PPAT",
        desc: "Jual beli, hibah, APHT, roya, balik nama dan pertanahan",
    },
];
const registers = [
    {kind:'legalisasi',title:'Legalisasi',description:'Catat tanggal surat, tanggal legalisasi, sifat surat, dan nomor surat legalisasi.',icon:FileCheck2,color:'bg-emerald-50 text-emerald-800'},
    {kind:'waarmerking',title:'Waarmerking',description:'Daftarkan surat beserta sifat surat, nomor waarmerking, dan beberapa penghadap.',icon:Files,color:'bg-sky-50 text-sky-800'},
    {kind:'keterangan_hak_waris',title:'Keterangan Mengenai Hak Waris',description:'Catat nama pewaris, data kematian, akta kematian, dan informasi ada atau tidaknya wasiat.',icon:ScrollText,color:'bg-amber-50 text-amber-900'},
    {kind:'pekerjaan_lainnya',title:'Pekerjaan Lainnya',description:'Catat jenis pekerjaan, nama pemohon, tanggal, dan catatan dengan nomor surat otomatis.',icon:BriefcaseBusiness,color:'bg-violet-50 text-violet-800'},
];
const formUrl = (type: string) => {
    const params = new URLSearchParams({ type });
    if (props.selectedClientId) params.set("client", props.selectedClientId);
    if (props.sourceInvoiceId) params.set("invoice", props.sourceInvoiceId);

    return `/dashboard/jobs/new?${params.toString()}`;
};
</script>

<template>
    <Head title="Pilih Jenis Berkas" />
    <AppLayout>
        <div class="mx-auto max-w-5xl">
            <p class="text-sm font-bold text-pink-600">Registrasi berkas</p>
            <h1 class="text-3xl font-black">Pilih Jenis Pekerjaan</h1>
            <p class="mt-2 text-slate-500">
                Pilih kategori agar formulir mengikuti alur administrasi yang
                sesuai.
            </p>
            <div
                v-if="selectedClientId"
                class="mt-5 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-bold text-emerald-700"
            >
                Client dari Invoice akan otomatis dipilih pada formulir berkas.
            </div>
            <div class="mt-6 grid gap-2.5 sm:grid-cols-2 sm:gap-4 xl:grid-cols-3">
                <Link
                    v-for="item in items"
                    :key="item.type"
                    :href="formUrl(item.type)"
                    class="job-type-card group flex flex-col rounded-2xl border bg-white p-4 shadow-sm transition hover:-translate-y-0.5 hover:border-pink-300 hover:shadow-md sm:p-5"
                >
                    <div class="flex items-center gap-3">
                        <span class="grid h-8 w-8 shrink-0 place-items-center rounded-lg bg-pink-50 text-base font-black text-pink-600 md:h-10 md:w-10 md:rounded-xl md:text-lg" aria-hidden="true">+</span>
                        <h2 class="text-sm font-black leading-5 md:text-lg md:leading-6">{{ item.title }}</h2>
                    </div>
                    <p class="mt-3 hidden flex-1 text-sm leading-5 text-slate-500 md:block">
                        {{ item.desc }}
                    </p>
                    <p class="mt-3 hidden text-sm font-bold text-pink-600 md:block">Buka formulir →</p>
                </Link>
            </div>
            <section v-if="!sourceInvoiceId" class="mt-6">
                <h2 class="text-xl font-black">Registrasi Surat Notaris</h2>
                <p class="mt-2 text-sm text-stone-600">Pilih jenis surat untuk mengisi data dan melihat daftar surat yang telah disimpan.</p>
                <div class="mt-4 grid gap-2.5 sm:grid-cols-2 sm:gap-4">
                    <article v-for="item in registers" :key="item.kind" class="register-card flex flex-col rounded-2xl border border-[#e9decd] bg-white p-3 shadow-sm sm:p-5">
                        <div class="flex items-center gap-3">
                            <span class="grid h-8 w-8 shrink-0 place-items-center rounded-lg md:h-10 md:w-10 md:rounded-xl" :class="item.color"><component :is="item.icon" class="h-4 w-4 md:h-5 md:w-5" aria-hidden="true"/></span>
                            <h3 class="text-sm font-black leading-5 md:text-lg md:leading-6">{{item.title}}</h3>
                        </div>
                        <p class="mt-3 hidden flex-1 text-sm leading-5 text-stone-600 md:block">{{item.description}}</p>
                        <Link :href="`/dashboard/jobs/registers/${item.kind}/new`" class="mt-2 inline-flex min-h-9 items-center justify-center gap-2 rounded-xl bg-[#806329] px-3 text-xs font-bold text-white md:mt-3 md:min-h-11 md:px-4 md:text-sm">Buka formulir<ArrowRight class="h-4 w-4"/></Link>
                        <Link :href="`/dashboard/jobs/registers/${item.kind}`" :aria-label="`Lihat daftar ${item.title}`" class="mt-1 hidden min-h-11 items-center justify-center text-sm font-bold text-[#806329] md:inline-flex">Lihat daftar</Link>
                    </article>
                </div>
            </section>
        </div>
    </AppLayout>
</template>
