<script setup lang="ts">
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { Plus, Search, Files } from '@lucide/vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import PageHeader from '@/Components/DesignSystem/PageHeader.vue';
const p=defineProps<{kind:string;title:string;search:string;records:any}>();
const search=ref(p.search);
const base=`/dashboard/jobs/registers/${p.kind}`;
const otherWork=p.kind==='pekerjaan_lainnya';
const load=()=>router.get(base,{search:search.value},{preserveState:true,replace:true});
const date=(value:string)=>value?new Date(value.slice(0,10)+'T00:00:00').toLocaleDateString('id-ID',{day:'numeric',month:'long',year:'numeric'}):'—';
</script>
<template>
    <Head :title="title"/><AppLayout><main class="mx-auto max-w-6xl space-y-6 p-2 sm:p-4">
        <PageHeader :title="title" section="Registrasi Surat Notaris" :description="`Daftar ${title} yang telah disimpan.`"><template #actions><Link :href="base+'/new'" class="inline-flex min-h-11 items-center gap-2 rounded-xl bg-[#806329] px-4 text-sm font-bold text-white"><Plus class="h-4 w-4"/>Tambah {{title}}</Link></template></PageHeader>
        <Link href="/dashboard/jobs/new" class="inline-flex min-h-11 items-center text-sm font-bold text-[#806329]">← Pilih jenis berkas</Link>
        <section class="overflow-hidden rounded-3xl border border-[#e9decd] bg-white shadow-sm">
            <form @submit.prevent="load" class="flex flex-wrap gap-3 border-b border-[#e9decd] p-5"><label class="relative min-w-0 flex-1"><span class="sr-only">Cari nomor berkas, surat, atau nama</span><Search class="pointer-events-none absolute left-3 top-3.5 h-4 w-4 text-stone-500"/><input v-model="search" maxlength="191" placeholder="Cari nomor berkas, surat, atau nama..." class="h-11 w-full rounded-xl border border-[#dfd4c0] pr-3 text-sm" style="padding-left:2.25rem"/></label><button type="submit" class="min-h-11 rounded-xl bg-[#806329] px-4 text-sm font-bold text-white">Cari</button></form>
            <div v-if="!records.data.length" class="p-12 text-center"><Files class="mx-auto h-10 w-10 text-[#806329]"/><h2 class="mt-4 font-bold">Belum ada data {{title}}</h2><p class="mt-2 text-sm text-stone-600">Tambahkan surat baru atau sesuaikan pencarian.</p></div>
            <div v-else class="overflow-x-auto"><table class="w-full min-w-[700px] text-left text-sm"><thead class="bg-[#f1e8d8] text-xs uppercase text-stone-600"><tr><th class="p-4">No.</th><th class="p-4">{{otherWork?'Nomor Surat':'Nomor Berkas / Surat'}}</th><th class="p-4">Tanggal</th><th class="p-4">{{otherWork?'Nama Pemohon':kind==='keterangan_hak_waris'?'Nama Pewaris':kind==='waarmerking'?'Penghadap':'Sifat Surat'}}</th><th v-if="otherWork" class="p-4">Jenis Pekerjaan</th><th class="p-4">Aksi</th></tr></thead><tbody class="divide-y divide-[#eee5d8]"><tr v-for="(row,index) in records.data" :key="row.id" class="align-top"><td class="p-4 text-stone-500">{{records.from+index}}</td><td class="max-w-60 break-words p-4"><p class="font-bold text-[#806329]">{{row.tracking_code || '—'}}</p><p v-if="!otherWork" class="mt-1 text-xs text-stone-500">Nomor surat: {{row.letter_number}}</p></td><td class="whitespace-nowrap p-4">{{date(row.record_date || row.registration_date)}}</td><td class="max-w-80 p-4"><p class="line-clamp-3 whitespace-pre-line break-words">{{otherWork?row.applicant_name:kind==='keterangan_hak_waris'?row.decedent_names.join(', '):kind==='waarmerking'?row.appearing_parties.join(', '):row.letter_nature}}</p></td><td v-if="otherWork" class="max-w-80 break-words p-4">{{row.work_type}}</td><td class="p-4"><Link :href="`${base}/${row.id}`" class="inline-flex min-h-11 items-center rounded-xl border border-sky-200 bg-sky-50 px-4 font-bold text-sky-800">Detail</Link></td></tr></tbody></table></div>
            <footer class="flex flex-wrap items-center justify-between gap-3 border-t border-[#e9decd] p-5 text-sm text-stone-600"><span>{{records.total}} surat · Halaman {{records.current_page}} dari {{records.last_page}}</span><div class="flex gap-3"><Link v-if="records.prev_page_url" :href="records.prev_page_url" class="inline-flex min-h-11 items-center rounded-xl border px-3">Sebelumnya</Link><Link v-if="records.next_page_url" :href="records.next_page_url" class="inline-flex min-h-11 items-center rounded-xl border px-3">Berikutnya</Link></div></footer>
        </section>
    </main></AppLayout>
</template>
