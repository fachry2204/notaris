<script setup lang="ts">
import { computed, nextTick, ref } from "vue";
import { Head, router, useForm } from "@inertiajs/vue3";
import { ClipboardCheck, Paperclip, Pencil, Plus, Printer, Search, Trash2, UploadCloud, X } from "@lucide/vue";
import AppLayout from "@/Layouts/AppLayout.vue";
import PageHeader from "@/Components/DesignSystem/PageHeader.vue";

type Item = { id: number; name: string; file_name: string | null };
type Receipt = { id: number; receipt_number: string; receipt_date: string; submitter: string; receiver: string; description: string | null; created_by: string | null; items: Item[] };
type Row = { id: number | null; name: string; file: File | null; file_name: string | null; remove_file: boolean };
const p = defineProps<{ receipts: Receipt[]; search: string }>();

const q = ref(p.search || "");
let timer: ReturnType<typeof setTimeout> | undefined;
const onSearch = () => {
    clearTimeout(timer);
    timer = setTimeout(() => router.get("/dashboard/tanda-terima", q.value ? { q: q.value } : {}, { preserveState: true, replace: true }), 300);
};

const date = (value: string) => value ? new Date(`${value.slice(0, 10)}T00:00:00`).toLocaleDateString("id-ID", { day: "2-digit", month: "short", year: "numeric" }) : "—";
const today = () => new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10);
const fileUrl = (receipt: Receipt, item: Item) => `/dashboard/tanda-terima/${receipt.id}/dokumen/${item.id}`;
const printUrl = (receipt: Receipt) => `/print/tanda-terima-manual/${receipt.id}`;
const emptyRow = (): Row => ({ id: null, name: "", file: null, file_name: null, remove_file: false });

const dialog = ref<HTMLDialogElement>();
const editing = ref<Receipt | null>(null);
const form = useForm<{ receipt_date: string; submitter: string; receiver: string; description: string; items: Row[] }>({ receipt_date: "", submitter: "", receiver: "", description: "", items: [] });
const openForm = async (receipt: Receipt | null) => {
    editing.value = receipt;
    form.clearErrors();
    form.receipt_date = receipt?.receipt_date?.slice(0, 10) || today();
    form.submitter = receipt?.submitter || "";
    form.receiver = receipt?.receiver || "";
    form.description = receipt?.description || "";
    form.items = receipt?.items.length
        ? receipt.items.map((item) => ({ id: item.id, name: item.name, file: null, file_name: item.file_name, remove_file: false }))
        : [emptyRow()];
    await nextTick();
    dialog.value?.showModal();
};
const addRow = async () => {
    form.items.push(emptyRow());
    await nextTick();
    document.querySelector<HTMLInputElement>(`#receipt-item-${form.items.length - 1}`)?.focus();
};
const removeRow = (index: number) => { if (form.items.length > 1) form.items.splice(index, 1); };
const pickFile = (row: Row, event: Event) => {
    row.file = (event.target as HTMLInputElement).files?.[0] || null;
    if (row.file) row.remove_file = false;
};
const clearFile = (row: Row) => { row.file = null; if (row.file_name) row.remove_file = true; };
const currentFile = (row: Row) => row.file?.name || (!row.remove_file ? row.file_name : null);
const save = () => {
    const url = editing.value ? `/dashboard/tanda-terima/${editing.value.id}` : "/dashboard/tanda-terima";
    form.transform((data) => ({ ...data, items: data.items.map((row) => ({ id: row.id ?? "", name: row.name, file: row.file ?? "", remove_file: row.remove_file ? 1 : 0 })) }))
        .post(url, { forceFormData: true, preserveScroll: true, onSuccess: () => dialog.value?.close() });
};
const remove = (receipt: Receipt) => {
    if (!confirm(`Hapus tanda terima ${receipt.receipt_number}? Data dan lampirannya dipindahkan ke Trash selama 30 hari.`)) return;
    router.delete(`/dashboard/tanda-terima/${receipt.id}`, { preserveScroll: true });
};
const rowError = (index: number) => form.errors[`items.${index}.name` as keyof typeof form.errors] || form.errors[`items.${index}.file` as keyof typeof form.errors];
const errorList = computed(() => [...new Set(Object.values(form.errors))]);
</script>

<template>
    <Head title="Tanda Terima" />
    <AppLayout>
        <main class="mx-auto max-w-6xl space-y-6 p-4">
            <PageHeader title="Tanda Terima" section="Operasional / Tanda Terima" description="Catatan serah terima dokumen yang diisi manual, terpisah dari Data Berkas.">
                <template #icon><ClipboardCheck class="h-5 w-5" /></template>
                <template #actions>
                    <button type="button" class="inline-flex min-h-11 items-center gap-2 rounded-xl bg-[#C99A3D] px-4 text-sm font-black text-white hover:brightness-105" @click="openForm(null)">
                        <Plus class="h-4 w-4" aria-hidden="true" />Buat Tanda Terima
                    </button>
                </template>
            </PageHeader>

            <section class="rounded-3xl border border-[#e9decd] bg-[#fffdf8] p-4 shadow-sm sm:p-5">
                <label class="relative block">
                    <span class="sr-only">Cari tanda terima</span>
                    <Search class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-stone-400" aria-hidden="true" />
                    <input v-model="q" type="search" placeholder="Cari nomor, penyerah, penerima, atau nama dokumen…" class="h-11 w-full rounded-xl border border-[#e0d5c1] bg-white pl-10 pr-3 text-sm" @input="onSearch" />
                </label>

                <p v-if="!receipts.length" class="mt-6 rounded-2xl border border-dashed border-[#e0d5c1] p-8 text-center text-sm text-stone-500">
                    {{ search ? `Tidak ada tanda terima yang cocok dengan "${search}".` : "Belum ada tanda terima." }}
                    <template v-if="!search"> Klik <b>Buat Tanda Terima</b> untuk membuat yang pertama.</template>
                </p>

                <!-- Desktop: tabel -->
                <table v-if="receipts.length" class="data-grid mt-4 hidden w-full border-collapse text-sm md:table">
                    <thead>
                        <tr class="bg-[#f3ece0] text-left text-[11px] font-black uppercase tracking-wider text-[#806329]">
                            <th class="rounded-l-xl px-3 py-3">Nomor / Tanggal</th><th class="px-3 py-3">Yang Menyerahkan</th><th class="px-3 py-3">Yang Menerima</th><th class="px-3 py-3">Dokumen</th><th class="rounded-r-xl px-3 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="receipt in receipts" :key="receipt.id" class="border-b border-[#f1ebe0] align-top">
                            <td class="whitespace-nowrap px-3 py-3.5"><p class="font-bold text-stone-900">{{ receipt.receipt_number }}</p><p class="text-xs text-stone-500">{{ date(receipt.receipt_date) }}</p></td>
                            <td class="px-3 py-3.5 text-stone-800">{{ receipt.submitter }}</td>
                            <td class="px-3 py-3.5 text-stone-800">{{ receipt.receiver }}</td>
                            <td class="px-3 py-3.5">
                                <p class="font-bold text-stone-900">{{ receipt.items.length }} dokumen</p>
                                <ul class="mt-1 space-y-0.5 text-xs text-stone-600">
                                    <li v-for="item in receipt.items" :key="item.id" class="break-words">
                                        • {{ item.name }}
                                        <a v-if="item.file_name" :href="fileUrl(receipt, item)" target="_blank" rel="noopener" class="ml-1 inline-flex items-center gap-0.5 font-bold text-[#0f5132] underline"><Paperclip class="h-3 w-3" aria-hidden="true" />lihat</a>
                                    </li>
                                </ul>
                                <p v-if="receipt.description" class="mt-1 text-xs italic text-stone-500">{{ receipt.description }}</p>
                            </td>
                            <td class="whitespace-nowrap px-3 py-3.5 text-right">
                                <a :href="printUrl(receipt)" target="_blank" rel="noopener" class="inline-flex min-h-10 items-center gap-1.5 rounded-xl bg-[#C99A3D] px-3 text-sm font-black text-white hover:brightness-105"><Printer class="h-4 w-4" aria-hidden="true" />Cetak</a>
                                <button type="button" :aria-label="`Edit ${receipt.receipt_number}`" class="ml-1.5 inline-grid h-10 w-10 place-items-center rounded-xl border border-[#e0d5c1] bg-white text-stone-700" @click="openForm(receipt)"><Pencil class="h-4 w-4" /></button>
                                <button type="button" :aria-label="`Hapus ${receipt.receipt_number}`" class="ml-1.5 inline-grid h-10 w-10 place-items-center rounded-xl border border-[#e0d5c1] bg-white text-rose-600" @click="remove(receipt)"><Trash2 class="h-4 w-4" /></button>
                            </td>
                        </tr>
                    </tbody>
                </table>

                <!-- Mobile: kartu -->
                <ul v-if="receipts.length" class="mt-4 space-y-3 md:hidden">
                    <li v-for="receipt in receipts" :key="receipt.id" class="rounded-2xl border border-[#efe6d6] bg-white p-3.5">
                        <div class="flex items-start justify-between gap-2">
                            <div><p class="font-bold text-stone-900">{{ receipt.receipt_number }}</p><p class="text-xs text-stone-500">{{ date(receipt.receipt_date) }}</p></div>
                            <span class="shrink-0 rounded-full bg-[#FBF1D9] px-2.5 py-1 text-[11px] font-bold text-[#806329]">{{ receipt.items.length }} dokumen</span>
                        </div>
                        <p class="mt-2 text-xs text-stone-600">Diserahkan: <b class="text-stone-900">{{ receipt.submitter }}</b></p>
                        <p class="text-xs text-stone-600">Diterima: <b class="text-stone-900">{{ receipt.receiver }}</b></p>
                        <ul class="mt-2 space-y-0.5 text-xs text-stone-600">
                            <li v-for="item in receipt.items" :key="item.id" class="break-words">
                                • {{ item.name }}
                                <a v-if="item.file_name" :href="fileUrl(receipt, item)" target="_blank" rel="noopener" class="ml-1 font-bold text-[#0f5132] underline">lihat</a>
                            </li>
                        </ul>
                        <div class="mt-3 flex gap-2">
                            <a :href="printUrl(receipt)" target="_blank" rel="noopener" class="inline-flex min-h-11 flex-1 items-center justify-center gap-1.5 rounded-xl bg-[#C99A3D] text-sm font-black text-white"><Printer class="h-4 w-4" aria-hidden="true" />Cetak</a>
                            <button type="button" :aria-label="`Edit ${receipt.receipt_number}`" class="grid h-11 w-11 place-items-center rounded-xl border border-[#e0d5c1] bg-white" @click="openForm(receipt)"><Pencil class="h-4 w-4" /></button>
                            <button type="button" :aria-label="`Hapus ${receipt.receipt_number}`" class="grid h-11 w-11 place-items-center rounded-xl border border-[#e0d5c1] bg-white text-rose-600" @click="remove(receipt)"><Trash2 class="h-4 w-4" /></button>
                        </div>
                    </li>
                </ul>
                <p v-if="receipts.length" class="mt-3 text-xs text-stone-500">Menampilkan {{ receipts.length }} tanda terima</p>
            </section>
        </main>

        <dialog ref="dialog" aria-labelledby="receipt-title" class="m-auto max-h-[92dvh] w-[calc(100%-2rem)] max-w-3xl overflow-y-auto rounded-2xl border border-[#c8ad7f] bg-[#fffcf6] p-0 text-stone-800 shadow-2xl backdrop:bg-black/50">
            <form class="p-5 sm:p-6" @submit.prevent="save">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h2 id="receipt-title" class="font-serif text-xl font-bold text-stone-900">{{ editing ? `Edit ${editing.receipt_number}` : "Buat Tanda Terima" }}</h2>
                        <p class="mt-1 text-sm text-stone-500">{{ editing ? "Ubah isi tanda terima. Nomor tidak berubah." : "Nomor dibuat otomatis saat disimpan." }}</p>
                    </div>
                    <button type="button" aria-label="Tutup" class="grid h-10 w-10 shrink-0 place-items-center rounded-xl border bg-white" @click="dialog?.close()"><X class="h-4 w-4" /></button>
                </div>

                <div v-if="errorList.length" role="alert" class="mt-4 rounded-xl border border-rose-200 bg-rose-50 p-3 text-sm font-semibold text-rose-700">
                    <p v-for="message in errorList" :key="message">{{ message }}</p>
                </div>

                <div class="mt-4 grid gap-3 sm:grid-cols-3">
                    <label class="block text-sm font-bold text-stone-700">Tanggal <span class="text-rose-600">*</span>
                        <input v-model="form.receipt_date" type="date" required class="mt-1.5 h-11 w-full rounded-xl border border-[#d9c9aa] bg-white px-3 text-sm font-normal" />
                    </label>
                    <label class="block text-sm font-bold text-stone-700">Yang menyerahkan <span class="text-rose-600">*</span>
                        <input v-model="form.submitter" required maxlength="191" class="mt-1.5 h-11 w-full rounded-xl border border-[#d9c9aa] bg-white px-3 text-sm font-normal" placeholder="Nama penyerah" />
                    </label>
                    <label class="block text-sm font-bold text-stone-700">Yang menerima <span class="text-rose-600">*</span>
                        <input v-model="form.receiver" required maxlength="191" class="mt-1.5 h-11 w-full rounded-xl border border-[#d9c9aa] bg-white px-3 text-sm font-normal" placeholder="Nama penerima" />
                    </label>
                </div>
                <label class="mt-4 block text-sm font-bold text-stone-700">Keterangan
                    <input v-model="form.description" maxlength="1000" class="mt-1.5 h-11 w-full rounded-xl border border-[#d9c9aa] bg-white px-3 text-sm font-normal" placeholder="Opsional" />
                </label>

                <fieldset class="mt-4">
                    <legend class="text-sm font-bold text-stone-700">Daftar Dokumen <span class="text-rose-600">*</span></legend>
                    <div class="mt-1.5 space-y-2.5 rounded-2xl border border-[#e9decd] bg-[#fffdf8] p-3">
                        <div v-for="(row, index) in form.items" :key="index">
                            <div class="flex flex-wrap items-center gap-2 sm:flex-nowrap">
                                <span class="w-6 shrink-0 text-center text-sm font-black text-[#806329]">{{ index + 1 }}</span>
                                <label class="min-w-0 flex-1">
                                    <span class="sr-only">Nama dokumen {{ index + 1 }}</span>
                                    <input :id="`receipt-item-${index}`" v-model="row.name" required maxlength="191" class="h-11 w-full rounded-xl border border-[#d9c9aa] bg-white px-3 text-sm" placeholder="Nama dokumen…" />
                                </label>
                                <button type="button" :aria-label="`Hapus baris ${index + 1}`" :disabled="form.items.length === 1" class="grid h-11 w-11 shrink-0 place-items-center rounded-xl border border-[#e0d5c1] bg-white text-rose-600 disabled:opacity-30 sm:order-last" @click="removeRow(index)"><X class="h-4 w-4" /></button>
                                <span v-if="currentFile(row)" class="ml-8 inline-flex min-h-11 max-w-full items-center gap-1.5 rounded-xl bg-emerald-50 px-3 text-xs font-bold text-emerald-800 sm:ml-0 sm:max-w-[14rem]">
                                    <Paperclip class="h-3.5 w-3.5 shrink-0" aria-hidden="true" /><span class="truncate">{{ currentFile(row) }}</span>
                                    <button type="button" :aria-label="`Lepas lampiran baris ${index + 1}`" class="shrink-0 rounded p-0.5 hover:bg-emerald-100" @click="clearFile(row)"><X class="h-3.5 w-3.5" /></button>
                                </span>
                                <label v-else class="ml-8 inline-flex min-h-11 shrink-0 cursor-pointer items-center gap-1.5 rounded-xl border border-dashed border-[#d9c9aa] bg-white px-3 text-xs font-bold text-[#806329] hover:border-[#C99A3D] sm:ml-0">
                                    <input type="file" class="sr-only" accept=".pdf,.jpg,.jpeg,.png,.webp" @change="pickFile(row, $event)" />
                                    <UploadCloud class="h-4 w-4" aria-hidden="true" />Lampirkan file (opsional)
                                </label>
                            </div>
                            <p v-if="rowError(index)" class="ml-8 mt-1 text-xs font-semibold text-rose-600">{{ rowError(index) }}</p>
                        </div>
                        <button type="button" class="inline-flex min-h-10 items-center gap-1.5 rounded-xl border border-[#d6d3d1] bg-white px-3 text-sm font-bold text-stone-700" @click="addRow"><Plus class="h-4 w-4" aria-hidden="true" />Tambah Dokumen</button>
                        <p class="text-xs text-stone-500">Lampiran: PDF atau gambar, maksimal 100 MB per file.</p>
                    </div>
                </fieldset>

                <div class="mt-5 flex justify-end gap-2.5">
                    <button type="button" class="min-h-11 rounded-xl border border-stone-300 bg-white px-4 text-sm font-bold" @click="dialog?.close()">Batal</button>
                    <button type="submit" :disabled="form.processing" class="min-h-11 rounded-xl bg-[#C99A3D] px-5 text-sm font-black text-white disabled:opacity-60">{{ form.processing ? "Menyimpan…" : "Simpan Tanda Terima" }}</button>
                </div>
            </form>
        </dialog>
    </AppLayout>
</template>
