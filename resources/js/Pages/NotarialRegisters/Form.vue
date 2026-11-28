<script setup lang="ts">
import { computed } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Plus, Save, Trash2 } from '@lucide/vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import PageHeader from '@/Components/DesignSystem/PageHeader.vue';

const props=defineProps<{kind:string;title:string;record:any|null;numberPreview:string}>();
const waris=props.kind==='keterangan_hak_waris';
const otherWork=props.kind==='pekerjaan_lainnya';
const base=`/dashboard/jobs/registers/${props.kind}`;
const f=useForm({
    letter_number:props.record?.letter_number || '',letter_date:props.record?.letter_date || '',registration_date:props.record?.registration_date || '',letter_nature:props.record?.letter_nature || '',
    appearing_parties:props.record?.appearing_parties?.length ? [...props.record.appearing_parties] as string[] : [''],
    record_date:props.record?.record_date || '',decedent_names:props.record?.decedent_names?.length ? [...props.record.decedent_names] as string[] : [''],
    death_place:props.record?.death_place || '',death_date:props.record?.death_date || '',death_certificate_date:props.record?.death_certificate_date || '',death_certificate_number:props.record?.death_certificate_number || '',
    has_will:props.record?.has_will === true,
    work_type:props.record?.work_type || '',applicant_name:props.record?.applicant_name || '',notes:props.record?.notes || '',
});
const partyField=computed(()=>waris?'decedent_names':'appearing_parties');
const partyLabel=waris?'Nama Pewaris':'Nama Penghadap';
const error=(field:string)=>(f.errors as Record<string,string>)[field];
const save=()=>props.record ? f.put(`${base}/${props.record.id}`,{preserveScroll:true}) : f.post(base,{preserveScroll:true});
</script>

<template>
    <Head :title="`${record ? 'Edit' : 'Tambah'} ${title}`"/>
    <AppLayout><main class="mx-auto max-w-4xl space-y-6 p-2 sm:p-4">
        <PageHeader :title="`${record ? 'Edit' : 'Tambah'} ${title}`" section="Registrasi Surat Notaris" :description="otherWork ? 'Lengkapi data pekerjaan. Kolom bertanda * wajib diisi.' : 'Lengkapi data surat. Kolom bertanda * wajib diisi.'"/>
        <Link :href="base" class="inline-flex min-h-11 items-center text-sm font-bold text-[#806329]">← Kembali ke daftar {{title}}</Link>
        <form @submit.prevent="save" class="space-y-6 rounded-3xl border border-[#e9decd] bg-white p-5 shadow-sm sm:p-7">
            <h2 class="text-xl font-black">Informasi {{title}}</h2>
            <div>
                <label for="register-tracking-code" class="register-label">{{otherWork ? 'Nomor Surat (otomatis)' : 'Nomor Berkas (otomatis)'}}</label>
                <input id="register-tracking-code" :value="record?.tracking_code || numberPreview" readonly aria-describedby="register-number-hint" class="register-input bg-stone-50 font-semibold"/>
                <p id="register-number-hint" class="mt-2 text-xs leading-5 text-stone-500">{{record ? 'Nomor tetap dan tidak berubah saat data diedit.' : 'Nomor final dibuat otomatis saat disimpan. Urutan dapat berubah jika ada surat lain yang lebih dahulu disimpan.'}}</p>
            </div>
            <div v-if="!waris && !otherWork" class="grid gap-5 sm:grid-cols-2">
                <label class="register-label">Tanggal Surat *<input v-model="f.letter_date" required type="date" class="register-input"/><span v-if="error('letter_date')" class="register-error">{{error('letter_date')}}</span></label>
                <label class="register-label">{{kind==='legalisasi'?'Tanggal Legalisasi':'Tanggal Didaftarkan'}} *<input v-model="f.registration_date" required type="date" :min="f.letter_date || undefined" class="register-input"/><span v-if="error('registration_date')" class="register-error">{{error('registration_date')}}</span></label>
            </div>
            <label v-if="!waris && !otherWork" class="register-label">Sifat Surat *<textarea v-model="f.letter_nature" required rows="6" maxlength="10000" placeholder="Tuliskan sifat dan uraian surat secara lengkap" class="register-input resize-y leading-7"></textarea><span class="mt-1 block text-xs font-normal text-stone-500">Maksimal 10.000 karakter.</span><span v-if="error('letter_nature')" class="register-error">{{error('letter_nature')}}</span></label>
            <label v-if="waris || otherWork" class="register-label">Tanggal *<input v-model="f.record_date" required type="date" class="register-input"/><span v-if="error('record_date')" class="register-error">{{error('record_date')}}</span></label>
            <template v-if="otherWork">
                <label class="register-label">Jenis Pekerjaan *<input v-model="f.work_type" required maxlength="255" placeholder="Masukkan jenis pekerjaan" class="register-input"/><span v-if="error('work_type')" class="register-error">{{error('work_type')}}</span></label>
                <label class="register-label">Nama Pemohon *<input v-model="f.applicant_name" required maxlength="191" placeholder="Masukkan nama pemohon" class="register-input"/><span v-if="error('applicant_name')" class="register-error">{{error('applicant_name')}}</span></label>
                <label class="register-label">Catatan<textarea v-model="f.notes" rows="5" maxlength="10000" placeholder="Tambahkan catatan pekerjaan jika diperlukan" class="register-input resize-y leading-7"></textarea><span v-if="error('notes')" class="register-error">{{error('notes')}}</span></label>
            </template>
            <label v-if="!otherWork" class="register-label">{{waris?'No Surat Keterangan Ahli Waris':`Nomor Surat ${title}`}} *<input v-model="f.letter_number" required maxlength="191" type="text" class="register-input"/><span v-if="error('letter_number')" class="register-error">{{error('letter_number')}}</span></label>
            <section v-if="!otherWork" class="space-y-4 rounded-2xl border border-[#e9decd] bg-[#faf5ec] p-4 sm:p-5">
                <div class="flex flex-wrap items-center justify-between gap-3"><h3 class="font-black">{{waris?'Nama Pewaris':'Penghadap'}} *</h3><button type="button" :disabled="f[partyField].length>=50 || f.processing" @click="f[partyField].push('')" class="inline-flex min-h-11 items-center gap-2 rounded-xl border border-[#c8ad7f] bg-white px-3 text-sm font-bold text-[#806329] disabled:opacity-50"><Plus class="h-4 w-4"/>Tambah {{waris?'Pewaris':'Penghadap'}}</button></div>
                <div v-for="(_,index) in f[partyField]" :key="index" class="flex items-start gap-2"><label class="register-label min-w-0 flex-1">{{partyLabel}} {{index+1}}<input v-model="f[partyField][index]" required maxlength="191" class="register-input"/><span v-if="error(`${partyField}.${index}`)" class="register-error">{{error(`${partyField}.${index}`)}}</span></label><button type="button" :aria-label="`Hapus ${partyLabel} ${index+1}`" :disabled="f[partyField].length<=1 || f.processing" @click="f[partyField].splice(index,1)" class="mt-7 grid h-11 w-11 shrink-0 place-items-center rounded-xl border border-rose-200 bg-white text-rose-700 disabled:opacity-30"><Trash2 class="h-4 w-4"/></button></div>
                <p v-if="error(partyField)" class="register-error">{{error(partyField)}}</p>
            </section>
            <template v-if="waris">
                <h3 class="border-t border-[#e9decd] pt-6 text-lg font-black">Data Kematian</h3>
                <div class="grid gap-5 sm:grid-cols-2">
                    <label class="register-label">Tempat Kematian *<input v-model="f.death_place" required maxlength="255" class="register-input"/><span v-if="error('death_place')" class="register-error">{{error('death_place')}}</span></label>
                    <label class="register-label">Tanggal Kematian *<input v-model="f.death_date" required type="date" :max="f.record_date || undefined" class="register-input"/><span v-if="error('death_date')" class="register-error">{{error('death_date')}}</span></label>
                    <label class="register-label">Tanggal Akta Kematian *<input v-model="f.death_certificate_date" required type="date" :min="f.death_date || undefined" class="register-input"/><span v-if="error('death_certificate_date')" class="register-error">{{error('death_certificate_date')}}</span></label>
                    <label class="register-label">Nomor Akta Kematian *<input v-model="f.death_certificate_number" required maxlength="191" class="register-input"/><span v-if="error('death_certificate_number')" class="register-error">{{error('death_certificate_number')}}</span></label>
                </div>
                <div>
                    <p id="will-label" class="register-label">Apakah Ada Wasiat? *</p>
                    <div class="mt-3 inline-flex items-center gap-3 rounded-2xl border border-[#dfd4c0] bg-[#faf5ec] px-4 py-2">
                        <span class="text-sm" :class="!f.has_will ? 'font-bold text-[#806329]' : 'text-stone-500'">Tidak</span>
                        <button type="button" role="switch" aria-labelledby="will-label" :aria-checked="f.has_will" :aria-describedby="error('has_will') ? 'will-error' : undefined" :disabled="f.processing" @click="f.has_will = !f.has_will" class="inline-flex h-11 w-14 items-center justify-center rounded-lg focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#806329] disabled:opacity-50">
                            <span class="flex h-7 w-12 items-center rounded-full p-1 transition-colors motion-reduce:transition-none" :class="f.has_will ? 'bg-[#806329]' : 'bg-stone-400'">
                                <span class="h-5 w-5 rounded-full bg-white shadow-sm transition-transform motion-reduce:transition-none" :class="f.has_will ? 'translate-x-5' : 'translate-x-0'"/>
                            </span>
                        </button>
                        <span class="text-sm" :class="f.has_will ? 'font-bold text-[#806329]' : 'text-stone-500'">Ya</span>
                    </div>
                    <p v-if="error('has_will')" id="will-error" class="register-error">{{error('has_will')}}</p>
                </div>
            </template>
            <footer class="flex flex-wrap justify-end gap-3 border-t border-[#e9decd] pt-5"><Link :href="base" class="inline-flex min-h-11 items-center rounded-xl border px-4 text-sm font-bold text-stone-600">Batal</Link><button type="submit" :disabled="f.processing" class="save-action inline-flex min-h-11 items-center gap-2 rounded-xl bg-emerald-700 px-5 text-sm font-bold text-white disabled:opacity-50"><Save class="h-4 w-4"/>{{f.processing?'Menyimpan...':'Simpan '+title}}</button></footer>
        </form>
    </main></AppLayout>
</template>

<style scoped>
.register-label { display:block; font-size:.875rem; font-weight:700; color:#292c2d; }
.register-input { display:block; width:100%; min-height:44px; margin-top:8px; border:1px solid #dfd4c0; border-radius:12px; padding:10px 12px; background:white; font-weight:400; font-size:.875rem; }
.register-input:focus { outline:2px solid #c8ad7f; outline-offset:2px; }
.register-error { display:block; margin-top:6px; font-size:.75rem; font-weight:600; color:#9f1239; }
</style>
