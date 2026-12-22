<script setup lang="ts">
import SmartSelect from "@/Components/SmartSelect.vue";
import { Head, useForm, Link, router, usePage } from "@inertiajs/vue3";
import AppLayout from "@/Layouts/AppLayout.vue";
import AttachmentThumbnail from "@/Components/AttachmentThumbnail.vue";
import { computed, nextTick, ref, watch } from "vue";
import {
    ClipboardList,
    FilePlus2,
    Plus,
    Trash2,
    UploadCloud,
    Eye,
    X,
    FileText,
    AlertTriangle,
} from "@lucide/vue";

const page = usePage();
const currentUser = computed(() => (page.props.auth as any)?.user);
const canManageFee = computed(() => {
    const role = currentUser.value?.role;
    return role === "ADMINISTRATOR" || role === "PIMPINAN";
});
const p = defineProps<{
    job: any | null;
    clients: any[];
    staff: any[];
    flowType?: string;
    founders?: any[];
    attachments?: any[];
    employeeTasks?: any[];
    selectedClientId?: string;
    selectedStaffId?: string;
    sourceInvoiceId?: string;
    linkedInvoice?: { id: string; invoiceNumber: string; status: string } | null;
    uploadLimit?: number;
    availableInvoices?: Array<{ id: string; invoiceNumber: string; status: string; amount: number; clientId?: string | null; clientName?: string | null }>;
}>();
const flow = p.job?.jobType || p.flowType || "badan_hukum";
const types: Record<string, string[]> = {
    badan_hukum: [
        "PT / PMA",
        "CV",
        "Koperasi",
        "Yayasan",
        "Perkumpulan",
        "Persekutuan Perdata",
        "Persekutuan Firma",
    ],
    non_badan_hukum: [
        "Akta Sewa Menyewa",
        "Akta Perjanjian Kawin",
        "Akta Pembagian Hak Waris",
        "Akta Pernyataan Waris",
        "Akta Pembagian Harta Bersama / Gono-gini",
        "Akta Kesepakatan Bersama",
        "Surat Persetujuan Dan Kuasa",
        "Akta Pelepasan Hak",
        "Akta Pernyataan Donor Ginjal",
        "Akta Kesepakatan mengakhiri Kawin Sirih",
        "Akta Hibah Uang",
        "Akta Pernyataan Pengangkatan Anak",
        "Akta Kuasa",
        "Akta Pernyataan",
        "Akta Wasiat",
        "Akta PPJB",
        "Perjanjian Kerjasama",
        "Akta Fidusia",
        "SKMHT",
        "Akta Kredit",
        "Akta Perdamaian",
        "Akta Cessie",
        "Akta Subrogasi",
        "Dan Lain-Lain",
    ],
    ppat: [
        "Akta Jual Beli",
        "Hibah",
        "Inbreng",
        "APHT",
        "APHB",
        "ROYA",
        "Balik Nama Waris",
        "Pemecahan Sertifikat",
        "Akta Tukar Menukar",
        "Balik nama Lelang",
        "Pengukuran Tanah",
        "Cek Sertifikat / SKPT",
        "Perpanjangan Sertifikat",
        "Konversi Tanah",
        "Permohonan Hak Baru",
        "Dan Lain-Lain",
    ],
};
const affairs: Record<string, string[]> = {
    badan_hukum: ["Pendirian", "Perubahan", "Pembubaran"],
    non_badan_hukum: ["Pembuatan Baru", "Perubahan", "Legalisasi Saja"],
    ppat: ["Sertifikat Hak Milik", "HGB", "Hak Pakai", "Tanah Girik"],
};
const label = computed(() =>
    flow === "badan_hukum"
        ? "Badan Hukum / Usaha"
        : flow === "non_badan_hukum"
          ? "Non Badan Hukum"
          : "PPAT",
);
const initialPicStaffId = p.job?.staffId || p.selectedStaffId || "";
const initialEmployeeTasks = p.employeeTasks?.length
    ? p.employeeTasks.map((task) => ({
          id: task.id,
          userId: task.userId,
          taskType: task.taskType,
          customTask: task.customTask || "",
          fee: task.fee == null ? null : Number(task.fee),
      }))
    : [];
if (
    initialPicStaffId &&
    !initialEmployeeTasks.some((task) => task.taskType === "PIC")
) {
    initialEmployeeTasks.unshift({
        id: null,
        userId: initialPicStaffId,
        taskType: "PIC",
        customTask: "",
        fee: 0,
    });
}
if (!initialEmployeeTasks.length) {
    initialEmployeeTasks.push({
        id: null,
        userId: "",
        taskType: "",
        customTask: "",
        fee: 0,
    });
}
let founderKey = 0;
const dragFrom = ref<number | null>(null);
const dragReady = ref<number | null>(null);
const f = useForm({
    loadedAt: p.job?.updatedAt || "",
    jobType: flow,
    trackingCode: p.job?.trackingCode || "",
    sourceInvoiceId: p.job ? null : p.sourceInvoiceId || null,
    invoiceAction: p.sourceInvoiceId && !p.job ? "existing" : "none",
    clientId: p.job?.clientId || p.selectedClientId || "",
    staffId: initialPicStaffId,
    jenisPekerjaan: p.job?.type || "",
    pengurusanUntuk: p.job?.pengurusanUntuk || "",
    jenisLainnya: "",
    title: p.job?.title || "",
    type: p.job?.type || "",
    companyName: p.job?.companyName || "",
    status: p.job?.status || "PENDING",
    priority: p.job?.priority || "MEDIUM",
    tanggalMasuk:
        p.job?.createdAt?.slice?.(0, 10) ||
        new Date().toISOString().slice(0, 10),
    deadlineDays: flow === "non_badan_hukum" ? "7" : "14",
    deadline: p.job?.deadline?.slice?.(0, 10) || "",
    notes: p.job?.notes || "",
    description: "",
    founders: p.founders?.length
        ? p.founders.map((x) => ({
              key: founderKey++,
              name: x.name,
              position: x.position || "",
              phone: x.phone || "",
              email: x.email || "",
          }))
        : [{ key: founderKey++, name: "", position: "", phone: "", email: "" }],
    attachments: [] as File[],
    attachmentDescriptions: [] as string[],
    attachmentDeposits: [] as boolean[],
    savedAttachmentDeposits: Object.fromEntries(
        (p.attachments || []).map((attachment) => [
            attachment.id,
            Number(attachment.isPhysicalDeposited) === 1,
        ]),
    ) as Record<string, boolean>,
    employeeTasks: initialEmployeeTasks,
});
function moveFounder(from: number | null, to: number) {
    if (from === null || from === to || to < 0 || to >= f.founders.length) return;
    f.founders.splice(to, 0, f.founders.splice(from, 1)[0]);
}
function removeFounder(index: number) {
    f.founders.splice(index, 1);
    if (!f.founders.length) f.founders.push({ key: founderKey++, name: "", position: "", phone: "", email: "" });
}
type AttachmentRow = {
    id: number;
    category: string;
    note: string;
    file: File | null;
    physicalDeposited: boolean;
};
const attachmentCategories = [
    "KTP",
    "Kartu Keluarga",
    "NPWP",
    "Akta / Dokumen Legal",
    "Sertifikat",
    "Surat Kuasa",
    "Bukti Pembayaran",
    "Dokumen Pendukung",
    "Lainnya",
];
const attachmentRows = ref<AttachmentRow[]>([]);
const attachmentError = ref("");
let attachmentSequence = 0;
const addAttachment = () => {
    attachmentRows.value.push({
        id: ++attachmentSequence,
        category: "",
        note: "",
        file: null,
        physicalDeposited: false,
    });
    attachmentError.value = "";
};
const selectAttachmentFile = (row: AttachmentRow, event: Event) => {
    row.file = (event.target as HTMLInputElement).files?.[0] || null;
    attachmentError.value = "";
};
const removeAttachment = (id: number) => {
    attachmentRows.value = attachmentRows.value.filter((row) => row.id !== id);
};
const savedAttachmentParts = (value: any) => {
    const [category = "", ...noteParts] = String(value || "").split(" — ");

    return {
        category: category.trim() || "-",
        note: noteParts.join(" — ").trim() || "-",
    };
};
const addEmployeeTask = () => {
    f.employeeTasks.push({
        id: null,
        userId: "",
        taskType: "",
        customTask: "",
        fee: 0,
    });
};
const removeEmployeeTask = (index: number) => {
    f.employeeTasks.splice(index, 1);
};
const formatNumber = (value: number | string | null) =>
    new Intl.NumberFormat("id-ID", {
        maximumFractionDigits: 0,
    }).format(Number(value || 0));

const updateFee = (task: { fee: number | null }, event: Event) => {
    const rawValue = (event.target as HTMLInputElement).value.replace(/\D/g, "");
    task.fee = rawValue ? Number(rawValue) : 0;
};

const selectAmount = (event: FocusEvent) => {
    (event.target as HTMLInputElement).select();
};
watch(
    () =>
        f.employeeTasks.map((task) => ({
            userId: task.userId,
            taskType: task.taskType,
        })),
    () => {
        f.staffId =
            f.employeeTasks.find((task) => task.taskType === "PIC")?.userId ||
            "";
    },
    { deep: true, immediate: true },
);
watch(
    () => [f.jenisPekerjaan, f.pengurusanUntuk, f.jenisLainnya, f.deadlineDays],
    () => {
        if (p.job) return;
        f.type = f.jenisPekerjaan;
        const base =
            f.jenisPekerjaan === "Dan Lain-Lain"
                ? f.jenisLainnya
                : f.jenisPekerjaan;
        f.title = base + (f.pengurusanUntuk ? " - " + f.pengurusanUntuk : "");
        const d = new Date();
        d.setDate(d.getDate() + (Number(f.deadlineDays) || 7));
        f.deadline = d.toISOString().slice(0, 10);
    },
    { immediate: true },
);
const submit = () => {
    if (attachmentRows.value.some((row) => !row.file)) {
        attachmentError.value =
            "File Dokumen Belum Di Upload. Pilih file pada setiap baris lampiran atau hapus baris yang tidak digunakan.";
        return;
    }
    if (
        attachmentRows.value.some(
            (row) => row.category === "Lainnya" && !row.note.trim(),
        )
    ) {
        attachmentError.value =
            'Keterangan wajib diisi untuk jenis berkas "Lainnya".';
        return;
    }
    attachmentError.value = "";
    const completedRows = attachmentRows.value.filter((row) => row.file);
    // Cek dulu di browser hal yang tidak ditangkap atribut required (SmartSelect) dan batas ukuran upload server.
    f.clearErrors();
    const local: Record<string, string> = {};
    if (!f.clientId) local.clientId = "required";
    if (["existing", "change"].includes(f.invoiceAction) && !f.sourceInvoiceId) local.sourceInvoiceId = "required";
    f.employeeTasks.forEach((task, i) => { if (!task.userId) local[`employeeTasks.${i}.userId`] = "required"; });
    completedRows.forEach((row, i) => {
        if ((row.file as File).size > uploadLimit) local[`attachments.${i}`] = "too-large";
    });
    if (Object.keys(local).length) {
        f.setError(local as any);
        openErrorDialog();
        return;
    }
    f.attachments = completedRows.map((row) => row.file as File);
    f.attachmentDescriptions = completedRows.map((row) =>
        row.note.trim() ? `${row.category} — ${row.note.trim()}` : row.category,
    );
    f.attachmentDeposits = completedRows.map(
        (row) => row.physicalDeposited,
    );

    if (p.job) {
        f.transform((data) => ({ ...data, _method: "put" })).post(
            `/dashboard/jobs/${flow}/${p.job.id}`,
            { forceFormData: true, onError: openErrorDialog },
        );
        return;
    }
    f.post("/dashboard/jobs", { forceFormData: true, onError: openErrorDialog });
};

const uploadLimit = p.uploadLimit || 100 * 1024 * 1024;
const uploadLimitMb = (uploadLimit / 1048576).toLocaleString("id-ID", { maximumFractionDigits: 1 });
const errorDialog = ref<HTMLDialogElement>();
const openErrorDialog = async () => { await nextTick(); if (!errorDialog.value?.open) errorDialog.value?.showModal(); };
const attachmentFile = (i: number) => (attachmentRows.value.filter((row) => row.file)[i]?.file as File | undefined);
const fieldNames: Record<string, [string, string]> = {
    trackingCode: ["Informasi Registrasi", "Nomor Berkas"], tanggalMasuk: ["Informasi Registrasi", "Tanggal Berkas Masuk"], clientId: ["Informasi Registrasi", "Client"],
    type: ["Detail Pekerjaan", "Jenis Pekerjaan"], title: ["Detail Pekerjaan", "Jenis Pekerjaan / judul"], pengurusanUntuk: ["Detail Pekerjaan", "Pengurusan Untuk"],
    companyName: ["Detail Pekerjaan", "Nama Badan Hukum / Judul Pengurusan"], priority: ["Detail Pekerjaan", "Prioritas"], deadline: ["Detail Pekerjaan", "Target Penyelesaian"],
    status: ["Detail Pekerjaan", "Status"], notes: ["Catatan dan Dokumen", "Catatan"], description: ["Catatan dan Dokumen", "Alasan Perubahan"],
    loadedAt: ["Berkas", "Halaman kedaluwarsa"], sourceInvoiceId: ["Invoice", "Pilih invoice"], invoiceAction: ["Invoice", "Pilihan invoice"],
};
const subFields: Record<string, string> = { name: "Nama", position: "Jabatan", phone: "No. HP", email: "Email", userId: "Nama Pegawai", taskType: "Tugas Pegawai", customTask: "Keterangan Tugas Lainnya", fee: "Fee Pegawai" };
// Ubah kunci error server (mis. "employeeTasks.0.userId") menjadi lokasi yang bisa dicari pengguna di form.
const errorLocation = (key: string): [string, string] => {
    const [root, index, sub] = key.split(".");
    const n = Number(index) + 1;
    if (root === "founders") return [flow === "badan_hukum" ? "Data Klien" : "Data Pihak Terkait", `Baris ${n} — ${subFields[sub] || sub}`];
    if (root === "employeeTasks") return ["Tugas Pegawai", `Baris ${n} — ${subFields[sub] || sub}`];
    if (["attachments", "attachmentDescriptions", "attachmentDeposits"].includes(root)) {
        const file = attachmentFile(Number(index));
        return ["Catatan dan Dokumen", `Lampiran ${n}${file ? ` (${file.name})` : ""}`];
    }
    return fieldNames[root] || ["Form", key];
};
const errorReason = (key: string, message: string) => {
    const file = key.startsWith("attachments.") ? attachmentFile(Number(key.split(".")[1])) : undefined;
    const size = file ? ` Ukuran file ${(file.size / 1048576).toLocaleString("id-ID", { maximumFractionDigits: 1 })} MB.` : "";
    if (message === "too-large" || /failed to upload|greater than .*kilobytes/i.test(message))
        return `File terlalu besar, maksimal ${uploadLimitMb} MB per file.${size} Kecilkan/kompres file (mis. scan ulang dengan resolusi lebih rendah) atau pecah menjadi beberapa file.`;
    if (message === "required" || /is required|required when/i.test(message)) return "Wajib diisi, tetapi masih kosong.";
    if (/valid email/i.test(message)) return "Format email tidak valid (contoh: nama@domain.com).";
    if (/selected .* is invalid/i.test(message)) return "Pilihan tidak ditemukan atau sudah tidak tersedia. Pilih ulang dari daftar.";
    if (/must be a file|must be a valid/i.test(message)) return "Isian tidak valid. Pilih ulang file/nilainya.";
    if (/must not be greater than|may not be greater/i.test(message)) return "Terlalu panjang/terlalu besar. Persingkat isinya.";
    return message;
};
const errorList = computed(() => Object.entries(f.errors as Record<string, string>).map(([key, message]) => {
    const [section, field] = errorLocation(key);
    return { key, section, field, reason: errorReason(key, message), raw: message };
}));

const previewFile = ref<any>(null);
const openPreview = (file: any) => {
    previewFile.value = file;
};
const closePreview = () => {
    previewFile.value = null;
};
const previewKind = computed(() => {
    if (!previewFile.value) return "other";
    const path = String(previewFile.value.filePath || "").toLowerCase();
    const type = String(previewFile.value.fileType || "").toLowerCase();
    if (
        path.match(/\.(jpg|jpeg|png|webp|gif|svg)$/) ||
        type.includes("image")
    ) {
        return "image";
    }
    if (path.endsWith(".pdf") || type.includes("pdf")) {
        return "pdf";
    }
    return "other";
});

const deleteSavedAttachment = (id: string) => {
    if (confirm("Apakah Anda yakin ingin menghapus lampiran ini?")) {
        router.delete(`/dashboard/attachments/${id}`, { preserveScroll: true });
    }
};

const clientOptions = computed(() => (p.clients || []).map((c: any) => ({ value: c.id, label: c.name, hint: c.phone ? `— ${c.phone}` : '' })));
const staffOptions = computed(() => (p.staff || []).map((e: any) => ({ value: e.id, label: e.fullName })));
const invoiceOptions = computed(() => (p.availableInvoices || []).map((inv: any) => ({
    value: inv.id,
    label: `${inv.invoiceNumber} · ${inv.clientName || 'Client belum ditentukan'} · ${inv.status}`,
    hint: new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(Number(inv.amount || 0)),
})));

</script>
<template>
    <Head :title="job ? 'Edit Berkas' : `Registrasi ${label}`" /><AppLayout
        ><div class="mx-auto max-w-5xl">
            <Link
                v-if="!job"
                href="/dashboard/jobs/new"
                class="text-sm font-bold text-pink-600"
                >← Ganti kategori</Link
            >
            <p
                class="mt-4 text-xs font-black uppercase tracking-[.2em] text-pink-600"
            >
                {{ label }}
            </p>
            <h1 class="mt-1 text-3xl font-black">
                {{ job ? "Edit Berkas" : `Registrasi ${label}` }}
            </h1>
            <form
                @submit.prevent="submit"
                class="mt-6 space-y-8 rounded-3xl border bg-white p-6 md:p-9"
            >
                <section>
                    <h2 class="text-lg font-black">Informasi Registrasi</h2>
                    <div class="mt-5 grid gap-5 md:grid-cols-2">
                        <label class="text-sm font-bold md:col-span-2">Nomor Berkas
                            <input v-model="f.trackingCode" type="text" maxlength="191" class="mt-2 w-full rounded-xl border-slate-200" placeholder="Kosongkan untuk membuat nomor otomatis" />
                            <span class="mt-1 block text-xs font-normal text-slate-500">Isi nomor secara manual atau kosongkan untuk nomor otomatis.</span>
                            <span v-if="f.errors.trackingCode" class="mt-1 block text-xs text-red-600">{{ f.errors.trackingCode }}</span>
                        </label>
                        <label class="text-sm font-bold"
                            >Tanggal Berkas Masuk<input
                                v-model="f.tanggalMasuk"
                                type="date"
                                class="mt-2 w-full rounded-xl border-slate-200"
                                required /></label
                        ><label class="text-sm font-bold"
                            >Client<SmartSelect v-model="f.clientId" :options="clientOptions" placeholder="Pilih client" required /></label>
                    </div>
                </section>
                <section class="border-t pt-7">
                    <h2 class="text-lg font-black">Detail Pekerjaan</h2>
                    <div class="mt-5 grid gap-5 md:grid-cols-2">
                        <label class="text-sm font-bold"
                            >Jenis Pekerjaan<select
                                v-model="f.jenisPekerjaan"
                                class="mt-2 w-full rounded-xl border-slate-200"
                                required
                            >
                                <option value="">Pilih jenis</option>
                                <option v-for="x in types[flow]">
                                    {{ x }}
                                </option>
                            </select></label
                        ><label class="text-sm font-bold"
                            >{{
                                flow === "ppat"
                                    ? "Pengurusan Untuk (Opsional)"
                                    : "Pengurusan Untuk"
                            }}<select
                                v-model="f.pengurusanUntuk"
                                class="mt-2 w-full rounded-xl border-slate-200"
                                :required="!job && flow !== 'ppat'"
                            >
                                <option value="">Pilih pengurusan</option>
                                <option v-for="x in affairs[flow]">
                                    {{ x }}
                                </option>
                            </select></label
                        ><label
                            v-if="f.jenisPekerjaan === 'Dan Lain-Lain'"
                            class="text-sm font-bold md:col-span-2"
                            >Jenis Pekerjaan Lainnya<input
                                v-model="f.jenisLainnya"
                                class="mt-2 w-full rounded-xl border-slate-200"
                                required /></label
                        ><label
                            v-if="flow !== 'ppat'"
                            class="text-sm font-bold md:col-span-2"
                            >{{
                                flow === "badan_hukum"
                                    ? "Nama Badan Hukum"
                                    : "Nama / Judul Pengurusan"
                            }}<input
                                v-model="f.companyName"
                                :placeholder="
                                    flow === 'badan_hukum'
                                        ? 'Contoh: PT. Maju Bersama'
                                        : 'Contoh: Perjanjian Sewa Ruko'
                                "
                                class="mt-2 w-full rounded-xl border-slate-200"
                                required /></label
                        ><label class="text-sm font-bold"
                            >Prioritas<select
                                v-model="f.priority"
                                class="mt-2 w-full rounded-xl border-slate-200"
                            >
                                <option value="LOW">LOW — Santai</option>
                                <option value="MEDIUM">MEDIUM — Normal</option>
                                <option value="HIGH">HIGH — Penting</option>
                                <option value="URGENT">
                                    URGENT — Sangat Mendesak
                                </option>
                            </select></label
                        ><label class="text-sm font-bold"
                            >Target Penyelesaian<input
                                v-model="f.deadlineDays"
                                type="number"
                                min="1"
                                class="mt-2 w-full rounded-xl border-slate-200"
                            /><span class="mt-1 block text-xs text-slate-400"
                                >hari dari sekarang · {{ f.deadline }}</span
                            ></label
                        >
                    </div>
                </section>
                <section v-if="flow !== 'ppat'" class="border-t pt-7">
                    <div class="flex justify-between">
                        <h2 class="text-lg font-black">
                            {{
                                flow === "badan_hukum"
                                    ? "Data Klien"
                                    : "Data Pihak Terkait"
                            }}
                        </h2>
                        <button
                            type="button"
                            @click="
                                f.founders.push({
                                    key: founderKey++,
                                    name: '',
                                    position: '',
                                    phone: '',
                                    email: '',
                                })
                            "
                            class="text-sm font-bold text-pink-600"
                        >
                            + Tambah
                        </button>
                    </div>
                    <div
                        v-for="(x, i) in f.founders"
                        :key="x.key"
                        :draggable="dragReady === i"
                        @dragstart="dragFrom = i"
                        @dragover.prevent
                        @drop.prevent="moveFounder(dragFrom, i); dragFrom = null"
                        @dragend="dragFrom = null; dragReady = null"
                        :class="dragFrom === i ? 'opacity-50' : ''"
                        class="mt-4 flex items-start gap-2 rounded-2xl bg-slate-50 p-4"
                    >
                        <span @mousedown="dragReady = i" @mouseup="dragReady = null" class="mt-2 shrink-0 cursor-grab select-none text-slate-400" title="Seret untuk mengubah urutan" aria-hidden="true">⋮⋮</span>
                        <div class="grid min-w-0 flex-1 gap-3 md:grid-cols-2 xl:grid-cols-4">
                            <input
                                v-model="x.name"
                                placeholder="Nama lengkap"
                                class="rounded-xl border-slate-200"
                                required
                            /><input
                                v-model="x.position"
                                placeholder="Jabatan"
                                class="rounded-xl border-slate-200"
                            /><input
                                v-model="x.phone"
                                v-phone
                                placeholder="No. HP"
                                class="rounded-xl border-slate-200"
                            /><input
                                v-model="x.email"
                                type="email"
                                placeholder="Email"
                                class="rounded-xl border-slate-200"
                            />
                        </div>
                        <div class="flex shrink-0 flex-col gap-1 sm:flex-row">
                            <button type="button" :disabled="i === 0" @click="moveFounder(i, i - 1)" aria-label="Naikkan urutan" class="rounded-lg border border-slate-200 bg-white px-2 py-1.5 text-xs font-bold text-slate-600 disabled:opacity-30">↑</button>
                            <button type="button" :disabled="i === f.founders.length - 1" @click="moveFounder(i, i + 1)" aria-label="Turunkan urutan" class="rounded-lg border border-slate-200 bg-white px-2 py-1.5 text-xs font-bold text-slate-600 disabled:opacity-30">↓</button>
                            <button type="button" @click="removeFounder(i)" aria-label="Hapus baris" class="rounded-lg border border-rose-200 bg-white px-2 py-1.5 text-rose-600 hover:bg-rose-50"><Trash2 class="h-4 w-4" /></button>
                        </div>
                    </div>
                </section>
                <section class="rounded-2xl border border-slate-200 bg-slate-50 p-5">
                    <h2 class="text-lg font-black">Invoice</h2>
                    <p class="mt-1 text-sm text-slate-500">Hubungkan invoice saat menyimpan berkas atau buat invoice baru setelah berkas disimpan.</p>
                    <div v-if="linkedInvoice" class="mt-4 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-900">
                        Berkas sudah terhubung dengan invoice <Link :href="`/dashboard/invoice/${linkedInvoice.id}`" class="font-black underline">{{ linkedInvoice.invoiceNumber }}</Link> · {{ linkedInvoice.status }}.
                        <div v-if="job" class="mt-3">
                            <button v-if="f.invoiceAction !== 'change'" type="button" class="rounded-xl border border-emerald-300 bg-white px-4 py-2 text-sm font-bold text-emerald-800" @click="f.invoiceAction = 'change'">Ganti invoice</button>
                            <div v-else class="space-y-2">
                                <label class="block text-sm font-bold">Pilih invoice yang benar
                                    <SmartSelect v-model="f.sourceInvoiceId" :options="invoiceOptions" placeholder="Pilih invoice" required />
                                </label>
                                <p class="text-xs text-slate-600">Invoice lama dilepas dari berkas ini dan perubahan dicatat di riwayat. Pembayaran tetap melekat pada invoice masing-masing.</p>
                                <p v-if="f.errors.sourceInvoiceId" class="text-sm font-bold text-red-600">{{ f.errors.sourceInvoiceId }}</p>
                                <button type="button" class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-sm font-bold text-slate-600" @click="f.invoiceAction = 'none'; f.sourceInvoiceId = null">Batal ganti</button>
                            </div>
                        </div>
                    </div>
                    <div v-else class="mt-4 space-y-3">
                        <div class="flex flex-wrap gap-2">
                            <button type="button" @click="f.invoiceAction = 'new'; f.sourceInvoiceId = null" :class="f.invoiceAction === 'new' ? 'bg-pink-600 text-white' : 'border border-pink-200 bg-white text-pink-700'" class="rounded-xl px-4 py-2.5 text-sm font-bold">Buat invoice baru</button>
                            <button type="button" @click="f.invoiceAction = 'existing'" :class="f.invoiceAction === 'existing' ? 'bg-pink-600 text-white' : 'border border-pink-200 bg-white text-pink-700'" class="rounded-xl px-4 py-2.5 text-sm font-bold">Pilih invoice yang ada</button>
                            <button v-if="f.invoiceAction !== 'none'" type="button" @click="f.invoiceAction = 'none'; f.sourceInvoiceId = null" class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-bold text-slate-600">Batalkan</button>
                        </div>
                        <p v-if="f.invoiceAction === 'new'" class="text-sm text-slate-600">Setelah berkas disimpan, formulir invoice baru akan dibuka.</p>
                        <div v-if="f.invoiceAction === 'existing'" class="pt-1">
                            <label class="block text-sm font-bold">Pilih invoice
                                <SmartSelect v-model="f.sourceInvoiceId" :options="invoiceOptions" placeholder="Pilih invoice" required />
                            </label>
                            <p v-if="!availableInvoices?.length" class="mt-2 text-xs text-slate-500">Belum ada data invoice.</p>
                            <p class="mt-2 text-xs text-slate-500">Invoice yang dipilih dapat digunakan pada beberapa berkas. Periksa nomor dan client sebelum menyimpan.</p>
                            <p v-if="f.errors.sourceInvoiceId" class="mt-2 text-sm font-bold text-red-600">{{ f.errors.sourceInvoiceId }}</p>
                        </div>
                    </div>
                </section>
                <section class="border-t pt-7">
                    <div
                        class="flex flex-col justify-between gap-3 sm:flex-row sm:items-center"
                    >
                        <div class="flex items-center gap-3">
                            <span
                                class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-violet-50"
                            >
                                <ClipboardList
                                    class="h-5 w-5 text-violet-600"
                                />
                            </span>
                            <div>
                                <h2 class="text-lg font-black">
                                    Data Tugas Karyawan
                                </h2>
                                <p class="mt-1 text-xs text-slate-400">
                                    Pilih nama pegawai dan tugasnya pada berkas
                                    ini.
                                </p>
                            </div>
                        </div>
                        <button
                            type="button"
                            class="inline-flex w-fit items-center gap-2 rounded-xl border border-violet-200 px-4 py-2 text-sm font-black text-violet-600 transition hover:bg-violet-50"
                            @click="addEmployeeTask"
                        >
                            <Plus class="h-4 w-4" />
                            Tambah Tugas
                        </button>
                    </div>

                    <p
                        v-if="p.selectedStaffId"
                        class="mt-4 rounded-xl bg-emerald-50 px-4 py-3 text-xs font-bold text-emerald-700"
                    >
                        PIC otomatis diambil dari Invoice sebelumnya dan
                        dimasukkan ke daftar tugas karyawan.
                    </p>
                    <div class="mt-4 space-y-3">
                        <article
                            v-for="(task, index) in f.employeeTasks"
                            :key="index"
                            class="grid gap-3 rounded-2xl border border-slate-200 bg-slate-50/60 p-4"
                            :class="canManageFee ? 'md:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_minmax(0,1fr)_auto] md:items-end' : 'md:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto] md:items-end'"
                        >
                            <label class="text-xs font-black text-slate-600">
                                Nama Pegawai
                                <SmartSelect v-model="task.userId" :options="staffOptions" placeholder="Pilih pegawai" required />
                            </label>
                            <label class="text-xs font-black text-slate-600">
                                Tugas Pegawai
                                <select
                                    v-model="task.taskType"
                                    required
                                    class="mt-2 h-11 w-full rounded-xl border-slate-200 bg-white text-sm"
                                >
                                    <option value="">Pilih tugas</option>
                                    <option
                                        v-for="taskType in [
                                            'PIC',
                                            'Saksi',
                                            'NPWP',
                                            'NIB',
                                            'PBB',
                                            'Lainnya',
                                        ]"
                                        :key="taskType"
                                        :value="taskType"
                                    >
                                        {{ taskType }}
                                    </option>
                                </select>
                            </label>
                            <label
                                v-if="canManageFee"
                                class="text-xs font-black text-slate-600"
                            >
                                Fee Pegawai (Rp)
                                <input
                                    :value="formatNumber(task.fee)"
                                    type="text"
                                    placeholder="0"
                                    class="mt-2 h-11 w-full rounded-xl border-slate-200 bg-white text-sm font-semibold"
                                    @input="updateFee(task, $event)"
                                    @focus="selectAmount"
                                />
                            </label>
                            <button
                                type="button"
                                title="Hapus tugas pegawai"
                                class="grid h-11 w-full place-items-center rounded-xl bg-rose-50 text-rose-600 transition hover:bg-rose-100 md:w-11"
                                @click="removeEmployeeTask(index)"
                            >
                                <Trash2 class="h-4 w-4" />
                            </button>
                            <label
                                v-if="task.taskType === 'Lainnya'"
                                class="text-xs font-black text-slate-600"
                                :class="canManageFee ? 'md:col-span-3' : 'md:col-span-2'"
                            >
                                Keterangan Tugas Lainnya
                                <input
                                    v-model="task.customTask"
                                    required
                                    maxlength="255"
                                    placeholder="Tuliskan tugas pegawai"
                                    class="mt-2 h-11 w-full rounded-xl border-slate-200 bg-white text-sm"
                                />
                            </label>
                        </article>
                    </div>
                </section>
                <section class="border-t pt-7">
                    <h2 class="text-lg font-black">Catatan dan Dokumen</h2>
                    <textarea
                        v-model="f.notes"
                        placeholder="Catatan internal…"
                        class="mt-4 w-full rounded-xl border-slate-200"
                    ></textarea>
                    <div class="mt-6">
                        <div v-if="job" class="mb-6">
                            <div
                                class="flex flex-col justify-between gap-2 sm:flex-row sm:items-end"
                            >
                                <div>
                                    <h3 class="text-sm font-black">
                                        Lampiran Tersimpan
                                    </h3>
                                    <p class="mt-1 text-xs text-slate-400">
                                        File berikut sudah tersimpan dan tidak
                                        perlu diunggah ulang.
                                    </p>
                                </div>
                                <span
                                    class="w-fit rounded-full bg-blue-50 px-3 py-1 text-xs font-black text-blue-600"
                                >
                                    {{ p.attachments?.length || 0 }} File
                                </span>
                            </div>
                            <div
                                v-if="p.attachments?.length"
                                class="mt-4 overflow-hidden rounded-2xl border border-slate-200"
                            >
                                <div class="overflow-x-auto">
                                    <table
                                        class="data-grid w-full min-w-[900px] text-left text-sm"
                                    >
                                        <thead class="bg-slate-50">
                                            <tr
                                                class="text-[10px] font-black uppercase tracking-wider text-slate-500"
                                            >
                                                <th
                                                    class="w-16 px-4 py-3 text-center"
                                                >
                                                    No.
                                                </th>
                                                <th class="px-4 py-3">
                                                    Nama File
                                                </th>
                                                <th class="px-4 py-3">
                                                    Jenis Berkas
                                                </th>
                                                <th class="px-4 py-3">
                                                    Keterangan Berkas
                                                </th>
                                                <th class="px-4 py-3 text-center">
                                                    Fisik Dititipkan
                                                </th>
                                                <th
                                                    class="w-32 px-4 py-3 text-center"
                                                >
                                                    Aksi
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <tr
                                                v-for="(
                                                    attachment, index
                                                ) in p.attachments"
                                                :key="attachment.id"
                                                class="border-t border-slate-100"
                                            >
                                                <td
                                                    class="px-4 py-3 text-center font-bold text-slate-400"
                                                >
                                                    {{ index + 1 }}
                                                </td>
                                                <td
                                                    class="px-4 py-3 font-black"
                                                >
                                                    {{
                                                        attachment.fileName ||
                                                        "-"
                                                    }}
                                                    <AttachmentThumbnail :attachment="attachment" />
                                                </td>
                                                <td class="px-4 py-3">
                                                    <span
                                                        class="rounded-full bg-blue-50 px-3 py-1 text-xs font-bold text-blue-600"
                                                    >
                                                        {{
                                                            savedAttachmentParts(
                                                                attachment.description,
                                                            ).category
                                                        }}
                                                    </span>
                                                </td>
                                                <td
                                                    class="px-4 py-3 text-slate-600"
                                                >
                                                    {{
                                                        savedAttachmentParts(
                                                            attachment.description,
                                                        ).note
                                                    }}
                                                </td>
                                                <td class="px-4 py-3 text-center">
                                                    <select
                                                        v-model="f.savedAttachmentDeposits[attachment.id]"
                                                        class="h-9 rounded-xl border-slate-200 bg-white px-3 text-xs font-black"
                                                        :class="
                                                            f.savedAttachmentDeposits[attachment.id]
                                                                ? 'text-emerald-700'
                                                                : 'text-slate-500'
                                                        "
                                                    >
                                                        <option :value="true">Ya, dititipkan</option>
                                                        <option :value="false">Tidak</option>
                                                    </select>
                                                </td>
                                                <td
                                                    class="px-4 py-3 text-center"
                                                >
                                                    <div class="flex items-center justify-center gap-1.5">
                                                        <button
                                                            type="button"
                                                            title="Lihat berkas"
                                                            class="inline-flex items-center justify-center h-8 w-8 rounded-lg border border-blue-200 bg-blue-50 text-blue-600 transition hover:bg-blue-100"
                                                            @click="openPreview(attachment)"
                                                        >
                                                            <Eye class="h-4 w-4" />
                                                        </button>
                                                        <button
                                                            type="button"
                                                            title="Hapus berkas"
                                                            class="inline-flex items-center justify-center h-8 w-8 rounded-lg border border-rose-200 bg-rose-50 text-rose-600 transition hover:bg-rose-100"
                                                            @click="deleteSavedAttachment(attachment.id)"
                                                        >
                                                            <Trash2 class="h-4 w-4" />
                                                        </button>
                                                    </div>
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                            <div
                                v-else
                                class="mt-4 rounded-2xl border-2 border-dashed border-slate-200 bg-slate-50/60 px-6 py-8 text-center text-sm font-bold text-slate-400"
                            >
                                Belum ada lampiran tersimpan.
                            </div>
                        </div>

                        <div
                            class="flex flex-col justify-between gap-3 sm:flex-row sm:items-center"
                            :class="{
                                'border-t border-slate-200 pt-6': job,
                            }"
                        >
                            <div>
                                <h3 class="text-sm font-black">
                                    {{
                                        job
                                            ? "Tambah Lampiran Baru"
                                            : "Lampiran Berkas"
                                    }}
                                </h3>
                                <p class="mt-1 text-xs text-slate-400">
                                    Bisa menambahkan beberapa dokumen, maksimal
                                    {{ uploadLimitMb }} MB per file.
                                </p>
                            </div>
                            <button
                                type="button"
                                @click="addAttachment"
                                class="inline-flex w-fit items-center gap-2 rounded-xl border border-pink-200 px-4 py-2 text-sm font-black text-pink-600 transition hover:bg-pink-50"
                            >
                                <FilePlus2 class="h-4 w-4" />
                                Tambah Lampiran
                            </button>
                        </div>
                        <div v-if="attachmentRows.length" class="mt-4 space-y-3">
                            <article
                                v-for="row in attachmentRows"
                                :key="row.id"
                                class="grid gap-4 rounded-2xl border border-slate-200 bg-slate-50/60 p-4 md:grid-cols-[180px_1fr_190px_auto] md:items-start"
                            >
                                <div>
                                    <label
                                        :for="`attachment-category-${row.id}`"
                                        class="text-xs font-black text-slate-600"
                                        >Jenis Berkas</label
                                    >
                                    <select
                                        :id="`attachment-category-${row.id}`"
                                        v-model="row.category"
                                        required
                                        class="mt-2 h-11 w-full rounded-xl border-slate-200 bg-white text-sm font-bold"
                                    >
                                        <option value="">
                                            Pilih jenis berkas
                                        </option>
                                        <option
                                            v-for="category in attachmentCategories"
                                            :key="category"
                                        >
                                            {{ category }}
                                        </option>
                                    </select>
                                </div>
                                <div>
                                    <label
                                        class="text-xs font-black text-slate-600"
                                        >Keterangan Berkas</label
                                    >
                                    <div
                                        class="mt-2 flex flex-col gap-2 sm:flex-row"
                                    >
                                        <input
                                            v-model="row.note"
                                            placeholder="Contoh: KTP Direktur Utama"
                                            :required="
                                                row.category === 'Lainnya'
                                            "
                                            class="h-11 min-w-0 flex-1 rounded-xl border-slate-200 bg-white text-sm"
                                        />
                                        <label
                                            :for="`attachment-${row.id}`"
                                            class="flex h-11 shrink-0 cursor-pointer items-center justify-center gap-2 rounded-xl border border-pink-200 bg-white px-4 text-sm font-black text-pink-600 hover:bg-pink-50"
                                        >
                                            <UploadCloud class="h-4 w-4" />
                                            {{
                                                row.file
                                                    ? "Ganti File"
                                                    : "Pilih File"
                                            }}
                                        </label>
                                        <input
                                            :id="`attachment-${row.id}`"
                                            type="file"
                                            class="hidden"
                                            @change="
                                                selectAttachmentFile(
                                                    row,
                                                    $event,
                                                )
                                            "
                                        />
                                    </div>
                                    <p
                                        class="mt-2 truncate text-xs"
                                        :class="
                                            row.file
                                                ? 'font-bold text-emerald-600'
                                                : 'text-slate-400'
                                        "
                                    >
                                        {{
                                            row.file?.name ||
                                            "File Dokumen Belum Di Upload"
                                        }}
                                    </p>
                                    <AttachmentThumbnail v-if="row.file" :file="row.file" />
                                </div>
                                <div>
                                    <p class="text-xs font-black text-slate-600">
                                        Berkas Fisik Dititipkan?
                                    </p>
                                    <div class="mt-2 grid h-11 grid-cols-2 rounded-xl border border-slate-200 bg-white p-1">
                                        <button
                                            type="button"
                                            class="rounded-lg text-xs font-black transition"
                                            :class="
                                                row.physicalDeposited
                                                    ? 'bg-emerald-100 text-emerald-700'
                                                    : 'text-slate-400 hover:bg-slate-50'
                                            "
                                            @click="row.physicalDeposited = true"
                                        >
                                            Ya
                                        </button>
                                        <button
                                            type="button"
                                            class="rounded-lg text-xs font-black transition"
                                            :class="
                                                !row.physicalDeposited
                                                    ? 'bg-slate-200 text-slate-700'
                                                    : 'text-slate-400 hover:bg-slate-50'
                                            "
                                            @click="row.physicalDeposited = false"
                                        >
                                            Tidak
                                        </button>
                                    </div>
                                    <p class="mt-2 text-[10px] leading-snug text-slate-400">
                                        Hanya pilihan “Ya” yang masuk tanda terima.
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    @click="removeAttachment(row.id)"
                                    class="grid h-11 w-full place-items-center rounded-xl bg-rose-50 text-rose-600 md:mt-[29px] md:w-11"
                                    title="Hapus lampiran"
                                >
                                    <Trash2 class="h-4 w-4" />
                                </button>
                            </article>
                        </div>
                        <p
                            v-if="attachmentError"
                            class="mt-3 rounded-xl bg-rose-50 p-3 text-sm font-bold text-rose-600"
                        >
                            {{ attachmentError }}
                        </p>
                    </div>

                    <label v-if="job" class="mt-5 block text-sm font-bold"
                        >Alasan Perubahan <span class="text-rose-500">*</span><input
                            v-model="f.description"
                            required maxlength="2000"
                            placeholder="Jelaskan alasan perubahan berkas"
                            class="mt-2 w-full rounded-xl border-slate-200"
                    /><span v-if="f.errors.description" class="mt-1 block text-xs text-rose-500">{{ f.errors.description }}</span></label>
                </section>
                <button v-if="errorList.length" type="button" class="flex w-full items-center gap-2 rounded-xl border border-rose-200 bg-rose-50 p-4 text-left text-sm font-bold text-rose-700" @click="openErrorDialog">
                    <AlertTriangle class="h-5 w-5 shrink-0" aria-hidden="true" />Berkas belum tersimpan: {{ errorList.length }} isian perlu diperbaiki. Lihat detail
                </button>
                <div class="flex flex-col gap-3 sm:flex-row">
                    <button
                        :disabled="f.processing"
                        class="save-action flex-1 rounded-xl bg-pink-600 px-6 py-4 font-black text-white disabled:opacity-50"
                    >
                        {{
                            f.processing
                                ? "Menyimpan…"
                                : job
                                  ? "Simpan Perubahan"
                                  : `Registrasikan ${label}`
                        }}
                    </button>
                    <Link
                        v-if="job"
                        :href="route('jobs.show', [flow, job.id])"
                        class="flex items-center justify-center rounded-xl border border-slate-300 bg-white px-6 py-4 font-black text-slate-700 transition hover:bg-slate-50"
                    >
                        Batal Edit
                    </Link>
                </div>
            </form>
        </div></AppLayout
    >
    <dialog ref="errorDialog" aria-labelledby="job-error-title" class="m-auto max-h-[88dvh] w-[calc(100%-2rem)] max-w-lg overflow-y-auto rounded-2xl border border-rose-200 bg-white p-0 text-slate-800 shadow-2xl backdrop:bg-black/50">
        <div class="flex items-start gap-3 p-5">
            <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-rose-50 text-rose-600"><AlertTriangle class="h-5 w-5" aria-hidden="true" /></span>
            <div>
                <h2 id="job-error-title" class="text-lg font-black">Berkas belum tersimpan</h2>
                <p class="mt-1 text-sm text-slate-600">{{ errorList.length }} isian perlu diperbaiki. Data yang sudah diisi tidak hilang.</p>
            </div>
        </div>
        <ul class="space-y-3 px-5">
            <li v-for="item in errorList" :key="item.key" class="rounded-xl border border-rose-100 bg-rose-50/60 p-3 text-sm">
                <p class="text-[11px] font-black uppercase tracking-wider text-rose-700">Bagian: {{ item.section }}</p>
                <p class="mt-1 font-black text-slate-900">{{ item.field }}</p>
                <p class="mt-1 text-slate-700">{{ item.reason }}</p>
            </li>
        </ul>
        <footer class="mt-5 flex justify-end border-t border-slate-100 p-4">
            <button type="button" autofocus class="min-h-11 rounded-xl bg-pink-600 px-5 text-sm font-bold text-white" @click="errorDialog?.close()">Mengerti, perbaiki</button>
        </footer>
    </dialog>
    <Teleport to="body">
        <div
            v-if="previewFile"
            role="dialog"
            aria-modal="true"
            aria-label="Preview lampiran"
            class="fixed inset-0 z-[100] flex items-center justify-center bg-slate-950/70 p-4 backdrop-blur-sm"
            @click.self="closePreview"
        >
            <section
                class="flex max-h-[92vh] w-full max-w-5xl flex-col overflow-hidden rounded-2xl bg-white shadow-2xl"
            >
                <header
                    class="flex items-start justify-between gap-4 border-b border-slate-200 px-5 py-4"
                >
                    <div class="min-w-0">
                        <h2 class="truncate font-black text-slate-900">
                            {{ previewFile.fileName }}
                        </h2>
                        <p
                            v-if="previewFile.description"
                            class="mt-1 truncate text-sm text-slate-500"
                        >
                            {{ previewFile.description }}
                        </p>
                    </div>
                    <button
                        type="button"
                        aria-label="Tutup preview"
                        class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-slate-100 text-slate-600 transition hover:bg-slate-200"
                        @click="closePreview"
                    >
                        <X class="h-5 w-5" />
                    </button>
                </header>

                <div
                    class="min-h-0 flex-1 overflow-auto bg-slate-100 p-4 md:p-6"
                >
                    <img
                        v-if="previewKind === 'image'"
                        :src="previewFile.filePath"
                        :alt="previewFile.fileName"
                        class="mx-auto max-h-[68vh] max-w-full rounded-xl bg-white object-contain shadow"
                    />
                    <iframe
                        v-else-if="previewKind === 'pdf'"
                        :src="previewFile.filePath"
                        :title="previewFile.fileName"
                        class="h-[68vh] w-full rounded-xl border-0 bg-white"
                    />
                    <div
                        v-else
                        class="mx-auto flex min-h-72 max-w-xl flex-col items-center justify-center rounded-2xl border-2 border-dashed border-slate-300 bg-white p-8 text-center"
                    >
                        <FileText class="h-12 w-12 text-slate-300" />
                        <h3 class="mt-4 font-black text-slate-800">
                            Preview tidak tersedia
                        </h3>
                        <p class="mt-2 text-sm text-slate-500">
                            Jenis file ini tidak dapat ditampilkan langsung di browser. Silakan unduh untuk membukanya.
                        </p>
                    </div>
                </div>

                <footer
                    class="flex justify-end gap-3 border-t border-slate-200 px-5 py-4"
                >
                    <a
                        :href="previewFile.filePath"
                        download
                        class="inline-flex items-center gap-2 rounded-xl bg-[var(--primary)] px-4 py-2 text-sm font-bold text-white shadow-sm hover:opacity-90"
                    >
                        Unduh File
                    </a>
                    <button
                        type="button"
                        class="rounded-xl border border-slate-200 px-4 py-2 text-sm font-bold text-slate-600 hover:bg-slate-100"
                        @click="closePreview"
                    >
                        Tutup
                    </button>
                </footer>
            </section>
        </div>
    </Teleport>
</template>
