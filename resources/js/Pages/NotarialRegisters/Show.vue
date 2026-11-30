<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { Pencil } from '@lucide/vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import PageHeader from '@/Components/DesignSystem/PageHeader.vue';
import DeleteToTrashButton from '@/Components/DeleteToTrashButton.vue';
const p=defineProps<{kind:string;title:string;record:any}>();
const page=usePage<any>();
const base=`/dashboard/jobs/registers/${p.kind}`;
const otherWork=p.kind==='pekerjaan_lainnya';
const date=(value:string)=>value?new Date(value.slice(0,10)+'T00:00:00').toLocaleDateString('id-ID',{day:'numeric',month:'long',year:'numeric'}):'—';
const fields=otherWork ? [['Nomor Surat',p.record.letter_number],['Tanggal',date(p.record.record_date)],['Jenis Pekerjaan',p.record.work_type],['Nama Pemohon',p.record.applicant_name]] : p.kind==='keterangan_hak_waris' ? [
    ['Tanggal',date(p.record.record_date)],['No Surat Keterangan Ahli Waris',p.record.letter_number],['Tempat Kematian',p.record.death_place],['Tanggal Kematian',date(p.record.death_date)],['Tanggal Akta Kematian',date(p.record.death_certificate_date)],['Nomor Akta Kematian',p.record.death_certificate_number],['Apakah Ada Wasiat',p.record.has_will?'Ya':'Tidak'],
] : [['Tanggal Surat',date(p.record.letter_date)],[p.kind==='legalisasi'?'Tanggal Legalisasi':'Tanggal Didaftarkan',date(p.record.registration_date)],['Nomor Surat '+p.title,p.record.letter_number]];
if (!otherWork) fields.unshift(['Nomor Berkas',p.record.tracking_code || '—']);
</script>
<template>
    <Head :title="title+' · '+record.letter_number"/><AppLayout><main class="mx-auto max-w-4xl space-y-6 p-2 sm:p-4">
        <PageHeader :title="title" section="Registrasi Surat Notaris" :description="record.letter_number"><template #actions><Link :href="`${base}/${record.id}/edit`" class="inline-flex min-h-11 items-center gap-2 rounded-xl border border-[#c8ad7f] bg-white px-4 text-sm font-bold text-[#806329]"><Pencil class="h-4 w-4"/>Edit</Link><DeleteToTrashButton :url="`${base}/${record.id}`" :name="`${title} · ${record.tracking_code || record.letter_number}`" /></template></PageHeader>
        <p v-if="page.props.flash?.success" role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm font-semibold text-emerald-800">{{page.props.flash.success}}</p>
        <div class="flex flex-wrap gap-x-6 gap-y-2"><Link :href="base" class="inline-flex min-h-11 items-center text-sm font-bold text-[#806329]">← Kembali ke daftar</Link><Link href="/dashboard/jobs" class="inline-flex min-h-11 items-center text-sm font-bold text-[#806329]">Lihat di Data Berkas →</Link></div>
        <section class="space-y-6 rounded-3xl border border-[#e9decd] bg-white p-5 shadow-sm sm:p-7"><h2 class="text-xl font-black">{{otherWork ? 'Detail Pekerjaan' : 'Detail Surat'}}</h2><dl class="grid gap-6 sm:grid-cols-2"><div v-for="[label,value] in fields" :key="label" class="min-w-0"><dt class="text-xs font-semibold uppercase tracking-wide text-stone-500">{{label}}</dt><dd class="mt-2 break-words font-semibold">{{value}}</dd></div></dl>
            <div v-if="otherWork" class="border-t border-[#e9decd] pt-5"><h3 class="font-bold">Catatan</h3><p class="mt-3 whitespace-pre-wrap break-words text-sm leading-7 text-stone-700">{{record.notes || 'Tidak ada catatan.'}}</p></div>
            <div v-if="kind!=='keterangan_hak_waris' && !otherWork" class="border-t border-[#e9decd] pt-5"><h3 class="font-bold">Sifat Surat</h3><p class="mt-3 whitespace-pre-wrap break-words text-sm leading-7 text-stone-700">{{record.letter_nature}}</p></div>
            <div v-if="!otherWork" class="border-t border-[#e9decd] pt-5"><h3 class="font-bold">{{kind==='keterangan_hak_waris'?'Nama Pewaris':'Penghadap'}}</h3><ol v-if="(kind==='keterangan_hak_waris'?record.decedent_names:record.appearing_parties).length" class="mt-3 list-inside list-decimal space-y-2 text-sm leading-6"><li v-for="(name,index) in (kind==='keterangan_hak_waris'?record.decedent_names:record.appearing_parties)" :key="index" class="break-words">{{name}}</li></ol><p v-else class="mt-3 text-sm text-stone-500">Belum ada data.</p></div>
        </section>
    </main></AppLayout>
</template>
