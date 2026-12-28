<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from "@inertiajs/vue3";
import { computed, ref } from "vue";
import {
    ArrowLeft,
    Edit3,
    FilePlus2,
    FileText,
    Mail,
    Phone,
    Plus,
    Receipt,
    Send,
    Trash2,
    Undo2,
    UserPlus,
    X,
} from "@lucide/vue";
import AppLayout from "@/Layouts/AppLayout.vue";
import DocumentEditHistory from "@/Components/DocumentEditHistory.vue";
import RegisterClientModal from "@/Components/RegisterClientModal.vue";
import PdfDownloadButton from "@/Components/PdfDownloadButton.vue";
import PrintLanguageButton from "@/Components/PrintLanguageButton.vue";
import MultilineText from "@/Components/MultilineText.vue";
import { withApprovalPin } from "@/Utils/deletePin";
import CurrencyInput from "@/Components/CurrencyInput.vue";
import { invoiceTerms } from "@/Utils/documentTerms";
import { documentFreeTexts } from "@/Utils/documentLanguage";

const props = defineProps<{
    invoice: any;
    items: any[];
    payments: any[];
    job: any;
    sourceMissing?: boolean;
    jobType: string;
    masterClient?: any | null;
    editHistory: any[];
}>();
// Isian bebas yang tampil pada dokumen; ditanyakan terjemahannya saat cetak/unduh dalam English.
const freeTexts = computed(() => documentFreeTexts([props.job?.title, invoiceTerms(props.invoice.description), ...props.items.map((item) => item.description)]));
const form = useForm({
    amount: 0,
    date: new Date().toISOString().slice(0, 10),
    description: "",
    paymentMethod: "",
    taxType: "percent",
    taxValue: "" as string | number,
    proofs: [] as File[],
});
const proofInput = ref<HTMLInputElement | null>(null);
const showPaymentModal = ref(false);
const editingPayment = ref<any>(null);
const dateForm = useForm({ date: "", reason: "" });
const beginPayDate = (item: any) => { editingPayment.value = item; dateForm.date = String(item.date).slice(0, 10); dateForm.reason = ""; dateForm.clearErrors(); };
const savePayDate = () => withApprovalPin(function send(pin: string | null, retry: (error: string) => void) {
    dateForm.put(`/dashboard/invoice/${props.invoice.id}/payment/${editingPayment.value.id}`, { preserveScroll: true, headers: pin ? { "X-Delete-Pin": pin } : {}, onSuccess: () => (editingPayment.value = null), onError: (e: any) => { if (e.delete_pin) retry(e.delete_pin); } });
});

// Edit bukti bayar: tambah gambar baru dan/atau tandai yang salah untuk dihapus (hapus perlu PIN).
const proofPayment = ref<any>(null);
const proofForm = useForm({ reason: "", proofs: [] as File[], remove: [] as number[] });
const proofFileInput = ref<HTMLInputElement | null>(null);
const beginProofEdit = (item: any) => { proofPayment.value = item; proofForm.reset(); proofForm.clearErrors(); };
const pickProofFiles = (event: Event) => { proofForm.proofs.push(...Array.from((event.target as HTMLInputElement).files || [])); (event.target as HTMLInputElement).value = ""; };
const toggleRemoveProof = (id: number) => { proofForm.remove = proofForm.remove.includes(id) ? proofForm.remove.filter((x) => x !== id) : [...proofForm.remove, id]; };
const saveProofs = () => {
    const send = (pin: string | null, retry: (error: string) => void) => proofForm.post(`/dashboard/invoice/${props.invoice.id}/payment/${proofPayment.value.id}/proofs`, {
        preserveScroll: true, forceFormData: true, headers: pin ? { "X-Delete-Pin": pin } : {},
        onSuccess: () => (proofPayment.value = null),
        onError: (e: any) => { if (e.delete_pin) retry(e.delete_pin); },
    });
    if (proofForm.remove.length) withApprovalPin(send); else send(null, () => {});
};

const showClientModal = ref(false);
const previewProof = ref<{ url: string; name: string } | null>(null);
const proofError = ref("");
const selectProofs = (event: Event) => {
    const input = event.target as HTMLInputElement;
    const files = Array.from(input.files || []);
    input.value = "";
    proofError.value = "";
    if (form.proofs.length + files.length > 10) {
        proofError.value = "Maksimal 10 gambar. Hapus gambar atau pilih lebih sedikit.";
        return;
    }
    if (files.some((file) => !["image/jpeg", "image/png", "image/webp"].includes(file.type) || file.size > 5 * 1024 * 1024)) {
        proofError.value = "Pilih gambar JPG, PNG, atau WebP dengan ukuran maksimal 5 MB per gambar.";
        return;
    }
    form.proofs.push(...files);
};
const notificationForm = useForm({ notification: "" });
const page = usePage<any>();
const sendNotification = () => {
    if (!confirm("Kirim invoice melalui Email dan/atau WhatsApp yang aktif?"))
        return;
    notificationForm.post(`/dashboard/invoice/${props.invoice.id}/notify`, {
        preserveScroll: true,
    });
};
const money = (value: any) =>
    new Intl.NumberFormat("id-ID", {
        style: "currency",
        currency: "IDR",
    }).format(Number(value || 0));
const paymentDate = (value: any) => {
    const match = String(value || "").match(/^(\d{4})-(\d{2})-(\d{2})/);

    return match ? `${match[3]}-${match[2]}-${match[1]}` : "-";
};
const recordedAt = (value: any) => {
    const match = String(value || "").match(/^(\d{4})-(\d{2})-(\d{2})[T ](\d{2}):(\d{2})(?::(\d{2}))?/);
    return match ? `${match[3]}-${match[2]}-${match[1]} ${match[4]}:${match[5]}:${match[6] || "00"}` : "Waktu tidak tersedia";
};
const paid = () =>
    props.payments
        .filter((x) => x.type === "INCOME")
        .reduce((sum, x) => sum + Number(x.amount), 0);
const remaining = () => Math.max(0, Number(props.invoice.amount) - paid());
const formatPaymentAmount = (amount: number) => amount ? new Intl.NumberFormat('id-ID').format(amount) : '';
const updatePaymentAmount = (event: Event) => {
    const input = event.target as HTMLInputElement;
    const digitsBeforeCaret = input.value.slice(0, input.selectionStart ?? input.value.length).replace(/\D/g, '').length;
    const digits = input.value.replace(/\D/g, '');
    form.amount = digits ? Number(digits) : 0;
    const formatted = formatPaymentAmount(form.amount);
    input.value = formatted;
    let cursor = 0;
    let seen = 0;
    while (cursor < formatted.length && seen < digitsBeforeCaret) {
        if (/\d/.test(formatted[cursor])) seen++;
        cursor++;
    }
    input.setSelectionRange(cursor, cursor);
    input.setCustomValidity(form.amount > remaining() ? 'Nominal tidak boleh melebihi sisa tagihan.' : (digits && form.amount < 1 ? 'Nominal minimal Rp 1.' : ''));
};
const workDialog = ref(false);
const workStatusChoice = ref("");
const workReason = ref("");
const workError = ref("");
const workBusy = ref(false);
const workStatuses = ["On Progress", "Hold"];
// Warna kotak status pengerjaan: tiap status punya warnanya sendiri.
const workStatusStyle = computed(() => (props.invoice.workStatus || "On Progress") === "Hold"
    ? "border-orange-300 bg-orange-100 text-orange-800"
    : "border-sky-300 bg-sky-100 text-sky-800");
const openWorkStatus = () => { workStatusChoice.value = props.invoice.workStatus || "On Progress"; workReason.value = ""; workError.value = ""; workDialog.value = true; };
const submitWorkStatus = () => {
    if (workStatusChoice.value === (props.invoice.workStatus || "On Progress")) { workError.value = "Pilih status yang berbeda dari status sekarang."; return; }
    if (workReason.value.trim().length < 3) { workError.value = "Tulis alasan perubahan status minimal 3 karakter."; return; }
    workBusy.value = true;
    router.post(`/dashboard/invoice/${props.invoice.id}/work-status`, { workStatus: workStatusChoice.value, reason: workReason.value.trim() }, {
        preserveScroll: true,
        onSuccess: () => { workDialog.value = false; },
        onError: (errors: Record<string, string>) => { workError.value = errors.workStatus || errors.reason || "Status belum dapat diubah."; },
        onFinish: () => { workBusy.value = false; },
    });
};
// Batalkan invoice: alasan dan pinalti (Rupiah). Sisa pembayaran dikembalikan ke client.
const cancelDialog = ref(false);
const cancelReason = ref("");
const cancelPenalty = ref<number | null>(0);
const cancelError = ref("");
const cancelBusy = ref(false);
const cancelPaid = computed(() => Number(paid() || 0));
const cancelRefund = computed(() => Math.max(0, cancelPaid.value - Number(cancelPenalty.value || 0)));
const openCancelInvoice = () => { cancelReason.value = ""; cancelPenalty.value = 0; cancelError.value = ""; cancelDialog.value = true; };
const submitCancelInvoice = () => {
    if (cancelReason.value.trim().length < 3) { cancelError.value = "Tulis alasan pembatalan minimal 3 karakter."; return; }
    if (cancelPenalty.value === null || cancelPenalty.value === undefined || cancelPenalty.value < 0) { cancelError.value = "Isi jumlah pinalti (0 jika tidak ada)."; return; }
    if (Number(cancelPenalty.value) > cancelPaid.value) { cancelError.value = "Pinalti tidak boleh melebihi total yang sudah dibayar."; return; }
    cancelBusy.value = true;
    router.post(`/dashboard/invoice/${props.invoice.id}/cancel`, { cancelReason: cancelReason.value.trim(), penaltyAmount: Math.round(Number(cancelPenalty.value || 0)) }, {
        preserveScroll: true,
        onSuccess: () => { cancelDialog.value = false; },
        onError: (errors: Record<string, string>) => { cancelError.value = errors.cancelReason || errors.penaltyAmount || errors.invoice || "Invoice belum dapat dibatalkan."; },
        onFinish: () => { cancelBusy.value = false; },
    });
};
const returnDialog = ref(false);
const returnReason = ref("");
const returnError = ref("");
const returnBusy = ref(false);
const openReturn = () => { returnReason.value = ""; returnError.value = ""; returnDialog.value = true; };
const submitReturn = () => {
    if (returnReason.value.trim().length < 3) { returnError.value = "Tulis alasan pengembalian minimal 3 karakter."; return; }
    returnBusy.value = true;
    router.delete(`/dashboard/invoice/${props.invoice.id}`, {
        data: { reason: returnReason.value.trim() },
        onError: (errors: Record<string, string>) => { returnError.value = errors.reason || errors.invoice || "Invoice belum dapat dikembalikan."; },
        onFinish: () => { returnBusy.value = false; },
    });
};
const pageErrors = computed(() => Object.values((page.props.errors || {}) as Record<string, string>)[0] || '');
const remove = () =>
    confirm("Hapus invoice ini dan reset status tagihan berkas?") &&
    router.delete(`/dashboard/invoice/${props.invoice.id}`);
</script>

<template>
    <Head :title="invoice.invoiceNumber" />
    <AppLayout>
        <main class="mx-auto max-w-5xl space-y-6 p-4">
            <div
                class="ds-detail-heading flex flex-col justify-between gap-4 md:flex-row md:items-center"
            >
                <div class="flex items-center gap-4">
                    <Link
                        href="/dashboard/invoice"
                        class="grid h-11 w-11 place-items-center rounded-full hover:bg-pink-50"
                        ><ArrowLeft
                    /></Link>
                    <div>
                        <p class="font-mono text-sm font-bold text-pink-600">
                            {{ invoice.invoiceNumber }}
                        </p>
                        <h1 class="text-2xl font-black">
                            {{ money(invoice.amount) }}
                        </h1>
                        <p class="text-sm text-slate-500">
                            Terbayar {{ money(paid()) }} · {{ invoice.status }}
                        </p>
                    </div>
                </div>
                <div class="flex flex-wrap gap-2">
                    <button v-if="invoice.status !== 'Lunas' && invoice.status !== 'Dibatalkan'" type="button" @click="showPaymentModal = true" class="flex h-10 items-center gap-2 rounded-xl bg-amber-500 px-4 text-sm font-bold text-black"><Plus class="h-4 w-4" /> Catat Pembayaran</button>
                    <button
                        v-if="!sourceMissing"
                        :disabled="notificationForm.processing"
                        @click="sendNotification"
                        class="flex h-10 items-center gap-2 rounded-xl bg-emerald-600 px-4 text-sm font-bold text-white disabled:opacity-50"
                    >
                        <Send class="h-4 w-4" />{{
                            notificationForm.processing
                                ? "Mengirim..."
                                : "Kirim"
                        }}
                    </button>
                    <PrintLanguageButton
                        :print-url="`/print/invoice/${invoice.id}`"
                        :texts="freeTexts"
                        button-class="flex h-10 items-center gap-2 rounded-xl border bg-white px-4 font-bold"
                    />
                    <PdfDownloadButton :texts="freeTexts" :print-url="`/print/invoice/${encodeURIComponent(invoice.id)}`" :default-filename="`Invoice-${String(invoice.invoiceNumber).replace(/[^a-zA-Z0-9_-]/g, '-')}.pdf`" />
                    <a
                        v-if="invoice.status === 'Lunas'"
                        :href="`/dashboard/invoice/${invoice.id}/kwitansi`"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="flex h-10 items-center gap-2 rounded-xl bg-teal-700 px-4 text-sm font-bold text-white hover:bg-teal-800"
                        ><Receipt class="h-4 w-4" />Print Kwitansi</a
                    ><button
                        type="button"
                        class="flex h-10 items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 text-sm font-bold"
                        @click="openWorkStatus"
                    >Ubah status</button
                    ><button
                        v-if="invoice.quotationId && invoice.status !== 'Dibatalkan'"
                        type="button"
                        class="flex h-10 items-center gap-2 rounded-xl border border-rose-300 bg-rose-50 px-4 text-sm font-bold text-rose-700"
                        @click="openCancelInvoice"
                    >Batalkan Invoice</button
                    ><Link
                        v-if="invoice.status !== 'Dibatalkan' && !sourceMissing"
                        :href="`/dashboard/invoice/${invoice.id}/edit`"
                        class="flex h-10 items-center gap-2 rounded-xl bg-pink-500 px-4 text-sm font-bold text-white"
                        ><Edit3 class="h-4 w-4" />Edit</Link
                    ><button
                        v-if="invoice.quotationId && invoice.status !== 'Dibatalkan'"
                        @click="openReturn"
                        class="flex h-10 items-center gap-2 rounded-xl border border-rose-200 bg-white px-4 text-sm font-bold text-rose-600"
                    >
                        <Undo2 class="h-4 w-4" />Kembalikan ke Quotation</button
                    ><button
                        v-else
                        :title="invoice.quotationId && invoice.status !== 'Dibatalkan' ? 'Hapus invoice (kembalikan ke quotation)' : 'Hapus invoice'"
                        @click="invoice.quotationId && invoice.status !== 'Dibatalkan' ? openReturn() : remove()"
                        class="grid h-10 w-10 place-items-center rounded-xl bg-rose-50 text-rose-600"
                    >
                        <Trash2 class="h-4 w-4" />
                    </button>
                    <span class="inline-flex h-10 items-center text-sm font-bold text-slate-500">Status Invoice :</span>
                    <span
                        data-work-status
                        class="inline-flex h-10 items-center rounded-xl border px-4 text-sm font-black"
                        :class="workStatusStyle"
                    >{{ invoice.workStatus || 'On Progress' }}</span>
                </div>
            </div>
            <div v-if="sourceMissing" role="status" class="rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-bold text-amber-900">Quotation atau berkas sumber invoice ini sudah tidak ada (terhapus atau ada di Trash). Pembayaran dan riwayat tetap bisa dilihat; Edit dan Kirim dinonaktifkan. Pulihkan sumbernya dari Trash bila ingin mengubah invoice.</div>
            <div
                v-if="pageErrors"
                role="alert"
                class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-bold text-rose-800"
            >{{ pageErrors }}</div>
            <div
                v-if="invoice.status === 'Dibatalkan'"
                class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-bold text-rose-800"
            >
                Invoice ini dibatalkan. Alasan: {{ invoice.cancelReason || '-' }}. Pinalti {{ money(invoice.penaltyAmount || 0) }}, dikembalikan ke client {{ money(invoice.refundAmount || 0) }}.
            </div>
            <div
                v-if="page.props.flash?.success"
                class="rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-bold text-emerald-700"
            >
                {{ page.props.flash.success }}
            </div>
            <div
                v-if="notificationForm.errors.notification"
                class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-bold text-rose-700"
            >
                {{ notificationForm.errors.notification }}
            </div>
            <section class="grid gap-6 md:grid-cols-2">
                <article
                    class="rounded-2xl border border-slate-200 bg-white p-4"
                >
                    <div class="flex items-center gap-2">
                        <Receipt class="text-pink-500" />
                        <h2 class="text-sm font-black">Tagihan Kepada</h2>
                    </div>
                    <div class="mt-5 grid items-start gap-4 sm:grid-cols-2">
                    <div class="min-w-0">
                    <h3 class="text-base font-black break-words">
                        {{ job?.clientName || "Klien Umum" }}
                    </h3>
                    <p
                        class="mt-2 flex items-center gap-2 text-sm text-slate-500"
                    >
                        <Phone class="h-4 w-4" />{{ job?.clientPhone || "-" }}
                    </p>
                    <p
                        class="mt-2 flex items-center gap-2 text-sm text-slate-500"
                    >
                        <Mail class="h-4 w-4" />{{ job?.clientEmail || "-" }}
                    </p>
                    </div>
                    <div class="min-w-0 sm:justify-self-end">
                        <p class="mb-3 inline-flex rounded-full px-3 py-1 text-xs font-bold" :class="masterClient ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-900'">{{ masterClient ? 'Client terdaftar di database' : 'Client belum terdaftar' }}</p>
                        <div>
                        <button v-if="!masterClient && jobType === 'quotation' && job" type="button" @click="showClientModal = true" class="inline-flex h-10 items-center gap-2 rounded-xl bg-pink-500 px-4 text-sm font-bold text-white"><UserPlus class="h-4 w-4" /> Daftarkan Client</button>
                        <Link
                            v-else-if="masterClient && jobType === 'quotation'"
                            :href="`/dashboard/jobs/new?client=${masterClient.id}&invoice=${invoice.id}`"
                            class="inline-flex h-10 items-center gap-2 rounded-xl bg-blue-600 px-4 text-sm font-bold text-white"
                        >
                            <FilePlus2 class="h-4 w-4" />
                            Tambahkan Berkas
                        </Link>
                        </div>
                        <p v-if="!masterClient && jobType !== 'quotation'" class="mt-2 text-xs text-slate-500">Data client yang terhubung ke berkas tidak ditemukan.</p>
                    </div>
                    </div>
                </article>
                <article
                    class="rounded-2xl border border-slate-200 bg-white p-4"
                >
                    <div class="flex items-center gap-2">
                        <FileText class="text-blue-500" />
                        <h2 class="text-sm font-black">
                            {{
                                jobType === "quotation"
                                    ? "Sumber Quotation"
                                    : "Informasi Berkas"
                            }}
                        </h2>
                    </div>
                    <p class="mt-5 font-mono font-black text-pink-600">
                        {{ job?.trackingCode || "-" }}
                    </p>
                    <p class="mt-1 font-bold">{{ job?.title || "-" }}</p>
                    <Link
                        v-if="job"
                        :href="
                            jobType === 'quotation'
                                ? `/dashboard/quotation/${job.id}`
                                : `/dashboard/jobs/${jobType}/${job.id}`
                        "
                        class="mt-4 inline-block rounded-xl bg-blue-50 px-4 py-2 text-sm font-bold text-blue-600"
                        >{{
                            jobType === "quotation"
                                ? "Buka Quotation"
                                : "Buka Berkas"
                        }}</Link
                    >
                </article>
            </section>
            <section
                class="overflow-hidden rounded-3xl border border-slate-200 bg-white"
            >
                <div class="border-b border-slate-200 p-6">
                    <h2 class="text-sm font-black">Rincian Item Invoice</h2>
                </div>
                <div class="overflow-x-auto mobile-cards">
                    <table class="data-grid w-full  text-left text-xs">
                        <thead
                            class="bg-slate-50 text-xs uppercase text-slate-500"
                        >
                            <tr>
                                <th class="px-6 py-4">No.</th>
                                <th class="px-6 py-4">Keterangan</th>
                                <th class="px-6 py-4">Qty</th>
                                <th class="px-6 py-4">Harga Satuan</th>
                                <th class="px-6 py-4 text-right">Jumlah</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="(item, index) in items"
                                :key="item.id"
                                class="border-t border-slate-100"
                            >
                                <td data-label="No." class="px-6 py-4 text-slate-400">
                                    {{ index + 1 }}
                                </td>
                                <td data-label="Keterangan" class="px-6 py-4 font-bold">
                                    {{ item.description }}
                                </td>
                                <td data-label="Qty" class="px-6 py-4">
                                    {{ Number(item.quantity) }} {{ item.unit }}
                                </td>
                                <td data-label="Harga Satuan" class="px-6 py-4">
                                    {{ money(item.unitPrice) }}
                                </td>
                                <td data-label="Jumlah" class="px-6 py-4 text-right font-black">
                                    {{ money(item.total) }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div class="grid items-start gap-8 border-t border-slate-200 p-6 lg:grid-cols-[minmax(0,1fr)_24rem]">
                    <div></div>
                    <div class="w-full space-y-3 text-sm">
                        <template v-if="invoice.subtotal !== null && invoice.subtotal !== undefined">
                            <dl class="flex justify-between"><dt class="text-slate-500">Subtotal</dt><dd class="font-bold">{{ money(invoice.subtotal) }}</dd></dl>
                            <dl v-if="Number(invoice.discount) > 0" class="flex justify-between"><dt class="text-slate-500">Diskon</dt><dd class="font-bold">- {{ money(invoice.discount) }}</dd></dl>
                            <dl v-if="Number(invoice.taxAmount) > 0" class="flex justify-between"><dt class="text-slate-500">Pajak ({{ Number(invoice.taxPercent) }}%)</dt><dd class="font-bold">{{ money(invoice.taxAmount) }}</dd></dl>
                        </template>
                        <dl class="flex flex-wrap justify-between gap-3 border-t border-slate-200 pt-4 text-lg font-black">
                            <dt>Total Invoice</dt>
                            <dd class="text-pink-600">{{ money(invoice.amount) }}</dd>
                        </dl>
                    </div>
                </div>
            </section>
            <section v-if="invoiceTerms(invoice.description)" class="rounded-3xl border border-slate-200 bg-white p-6">
                <h2 class="font-black">Syarat dan Ketentuan</h2>
                <MultilineText :value="invoiceTerms(invoice.description)" class="mt-3 text-sm leading-6 text-slate-600" />
            </section>
            <div class="flex flex-col gap-6">
                <section
                    class="order-2 rounded-3xl border border-slate-200 bg-white p-6"
                >
                    <div class="flex flex-wrap items-start justify-between gap-4">
                        <div><h2 class="flex items-center gap-2 font-black"><Receipt class="h-5 w-5 text-orange-600" /> Riwayat Pembayaran</h2><p class="mt-1 text-xs text-slate-500">Daftar seluruh transaksi pembayaran untuk invoice ini.</p></div>
                        <div class="flex flex-wrap gap-2 text-xs"><div class="rounded-xl border border-orange-200 bg-orange-50 px-3 py-2"><span class="block text-slate-500">Total Tagihan</span><strong class="text-orange-800">{{ money(invoice.amount) }}</strong></div><div class="rounded-xl border border-emerald-200 bg-emerald-50 px-3 py-2"><span class="block text-slate-500">Total Dibayar</span><strong class="text-emerald-700">{{ money(paid()) }}</strong></div><div class="rounded-xl border border-blue-200 bg-blue-50 px-3 py-2"><span class="block text-slate-500">Status</span><strong class="text-blue-700">{{ invoice.status }}</strong></div></div>
                    </div>
                    <p
                        v-if="!payments.length"
                        class="py-10 text-center text-sm text-slate-400"
                    >
                        Belum ada pembayaran.
                    </p>
                    <div
                        v-for="(item, index) in payments"
                        :key="item.id"
                        class="relative ml-2 border-l-2 border-slate-200 pb-2 pl-6 last:border-transparent"
                    >
                        <span class="absolute -left-[7px] top-5 h-3 w-3 rounded-full border-2 border-white bg-emerald-600" />
                        <div class="mt-2 flex flex-wrap items-start justify-between gap-3 rounded-xl p-4" :class="index === 0 ? 'bg-emerald-50' : 'border-b border-slate-100'"><div class="flex min-w-0 gap-3"><span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl border border-emerald-200 bg-white text-emerald-700"><Receipt class="h-5 w-5" /></span><div>
                            <MultilineText :value="item.description || 'Pembayaran invoice'" class="font-bold" />
                            <p class="text-xs text-slate-500">
                                {{ paymentDate(item.date) }}
                                <button v-if="invoice.status !== 'Dibatalkan'" type="button" class="ml-1 font-bold text-amber-700 underline" @click="beginPayDate(item)">Ubah tanggal</button>
                                · {{ item.paymentMethod || "Cara pembayaran tidak tercatat" }}
                                <button v-if="invoice.status !== 'Dibatalkan'" type="button" class="ml-1 font-bold text-amber-700 underline" @click="beginProofEdit(item)">Edit bukti bayar</button>
                            </p>
                            <p class="mt-1 text-xs text-slate-500">Dicatat: {{ recordedAt(item.createdAt) }}</p>
                            <div v-if="item.proofs?.length" class="mt-3 flex flex-wrap gap-2">
                                <button v-for="proof in item.proofs" :key="proof.id" type="button" @click="previewProof = proof" :aria-label="`Lihat ${proof.name}`" class="overflow-hidden rounded-lg border border-slate-200 bg-white focus:outline-none focus:ring-2 focus:ring-teal-600">
                                    <img :src="proof.url" :alt="proof.name" loading="lazy" class="h-20 w-20 object-cover" />
                                </button>
                            </div>
                        </div></div>
                        <div class="flex items-center gap-3"><b class="text-emerald-700">{{ money(item.amount) }}</b><span class="rounded-full bg-emerald-100 px-3 py-1 text-xs font-bold text-emerald-800">Tercatat</span></div></div>
                    </div>
                </section>
                <Teleport to="body">
                <div v-if="proofPayment" role="dialog" aria-modal="true" aria-label="Edit bukti bayar" class="fixed inset-0 z-[110] grid place-items-center bg-black/50 p-4" style="grid-template-columns: minmax(0, 1fr)" @click.self="proofPayment = null">
                    <form class="max-h-[92vh] w-full max-w-md overflow-y-auto rounded-2xl bg-white p-5 shadow-2xl" @submit.prevent="saveProofs">
                        <h3 class="text-lg font-black">Edit Bukti Bayar</h3>
                        <p class="mt-1 text-xs text-slate-500">{{ proofPayment.description || 'Pembayaran invoice' }} · {{ money(proofPayment.amount) }}. Tambah gambar yang benar, tandai gambar yang salah untuk dihapus.</p>
                        <p v-if="!proofPayment.proofs?.length" class="mt-3 text-sm text-slate-400">Belum ada bukti bayar.</p>
                        <ul v-else class="mt-3 grid grid-cols-3 gap-2">
                            <li v-for="proof in proofPayment.proofs" :key="proof.id" class="overflow-hidden rounded-lg border" :class="proofForm.remove.includes(proof.id) ? 'border-rose-400 bg-rose-50' : 'border-slate-200'">
                                <img :src="proof.url" :alt="proof.name" class="h-20 w-full object-cover" :class="proofForm.remove.includes(proof.id) ? 'opacity-40' : ''" />
                                <button type="button" class="w-full px-1 py-1 text-xs font-bold" :class="proofForm.remove.includes(proof.id) ? 'text-slate-700' : 'text-rose-600'" @click="toggleRemoveProof(proof.id)">{{ proofForm.remove.includes(proof.id) ? 'Batal hapus' : 'Hapus' }}</button>
                            </li>
                        </ul>
                        <input ref="proofFileInput" type="file" accept="image/jpeg,image/png,image/webp" multiple class="sr-only" tabindex="-1" @change="pickProofFiles" />
                        <button type="button" class="mt-3 rounded-xl border border-teal-600 px-4 py-2 text-sm font-bold text-teal-700" @click="proofFileInput?.click()">Tambah gambar</button>
                        <ul v-if="proofForm.proofs.length" class="mt-2 space-y-1 text-xs">
                            <li v-for="(file, i) in proofForm.proofs" :key="i" class="flex items-center justify-between gap-2 rounded-lg bg-slate-50 px-2 py-1"><span class="truncate">{{ file.name }}</span><button type="button" class="font-bold text-rose-600" :aria-label="`Buang ${file.name}`" @click="proofForm.proofs.splice(i, 1)">Buang</button></li>
                        </ul>
                        <span v-if="proofForm.errors.proofs" class="mt-1 block text-xs text-red-600">{{ proofForm.errors.proofs }}</span>
                        <span v-for="(message, field) in proofForm.errors" :key="field" class="block text-xs text-red-600">{{ String(field).startsWith('proofs.') ? message : '' }}</span>
                        <textarea v-model="proofForm.reason" required maxlength="1000" rows="2" aria-label="Alasan perubahan" placeholder="Alasan perubahan bukti bayar (wajib)" class="mt-3 w-full rounded-xl border-slate-200" />
                        <span v-if="proofForm.errors.reason" class="block text-xs text-red-600">{{ proofForm.errors.reason }}</span>
                        <p v-if="proofForm.remove.length && page.props.auth?.needsDeletePin" class="mt-2 text-xs font-semibold text-amber-700">Menghapus bukti perlu PIN Pimpinan saat menyimpan.</p>
                        <div class="mt-5 flex justify-end gap-2"><button type="button" class="rounded-xl border px-4 py-2 text-sm font-bold" @click="proofPayment = null">Batal</button><button class="rounded-xl bg-emerald-600 px-4 py-2 text-sm font-bold text-white" :disabled="proofForm.processing">Simpan</button></div>
                    </form>
                </div>
                <div v-if="editingPayment" role="dialog" aria-modal="true" aria-label="Ubah tanggal pembayaran" class="fixed inset-0 z-[110] grid place-items-center bg-black/50 p-4" style="grid-template-columns: minmax(0, 1fr)" @click.self="editingPayment = null">
                    <form class="w-full max-w-sm rounded-2xl bg-white p-5 shadow-2xl" @submit.prevent="savePayDate">
                        <h3 class="text-lg font-black">Ubah Tanggal Pembayaran</h3>
                        <p class="mt-1 text-xs text-slate-500">{{ editingPayment.description || 'Pembayaran invoice' }} · {{ money(editingPayment.amount) }}. Nominal tidak berubah.</p>
                        <input v-model="dateForm.date" type="date" required aria-label="Tanggal pembayaran" class="mt-4 w-full rounded-xl border-slate-200" />
                        <span v-if="dateForm.errors.date" class="mt-1 block text-xs text-red-600">{{ dateForm.errors.date }}</span>
                        <textarea v-model="dateForm.reason" required maxlength="1000" rows="2" aria-label="Alasan perubahan" placeholder="Alasan perubahan tanggal (wajib)" class="mt-3 w-full rounded-xl border-slate-200" />
                        <span v-if="dateForm.errors.reason" class="block text-xs text-red-600">{{ dateForm.errors.reason }}</span>
                        <p v-if="page.props.auth?.needsDeletePin" class="mt-2 text-xs font-semibold text-amber-700">Perlu PIN Pimpinan saat menyimpan.</p>
                        <div class="mt-5 flex justify-end gap-2"><button type="button" class="rounded-xl border px-4 py-2 text-sm font-bold" @click="editingPayment = null">Batal</button><button class="rounded-xl bg-emerald-600 px-4 py-2 text-sm font-bold text-white" :disabled="dateForm.processing">Simpan</button></div>
                    </form>
                </div>
                <div v-if="showPaymentModal && invoice.status !== 'Lunas'" role="dialog" aria-modal="true" aria-labelledby="payment-title" class="fixed inset-0 z-[100] flex items-center justify-center bg-black/70 p-4" @click.self="!form.processing && (showPaymentModal = false)" @keydown.esc="!form.processing && (showPaymentModal = false)">
                <form
                    @submit.prevent="
                        form.post(`/dashboard/invoice/${invoice.id}/payment`, {
                            forceFormData: true,
                            onSuccess: () => {
                                form.reset('amount', 'description', 'paymentMethod', 'taxType', 'taxValue', 'proofs');
                                proofError = '';
                                if (proofInput) proofInput.value = '';
                                showPaymentModal = false;
                            },
                        })
                    "
                    class="max-h-[90vh] w-full max-w-xl overflow-y-auto rounded-3xl border border-slate-200 bg-white p-6 text-[#1d1a15] shadow-xl"
                >
                    <div class="flex items-center justify-between gap-4"><h2 id="payment-title" class="font-black">Catat Pembayaran</h2><button type="button" @click="showPaymentModal = false" :disabled="form.processing" aria-label="Tutup formulir pembayaran" class="rounded-lg p-2"><X class="h-5 w-5" /></button></div>
                    <p class="mt-1 text-sm text-slate-500">
                        Sisa tagihan: <b>{{ money(remaining()) }}</b>
                    </p>
                    <input
                        :value="formatPaymentAmount(form.amount)"
                        aria-label="Nominal pembayaran"
                        type="text"
                        inputmode="numeric"
                        autocomplete="off"
                        @input="updatePaymentAmount"
                        required
                        placeholder="Nominal"
                        class="mt-4 w-full rounded-xl border-slate-200"
                    /><span v-if="form.errors.amount" class="block text-xs text-red-600">{{ form.errors.amount }}</span><label class="mt-3 block text-sm font-bold">Cara Pembayaran
                        <select v-model="form.paymentMethod" required class="mt-1 w-full rounded-xl border-slate-200">
                            <option value="">Pilih cara pembayaran</option>
                            <option value="Transfer">Transfer</option>
                            <option value="Cash">Cash</option>
                        </select>
                        <span v-if="form.errors.paymentMethod" class="text-xs text-red-600">{{ form.errors.paymentMethod }}</span>
                    </label><input
                        v-model="form.date"
                        aria-label="Tanggal pembayaran"
                        type="date"
                        required
                        class="mt-3 w-full rounded-xl border-slate-200"
                    /><span v-if="form.errors.date" class="block text-xs text-red-600">{{ form.errors.date }}</span><input
                        v-model="form.description"
                        aria-label="Keterangan pembayaran"
                        placeholder="Keterangan"
                        class="mt-3 w-full rounded-xl border-slate-200"
                    /><div class="mt-3 block text-sm font-bold">Pajak dibayar (opsional)
                        <div class="mt-1 flex gap-2">
                            <input v-model="form.taxValue" type="number" min="0" step="0.01" inputmode="decimal" aria-label="Nilai pajak" placeholder="Nilai pajak" class="min-w-0 flex-1 rounded-xl border-slate-200 font-normal" />
                            <select v-model="form.taxType" aria-label="Satuan pajak" class="w-24 rounded-xl border-slate-200 font-normal">
                                <option value="percent">%</option>
                                <option value="rupiah">Rp</option>
                            </select>
                        </div>
                        <span class="mt-1 block text-xs font-normal text-slate-500">Dicatat otomatis sebagai pengeluaran kategori Pajak di Keuangan. Pembayaran invoice tetap dicatat penuh.</span>
                        <span v-if="form.errors.taxValue" class="block text-xs text-red-600">{{ form.errors.taxValue }}</span>
                    </div><div class="mt-3 block text-sm font-bold">Bukti Pembayaran (opsional)
                        <input ref="proofInput" type="file" accept="image/jpeg,image/png,image/webp" multiple @change="selectProofs" class="sr-only" tabindex="-1" />
                        <button type="button" @click="proofInput?.click()" :disabled="form.proofs.length >= 10" class="mt-2 inline-flex items-center gap-2 rounded-xl border border-teal-600 px-4 py-2 font-bold text-teal-700 hover:bg-teal-50 disabled:cursor-not-allowed disabled:opacity-50">
                            <Plus class="h-4 w-4" /> Tambah gambar
                        </button>
                        <span class="mt-1 block text-xs font-normal text-slate-500">Maksimal 10 gambar JPG, PNG, atau WebP, masing-masing 5 MB.</span>
                        <span v-if="form.proofs.length" class="mt-1 block text-xs font-normal">{{ form.proofs.length }} gambar dipilih</span>
                        <ul v-if="form.proofs.length" class="mt-2 space-y-2">
                            <li v-for="(file, index) in form.proofs" :key="index" class="flex items-center justify-between gap-3 rounded-lg bg-slate-50 p-2 text-xs font-normal">
                                <span class="min-w-0 break-all">{{ file.name }}</span>
                                <button type="button" @click="form.proofs.splice(index, 1); proofError = ''" :aria-label="`Hapus ${file.name}`" class="shrink-0 rounded p-1 text-rose-600 hover:bg-rose-50"><Trash2 class="h-4 w-4" /></button>
                            </li>
                        </ul>
                        <span v-if="proofError" class="mt-1 block text-xs text-red-600">{{ proofError }}</span>
                        <span v-if="form.errors.proofs" class="text-xs text-red-600">{{ form.errors.proofs }}</span>
                        <span v-for="(message, field) in form.errors" :key="field" class="block text-xs text-red-600">{{ String(field).startsWith('proofs.') ? message : '' }}</span>
                    </div><button
                        :disabled="form.processing"
                        class="save-action mt-4 rounded-xl bg-pink-500 px-5 py-3 font-bold text-white"
                    >
                        Simpan Pembayaran
                    </button>
                </form>
                </div>
                </Teleport>
                <section
                    v-if="invoice.status === 'Lunas'"
                    class="order-1 grid place-items-center rounded-3xl border border-emerald-200 bg-emerald-50 p-8 text-center"
                >
                    <div>
                        <p class="text-2xl font-black text-emerald-700">
                            Invoice Lunas
                        </p>
                        <p class="mt-2 text-sm text-emerald-600">
                            Seluruh pembayaran telah diterima.
                        </p>
                    </div>
                </section>
            </div>
            <DocumentEditHistory title="Riwayat Perubahan Invoice" :entries="editHistory" />
        </main>
        <RegisterClientModal v-if="showClientModal" :open="showClientModal" :source-invoice-id="invoice.id" :client="job" @close="showClientModal = false" />
        <Teleport to="body">
            <div v-if="previewProof" role="dialog" aria-modal="true" aria-label="Pratinjau bukti pembayaran" class="fixed inset-0 z-[100] flex items-center justify-center bg-black/70 p-4" @click.self="previewProof = null" @keydown.esc="previewProof = null">
                <div class="flex max-h-[90vh] w-full max-w-3xl flex-col overflow-hidden rounded-2xl bg-white shadow-xl">
                    <div class="flex items-center justify-between gap-4 border-b p-4">
                        <p class="min-w-0 break-all text-sm font-bold">{{ previewProof.name }}</p>
                        <button type="button" @click="previewProof = null" aria-label="Tutup pratinjau" class="rounded-lg p-2 hover:bg-slate-100"><X class="h-5 w-5" /></button>
                    </div>
                    <div class="min-h-0 overflow-auto bg-slate-100 p-4"><img :src="previewProof.url" :alt="previewProof.name" class="mx-auto max-h-[70vh] max-w-full object-contain" /></div>
                </div>
            </div>
        </Teleport>
    </AppLayout>
    <Teleport to="body">
        <div v-if="workDialog" class="fixed inset-0 z-50 grid place-items-center bg-slate-950/40 p-4">
            <form role="dialog" aria-modal="true" aria-labelledby="work-status-title" class="w-full max-w-md rounded-2xl border border-[#c8ad7f] bg-[#fffcf6] p-6 shadow-2xl" @submit.prevent="submitWorkStatus">
                <h2 id="work-status-title" class="text-lg font-black">Ubah status pengerjaan</h2>
                <p class="mt-2 text-sm text-slate-600">Status pengerjaan terpisah dari status pembayaran. Alasan perubahan akan tersimpan di riwayat invoice.</p>
                <label class="mt-4 block text-sm font-bold">Status
                    <select v-model="workStatusChoice" class="mt-2 block w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm font-normal">
                        <option v-for="status in workStatuses" :key="status" :value="status">{{ status }}</option>
                    </select>
                </label>
                <label class="mt-4 block text-sm font-bold">Alasan perubahan
                    <textarea v-model="workReason" rows="3" maxlength="2000" required class="mt-2 block w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm font-normal" placeholder="Contoh: menunggu berkas dari BPN"></textarea>
                </label>
                <p v-if="workError" role="alert" class="mt-2 text-sm font-semibold text-rose-700">{{ workError }}</p>
                <div class="mt-5 flex flex-wrap justify-end gap-3">
                    <button type="button" :disabled="workBusy" class="min-h-11 rounded-xl border border-stone-300 bg-white px-4 text-sm font-bold disabled:opacity-50" @click="workDialog = false">Batal</button>
                    <button type="submit" :disabled="workBusy" class="min-h-11 rounded-xl bg-[#C99A3D] px-5 text-sm font-bold text-white disabled:opacity-50">{{ workBusy ? 'Menyimpan...' : 'Simpan status' }}</button>
                </div>
            </form>
        </div>
        <div v-if="cancelDialog" class="fixed inset-0 z-50 grid place-items-center bg-slate-950/40 p-4">
            <form role="dialog" aria-modal="true" aria-labelledby="cancel-invoice-title" class="w-full max-w-md rounded-2xl border border-rose-200 bg-white p-6 shadow-2xl" @submit.prevent="submitCancelInvoice">
                <h2 id="cancel-invoice-title" class="text-lg font-black text-rose-700">Batalkan Invoice</h2>
                <p class="mt-2 text-sm text-slate-600">Quotation ikut dibatalkan. Pinalti dicatat sebagai pemasukan, dan sisa pembayaran dicatat sebagai pengeluaran (dikembalikan ke client).</p>
                <div class="mt-4 rounded-xl border border-slate-200 bg-slate-50 p-3 text-sm">
                    <div class="flex justify-between"><span class="text-slate-500">Total sudah dibayar</span><span class="font-bold">{{ money(cancelPaid) }}</span></div>
                    <div class="flex justify-between"><span class="text-slate-500">Pinalti</span><span class="font-bold">- {{ money(cancelPenalty || 0) }}</span></div>
                    <div class="mt-2 flex justify-between border-t border-slate-200 pt-2"><span class="font-bold">Dikembalikan ke client</span><span class="font-black text-rose-700">{{ money(cancelRefund) }}</span></div>
                </div>
                <label class="mt-4 block text-sm font-bold">Jumlah pinalti (Rp)
                    <CurrencyInput v-model="cancelPenalty" empty-as="zero" class="mt-2 block h-11 w-full rounded-xl border border-slate-200 bg-white px-3 text-sm font-normal" aria-label="Jumlah pinalti" />
                </label>
                <label class="mt-4 block text-sm font-bold">Alasan pembatalan
                    <textarea v-model="cancelReason" rows="3" maxlength="2000" required class="mt-2 block w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm font-normal" placeholder="Contoh: client membatalkan proses"></textarea>
                </label>
                <p v-if="cancelError" role="alert" class="mt-2 text-sm font-semibold text-rose-700">{{ cancelError }}</p>
                <div class="mt-5 flex flex-wrap justify-end gap-3">
                    <button type="button" :disabled="cancelBusy" class="min-h-11 rounded-xl border border-stone-300 bg-white px-4 text-sm font-bold disabled:opacity-50" @click="cancelDialog = false">Tutup</button>
                    <button type="submit" :disabled="cancelBusy" class="min-h-11 rounded-xl bg-rose-600 px-5 text-sm font-bold text-white disabled:opacity-50">{{ cancelBusy ? 'Membatalkan...' : 'Batalkan Invoice' }}</button>
                </div>
            </form>
        </div>
        <div v-if="returnDialog" class="fixed inset-0 z-50 grid place-items-center bg-slate-950/40 p-4">
            <form role="dialog" aria-modal="true" aria-labelledby="return-invoice-title" class="w-full max-w-md rounded-2xl border border-[#c8ad7f] bg-[#fffcf6] p-6 shadow-2xl" @submit.prevent="submitReturn">
                <h2 id="return-invoice-title" class="text-lg font-black">Kembalikan ke Quotation</h2>
                <p class="mt-2 text-sm text-slate-600">Invoice dipindahkan ke Trash selama 30 hari dan status quotation kembali Diterbitkan. Tulis alasannya; alasan ini akan tersimpan di riwayat invoice.</p>
                <label class="mt-4 block text-sm font-bold">Alasan pengembalian
                    <textarea v-model="returnReason" rows="4" maxlength="2000" required class="mt-2 block w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm font-normal" placeholder="Contoh: salah nominal, client minta revisi item" aria-describedby="return-reason-error"></textarea>
                </label>
                <p v-if="returnError" id="return-reason-error" role="alert" class="mt-2 text-sm font-semibold text-rose-700">{{ returnError }}</p>
                <div class="mt-5 flex flex-wrap justify-end gap-3">
                    <button type="button" :disabled="returnBusy" class="min-h-11 rounded-xl border border-stone-300 bg-white px-4 text-sm font-bold disabled:opacity-50" @click="returnDialog = false">Batal</button>
                    <button type="submit" :disabled="returnBusy" class="min-h-11 rounded-xl bg-rose-600 px-5 text-sm font-bold text-white disabled:opacity-50">{{ returnBusy ? 'Memproses...' : 'Kembalikan' }}</button>
                </div>
            </form>
        </div>
    </Teleport>
</template>
