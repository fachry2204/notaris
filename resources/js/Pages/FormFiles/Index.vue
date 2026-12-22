<script setup lang="ts">
import { computed, nextTick, ref } from "vue";
import { Head, router, useForm } from "@inertiajs/vue3";
import { Download, FileText, Pencil, Plus, Search, Trash2, UploadCloud, X } from "@lucide/vue";
import AppLayout from "@/Layouts/AppLayout.vue";
import PageHeader from "@/Components/DesignSystem/PageHeader.vue";

type FormFile = { id: number; name: string; description: string | null; file_name: string; file_size: number; uploaded_by: string | null; created_at: string };
const p = defineProps<{ files: FormFile[]; search: string; canManage: boolean }>();

const q = ref(p.search || "");
let timer: ReturnType<typeof setTimeout> | undefined;
const onSearch = () => {
    clearTimeout(timer);
    timer = setTimeout(() => router.get("/dashboard/formulir", q.value ? { q: q.value } : {}, { preserveState: true, replace: true }), 300);
};

const size = (bytes: number) => bytes >= 1048576 ? `${(bytes / 1048576).toLocaleString("id-ID", { maximumFractionDigits: 1 })} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`;
const date = (value: string) => value ? new Date(value.replace(" ", "T")).toLocaleDateString("id-ID", { day: "2-digit", month: "short", year: "numeric" }) : "—";
const ext = (name: string) => (name.split(".").pop() || "").toUpperCase().slice(0, 4);
const extColor = (name: string) => {
    const e = ext(name);
    if (e === "PDF") return "bg-[#b42318]";
    if (e.startsWith("DOC")) return "bg-[#1d4ed8]";
    if (e.startsWith("XLS")) return "bg-[#15803d]";
    return "bg-[#806329]";
};

const dialog = ref<HTMLDialogElement>();
const editing = ref<FormFile | null>(null);
const fileInput = ref<HTMLInputElement>();
const form = useForm<{ name: string; description: string; file: File | null }>({ name: "", description: "", file: null });
const openForm = async (item: FormFile | null) => {
    editing.value = item;
    form.reset();
    form.clearErrors();
    form.name = item?.name || "";
    form.description = item?.description || "";
    if (fileInput.value) fileInput.value.value = "";
    await nextTick();
    dialog.value?.showModal();
};
const pickFile = (event: Event) => { form.file = (event.target as HTMLInputElement).files?.[0] || null; };
const dropFile = (event: DragEvent) => { const file = event.dataTransfer?.files?.[0]; if (file) form.file = file; };
const save = () => {
    const url = editing.value ? `/dashboard/formulir/${editing.value.id}` : "/dashboard/formulir";
    form.post(url, { forceFormData: true, preserveScroll: true, onSuccess: () => dialog.value?.close() });
};
const remove = (item: FormFile) => {
    if (!confirm(`Hapus formulir "${item.name}"? File akan dipindahkan ke Trash selama 30 hari.`)) return;
    router.delete(`/dashboard/formulir/${item.id}`, { preserveScroll: true });
};
const errorList = computed(() => Object.values(form.errors));
</script>

<template>
    <Head title="Berkas Formulir" />
    <AppLayout>
        <main class="mx-auto max-w-6xl space-y-6 p-4">
            <PageHeader title="Berkas Formulir" section="Operasional / Berkas Formulir" description="Kumpulan formulir kantor yang bisa diunduh dan dipakai ulang.">
                <template #icon><FileText class="h-5 w-5" /></template>
                <template v-if="canManage" #actions>
                    <button type="button" class="inline-flex min-h-11 items-center gap-2 rounded-xl bg-[#C99A3D] px-4 text-sm font-black text-white hover:brightness-105" @click="openForm(null)">
                        <Plus class="h-4 w-4" aria-hidden="true" />Tambah Formulir
                    </button>
                </template>
            </PageHeader>

            <section class="rounded-3xl border border-[#e9decd] bg-[#fffdf8] p-4 shadow-sm sm:p-5">
                <label class="relative block">
                    <span class="sr-only">Cari formulir</span>
                    <Search class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-stone-400" aria-hidden="true" />
                    <input v-model="q" type="search" placeholder="Cari nama formulir…" class="h-11 w-full rounded-xl border border-[#e0d5c1] bg-white pl-10 pr-3 text-sm" @input="onSearch" />
                </label>

                <p v-if="!files.length" class="mt-6 rounded-2xl border border-dashed border-[#e0d5c1] p-8 text-center text-sm text-stone-500">
                    {{ search ? `Tidak ada formulir yang cocok dengan "${search}".` : "Belum ada formulir." }}
                    <template v-if="!search && canManage"> Klik <b>Tambah Formulir</b> untuk mengunggah yang pertama.</template>
                </p>

                <!-- Desktop: tabel -->
                <table v-if="files.length" class="data-grid mt-4 hidden w-full border-collapse text-sm md:table">
                    <thead>
                        <tr class="bg-[#f3ece0] text-left text-[11px] font-black uppercase tracking-wider text-[#806329]">
                            <th class="rounded-l-xl px-3 py-3">Nama Formulir</th><th class="px-3 py-3">Ukuran</th><th class="px-3 py-3">Diunggah</th><th class="rounded-r-xl px-3 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="item in files" :key="item.id" class="border-b border-[#f1ebe0]">
                            <td class="px-3 py-3.5">
                                <div class="flex items-center gap-3">
                                    <span class="grid h-10 w-11 shrink-0 place-items-center rounded-lg text-[10px] font-black text-white" :class="extColor(item.file_name)">{{ ext(item.file_name) || "FILE" }}</span>
                                    <div class="min-w-0"><p class="font-bold text-stone-900">{{ item.name }}</p><p class="text-xs text-stone-500">{{ item.description || item.file_name }}</p></div>
                                </div>
                            </td>
                            <td class="whitespace-nowrap px-3 py-3.5 text-stone-700">{{ size(item.file_size) }}</td>
                            <td class="whitespace-nowrap px-3 py-3.5 text-xs text-stone-500">{{ date(item.created_at) }}<template v-if="item.uploaded_by"> · {{ item.uploaded_by }}</template></td>
                            <td class="whitespace-nowrap px-3 py-3.5 text-right">
                                <a :href="`/dashboard/formulir/${item.id}/download`" class="inline-flex min-h-10 items-center gap-1.5 rounded-xl bg-[#0f5132] px-3 text-sm font-black text-white hover:bg-[#0b3f27]"><Download class="h-4 w-4" aria-hidden="true" />Unduh</a>
                                <template v-if="canManage">
                                    <button type="button" :aria-label="`Edit ${item.name}`" class="ml-1.5 inline-grid h-10 w-10 place-items-center rounded-xl border border-[#e0d5c1] bg-white text-stone-700" @click="openForm(item)"><Pencil class="h-4 w-4" /></button>
                                    <button type="button" :aria-label="`Hapus ${item.name}`" class="ml-1.5 inline-grid h-10 w-10 place-items-center rounded-xl border border-[#e0d5c1] bg-white text-rose-600" @click="remove(item)"><Trash2 class="h-4 w-4" /></button>
                                </template>
                            </td>
                        </tr>
                    </tbody>
                </table>

                <!-- Mobile: kartu -->
                <ul v-if="files.length" class="mt-4 space-y-3 md:hidden">
                    <li v-for="item in files" :key="item.id" class="rounded-2xl border border-[#efe6d6] bg-white p-3.5">
                        <div class="flex items-start gap-3">
                            <span class="grid h-10 w-11 shrink-0 place-items-center rounded-lg text-[10px] font-black text-white" :class="extColor(item.file_name)">{{ ext(item.file_name) || "FILE" }}</span>
                            <div class="min-w-0 flex-1">
                                <p class="break-words font-bold text-stone-900">{{ item.name }}</p>
                                <p v-if="item.description" class="break-words text-xs text-stone-500">{{ item.description }}</p>
                                <p class="mt-1 text-[11px] text-stone-400">{{ size(item.file_size) }} · {{ date(item.created_at) }}<template v-if="item.uploaded_by"> · {{ item.uploaded_by }}</template></p>
                            </div>
                        </div>
                        <div class="mt-3 flex gap-2">
                            <a :href="`/dashboard/formulir/${item.id}/download`" class="inline-flex min-h-11 flex-1 items-center justify-center gap-1.5 rounded-xl bg-[#0f5132] text-sm font-black text-white"><Download class="h-4 w-4" aria-hidden="true" />Unduh</a>
                            <template v-if="canManage">
                                <button type="button" :aria-label="`Edit ${item.name}`" class="grid h-11 w-11 place-items-center rounded-xl border border-[#e0d5c1] bg-white" @click="openForm(item)"><Pencil class="h-4 w-4" /></button>
                                <button type="button" :aria-label="`Hapus ${item.name}`" class="grid h-11 w-11 place-items-center rounded-xl border border-[#e0d5c1] bg-white text-rose-600" @click="remove(item)"><Trash2 class="h-4 w-4" /></button>
                            </template>
                        </div>
                    </li>
                </ul>
                <p v-if="files.length" class="mt-3 text-xs text-stone-500">Menampilkan {{ files.length }} formulir</p>
            </section>
        </main>

        <dialog ref="dialog" aria-labelledby="form-file-title" class="m-auto max-h-[90dvh] w-[calc(100%-2rem)] max-w-lg overflow-y-auto rounded-2xl border border-[#c8ad7f] bg-[#fffcf6] p-0 text-stone-800 shadow-2xl backdrop:bg-black/50">
            <form class="p-5 sm:p-6" @submit.prevent="save">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h2 id="form-file-title" class="font-serif text-xl font-bold text-stone-900">{{ editing ? "Edit Formulir" : "Tambah Formulir" }}</h2>
                        <p class="mt-1 text-sm text-stone-500">{{ editing ? "Ubah nama, keterangan, atau ganti file formulir." : "Unggah file formulir agar bisa diunduh oleh tim." }}</p>
                    </div>
                    <button type="button" aria-label="Tutup" class="grid h-10 w-10 shrink-0 place-items-center rounded-xl border bg-white" @click="dialog?.close()"><X class="h-4 w-4" /></button>
                </div>

                <div v-if="errorList.length" role="alert" class="mt-4 rounded-xl border border-rose-200 bg-rose-50 p-3 text-sm font-semibold text-rose-700">
                    <p v-for="message in errorList" :key="message">{{ message }}</p>
                </div>

                <label class="mt-4 block text-sm font-bold text-stone-700">Nama Formulir <span class="text-rose-600">*</span>
                    <input v-model="form.name" required maxlength="191" class="mt-1.5 h-11 w-full rounded-xl border border-[#d9c9aa] bg-white px-3 text-sm font-normal" placeholder="Contoh: Formulir Pendirian PT" />
                </label>
                <label class="mt-4 block text-sm font-bold text-stone-700">Keterangan
                    <textarea v-model="form.description" rows="3" maxlength="1000" class="mt-1.5 w-full rounded-xl border border-[#d9c9aa] bg-white px-3 py-2 text-sm font-normal" placeholder="Opsional"></textarea>
                </label>
                <div class="mt-4 text-sm font-bold text-stone-700">File <span v-if="!editing" class="text-rose-600">*</span></div>
                <label class="mt-1.5 block cursor-pointer rounded-2xl border-2 border-dashed border-[#d9c9aa] bg-white p-4 text-center text-sm hover:border-[#C99A3D]" @dragover.prevent @drop.prevent="dropFile">
                    <input ref="fileInput" type="file" class="sr-only" accept=".pdf,.doc,.docx,.xls,.xlsx,.jpg,.jpeg,.png,.webp" :required="!editing" @change="pickFile" />
                    <UploadCloud class="mx-auto h-6 w-6 text-[#806329]" aria-hidden="true" />
                    <p v-if="form.file" class="mt-1 break-all font-bold text-stone-900">{{ form.file.name }} <span class="font-normal text-stone-500">({{ size(form.file.size) }})</span></p>
                    <p v-else class="mt-1"><b>Pilih file</b> atau tarik ke sini</p>
                    <p v-if="editing && !form.file" class="mt-1 text-xs text-stone-500">File saat ini: {{ editing.file_name }} — kosongkan jika tidak diganti</p>
                    <p class="mt-1 text-xs text-stone-500">PDF, Word, Excel, gambar · maks. 100 MB</p>
                </label>

                <div class="mt-5 flex justify-end gap-2.5">
                    <button type="button" class="min-h-11 rounded-xl border border-stone-300 bg-white px-4 text-sm font-bold" @click="dialog?.close()">Batal</button>
                    <button type="submit" :disabled="form.processing" class="min-h-11 rounded-xl bg-[#C99A3D] px-5 text-sm font-black text-white disabled:opacity-60">{{ form.processing ? "Menyimpan…" : "Simpan Formulir" }}</button>
                </div>
            </form>
        </dialog>
    </AppLayout>
</template>
