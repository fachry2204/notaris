<script setup lang="ts">
import { computed } from "vue";
import { Head, usePage } from "@inertiajs/vue3";
import PrintFooter from "@/Components/PrintFooter.vue";
import { docDate } from "@/Utils/documentLanguage";

defineProps<{
    receipt: { receipt_number: string; receipt_date: string; submitter: string; receiver: string; description: string | null };
    items: { id: number; name: string; file_name: string | null }[];
    settings?: any;
    verificationUrl: string;
}>();
const page = usePage();
const branding = computed(() => (page.props.branding || {}) as { officeName?: string; officeAddress?: string; officePhone?: string; logoUrl?: string | null });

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
            <!-- KOP: sama dengan kop Quotation -->
            <header class="grid grid-cols-[minmax(0,1fr)_auto] items-start gap-4 border-b-2 border-pink-500 pb-6">
                <div class="flex min-w-0 items-start gap-4">
                    <img v-if="branding.logoUrl" :src="branding.logoUrl" :alt="`Logo ${branding.officeName || 'kantor'}`" class="h-16 w-16 shrink-0 object-contain" />
                    <div>
                        <p class="text-xs font-black uppercase tracking-[0.2em] text-pink-600">{{ branding.officeName || "Kantor Notaris" }}</p>
                        <p v-if="branding.officeAddress" class="mt-2 max-w-md whitespace-pre-line text-sm text-slate-600">{{ branding.officeAddress }}</p>
                        <p v-if="branding.officePhone" class="mt-1 text-sm text-slate-600">Telp. {{ branding.officePhone }}</p>
                    </div>
                </div>
                <div class="shrink-0 text-right">
                    <p class="font-mono font-black text-pink-600">{{ receipt.receipt_number }}</p>
                    <p class="mt-1 text-sm">{{ docDate("id", receipt.receipt_date) }}</p>
                </div>
            </header>

            <!-- JUDUL DOKUMEN -->
            <div class="mt-6 text-center print:mt-3">
                <h2 class="text-lg font-black uppercase tracking-wider text-slate-900 font-serif underline decoration-2 underline-offset-4">
                    TANDA TERIMA
                </h2>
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
                    <p class="font-bold text-slate-700">Yang Menerima,</p>
                    <div class="h-24 print:h-16"></div>
                    <p class="border-t border-slate-300 pt-1 font-bold text-slate-900">{{ receipt.receiver }}</p>
                </div>
                <div>
                    <p class="text-slate-700">Jakarta Selatan, {{ formatDateOnly(receipt.receipt_date) }}</p>
                    <p class="font-bold text-slate-700">Yang Menyerahkan,</p>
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
