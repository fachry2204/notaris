<script setup lang="ts">
import { computed } from "vue";
import { Head, usePage } from "@inertiajs/vue3";
import PrintFooter from "@/Components/PrintFooter.vue";

const props = defineProps<{
    receipt: { receipt_number: string; receipt_date: string; submitter: string; receiver: string; description: string | null };
    items: { id: number; name: string; file_name: string | null }[];
    settings?: any;
    verificationUrl: string;
}>();
const page = usePage();
const branding = computed(() => (page.props.branding || {}) as { officeName?: string; officeAddress?: string });

const notarisName = computed(
    () => props.settings?.officeName || "SALFA NOVIA ROZA, S.H., M.Kn",
);
const notarisRole = computed(
    () => props.settings?.officeTitle || "Notaris, PPAT, NPAK, Notaris Pasar Modal Jakarta Selatan",
);
const notarisSk = computed(
    () =>
        props.settings?.officeSk ||
        "SK. MENTERI HUKUM DAN HAK ASASI MANUSIA RI NOMOR : AHU-00081.AH.02.02. TAHUN 2024 TANGGAL 30 Oktober 2024",
);
const officeAddress = computed(
    () =>
        branding.value.officeAddress || "",
);
const officePhone = computed(
    () => props.settings?.officePhone || "0822-4114-5758",
);
const officeEmail = computed(
    () => props.settings?.officeEmail || "kantornotarissnr@gmail.com",
);

const printedAtDate = computed(() => {
    const formatted = new Intl.DateTimeFormat("id-ID", {
        day: "numeric",
        month: "long",
        year: "numeric",
        hour: "2-digit",
        minute: "2-digit",
        timeZone: "Asia/Jakarta",
    }).format(new Date());
    return `${formatted} WIB`;
});

const formatDateOnly = (dateStr: string) => {
    if (!dateStr) return "-";
    const d = new Date(dateStr);
    return new Intl.DateTimeFormat("id-ID", {
        day: "numeric",
        month: "long",
        year: "numeric",
        timeZone: "Asia/Jakarta",
    }).format(d);
};

</script>

<template>
    <Head :title="`Tanda Terima ${receipt.receipt_number}`" />
    <div class="min-h-screen bg-slate-100 p-4 sm:p-8 print:min-h-0 print:bg-white print:p-0">
        <main class="receipt-print mx-auto max-w-4xl bg-white p-8 sm:p-12 shadow-sm rounded-xl print:p-0 print:shadow-none print:rounded-none">
            <!-- KOP SURAT NOTARIS -->
            <div class="border-b-4 border-double border-slate-900 pb-4 text-center space-y-0.5 font-serif text-slate-900 leading-tight">
                <h1 class="text-xl sm:text-2xl font-bold uppercase tracking-wide">
                    {{ branding.officeName || "Kantor Notaris" }}
                </h1>
                <p class="text-sm font-bold pt-0.5">
                    {{ notarisRole }}
                </p>
                <p class="text-[11px] font-bold tracking-tight uppercase pt-0.5 max-w-2xl mx-auto">
                    SK. MENTERI HUKUM DAN HAK ASASI MANUSIA RI NOMOR : AHU-00081.AH.02.02.
                </p>
                <p class="text-[11px] font-bold tracking-tight uppercase max-w-2xl mx-auto">
                    TAHUN 2024 TANGGAL 30 Oktober 2024
                </p>
                <p v-if="officeAddress" class="whitespace-pre-line text-xs pt-1">{{ officeAddress }}</p>
                <p class="text-xs font-medium pt-0.5">
                    Telp. {{ officePhone }} Email : {{ officeEmail }}
                </p>
                <p class="text-xs font-medium text-blue-800 underline">
                    
                </p>
            </div>

            <!-- JUDUL DOKUMEN -->
            <div class="mt-6 text-center print:mt-3">
                <h2 class="text-lg font-black uppercase tracking-wider text-slate-900 font-serif underline decoration-2 underline-offset-4">
                    TANDA TERIMA
                </h2>
                <p class="mt-1 text-xs font-mono font-bold text-slate-600">
                    Nomor: <span class="text-slate-900 bg-slate-100 px-2 py-0.5 rounded">{{ receipt.receipt_number }}</span>
                </p>
            </div>

            <!-- STATEMENT PENYERAHAN -->
            <div class="mt-6 rounded-xl border border-slate-200 bg-slate-50/60 p-4 text-xs leading-relaxed space-y-2 text-slate-800 print:mt-3 print:p-2">
                <p class="font-medium">Telah diterima dokumen sebagaimana tercantum di bawah ini:</p>
                <div class="grid grid-cols-1 sm:grid-cols-[140px_1fr] gap-x-2 gap-y-1 pl-3 font-semibold">
                    <span class="text-slate-500">Tanggal</span>
                    <span class="text-slate-900 font-bold">: {{ formatDateOnly(receipt.receipt_date) }}</span>

                    <span class="text-slate-500">Yang Menyerahkan</span>
                    <span>: {{ receipt.submitter }}</span>

                    <span class="text-slate-500">Yang Menerima</span>
                    <span>: {{ receipt.receiver }}</span>

                    <template v-if="receipt.description">
                        <span class="text-slate-500">Keterangan</span>
                        <span class="whitespace-pre-line">: {{ receipt.description }}</span>
                    </template>
                </div>
            </div>

            <!-- TABEL DOKUMEN -->
            <div class="mt-6 space-y-2 print:mt-3">
                <h3 class="text-xs font-black uppercase tracking-wider text-slate-700 border-b pb-1">
                    Daftar Dokumen yang Diserahkan
                </h3>
                <div class="overflow-hidden rounded-xl border border-slate-200 print:overflow-visible">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-100/80 border-b border-slate-200">
                            <tr class="font-bold uppercase text-[10px] text-slate-600">
                                <th class="w-10 px-3 py-2 text-center">No.</th>
                                <th class="px-3 py-2">Nama Dokumen</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="(item, idx) in items" :key="item.id">
                                <td class="px-3 py-2 text-center font-bold text-slate-400">{{ idx + 1 }}</td>
                                <td class="px-3 py-2 font-bold text-slate-800">{{ item.name }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- TANDA TANGAN -->
            <div class="receipt-signatures mt-12 grid grid-cols-2 gap-12 text-center text-xs font-medium print:mt-5">
                <div>
                    <p class="invisible" aria-hidden="true">&nbsp;</p>
                    <p class="font-bold text-slate-700">Penerima,</p>
                    <div class="h-24 print:h-16"></div>
                    <p class="border-t border-slate-300 pt-1 font-bold text-slate-900">{{ receipt.receiver }}</p>
                </div>
                <div>
                    <p class="text-slate-700">Jakarta Selatan, {{ formatDateOnly(receipt.receipt_date) }}</p>
                    <p class="font-bold text-slate-700">Penyerah,</p>
                    <div class="h-24 print:h-16"></div>
                    <p class="border-t border-slate-300 pt-1 font-bold text-slate-900">{{ receipt.submitter }}</p>
                </div>
            </div>

            <!-- FOOTER SYSTEM INFORMASI NOTARIS -->
            <div class="mt-10 pt-3 border-t border-slate-300 flex flex-wrap items-center justify-between text-[10px] text-slate-500 font-serif gap-2 print:mt-4 print:pt-1">
                <span>Tanggal Cetak : {{ printedAtDate }}</span>
            </div>
            <PrintFooter :verification-url="verificationUrl" />

            <!-- FLOATING PRINT BUTTON -->
            <button
                onclick="window.print()"
                class="fixed bottom-6 right-6 inline-flex items-center gap-2 rounded-xl bg-slate-900 px-5 py-3 font-bold text-white shadow-xl transition hover:bg-slate-800 active:scale-95 print:hidden cursor-pointer"
            >
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/>
                </svg>
                <span>Cetak Tanda Terima</span>
            </button>
        </main>
    </div>
</template>

<style>
@media print {
    @page {
        size: A4 portrait;
        margin: 12mm 15mm;
    }
    body {
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
        background-color: white !important;
    }
    .receipt-print tr, .receipt-signatures, .receipt-print footer {
        break-inside: avoid;
    }
    .receipt-print footer {
        margin-top: 0.5rem;
        padding-top: 0.25rem;
    }
    .receipt-print footer img {
        width: 70px;
        height: 70px;
    }
}
</style>
