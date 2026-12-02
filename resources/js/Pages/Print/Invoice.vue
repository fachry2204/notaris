<script setup lang="ts">
import { Head, usePage } from "@inertiajs/vue3";
import { computed, ref } from "vue";
import PrintFooter from "@/Components/PrintFooter.vue";
import DocumentTextBox from "@/Components/DocumentTextBox.vue";
import DocumentVerificationQr from "@/Components/DocumentVerificationQr.vue";
import Icon3D from "@/Components/Icon3D.vue";
import PrintBodyFrame from "@/Components/PrintBodyFrame.vue";
import DocumentLanguageSwitch from "@/Components/DocumentLanguageSwitch.vue";
import { docDate, docMoney, docText, initialDocLang, readTemporaryTranslations, translateDoc, type DocLang } from "@/Utils/documentLanguage";
import { invoiceTerms } from "@/Utils/documentTerms";

const page = usePage();
const branding = computed(() => (page.props.branding || {}) as {
    officeName?: string;
    officeAddress?: string;
    logoUrl?: string | null;
});

const props = defineProps<{
    verificationUrl: string;
    invoice: any;
    job: any;
    terms: string;
    items: any[];
    payments: any[];
    finance: {
        bankName?: string;
        accountNumber?: string;
        accountName?: string;
        showAccount?: boolean;
    };
}>();
const paymentHistory = computed(() => props.payments
    .filter((payment) => payment.type === "INCOME")
    .slice()
    .sort((a, b) => String(a.date || "").localeCompare(String(b.date || ""))
        || String(a.createdAt || "").localeCompare(String(b.createdAt || ""))
        || String(a.id).localeCompare(String(b.id))));
const totalPaid = computed(() => paymentHistory.value.reduce((sum, payment) => sum + Number(payment.amount || 0), 0));
const remainingPayment = computed(() => Math.max(0, Number(props.invoice.amount || 0) - totalPaid.value));
// Bahasa label dokumen: ?lang=en dari alamat (mis. unduh PDF), atau dipilih lewat pemilih bahasa di halaman.
const lang = ref<DocLang>(initialDocLang(page.url));
const t = computed(() => docText(lang.value));
const money = (value: any) => docMoney(lang.value, value);
const date = (value: any) => docDate(lang.value, value);
// Rincian subtotal/diskon/pajak hanya tampil bila invoice punya diskon atau pajak.
const showBreakdown = computed(() => props.invoice.subtotal !== null && props.invoice.subtotal !== undefined && (Number(props.invoice.discount) > 0 || Number(props.invoice.taxAmount) > 0));
// Terjemahan isian (judul, deskripsi, syarat) yang diisi pengguna saat cetak/unduh; hanya sementara di browser.
const translations = readTemporaryTranslations(page.url);
const tr = (value: any) => translateDoc(translations, lang.value, value);
</script>

<template>
    <Head :title="invoice.invoiceNumber" />
    <main class="repeated-print-document mx-auto max-w-4xl bg-white p-10 text-slate-900">
        <header data-pdf-header data-print-columns="minmax(0, 1fr) auto" class="grid grid-cols-[auto_1fr] items-start gap-4 border-b-2 pb-6 sm:grid-cols-[minmax(0,1fr)_auto]">
            <div class="col-span-2 min-w-0 sm:col-span-1">
                <div class="flex items-start gap-4">
                    <img v-if="branding.logoUrl" :src="branding.logoUrl" :alt="`Logo ${branding.officeName || 'kantor'}`" class="h-16 w-16 shrink-0 object-contain" />
                    <div class="min-w-0">
                        <p class="text-xs font-black uppercase tracking-[0.2em] text-pink-600">
                            {{ branding.officeName || "Kantor Notaris" }}
                        </p>
                        <p v-if="branding.officeAddress" class="mt-2 max-w-md whitespace-pre-line text-sm text-slate-600">
                            {{ branding.officeAddress }}
                        </p>
                    </div>
                </div>
            </div>
            <div class="shrink-0 text-right" data-invoice-source>
                <p class="text-xs text-slate-500">{{ invoice.quotationId ? t.quotationFile : t.file }}</p>
                <p class="mt-1 font-mono font-bold">{{ job?.trackingCode || '-' }}</p>
            </div>
        </header>
        <PrintBodyFrame>
        <section class="mt-2 grid grid-cols-2 items-start gap-x-6 gap-y-4 sm:grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)]">
            <div class="col-span-2 text-center sm:col-span-1 sm:col-start-2 sm:row-start-1">
                <h1 class="text-2xl font-black">{{ t.invoice }}</h1>
                <p class="mt-1 text-sm text-slate-500">{{ t.paymentRequest }}</p>
            </div>
            <div class="min-w-0 break-words sm:col-start-1 sm:row-start-1">
                <p class="text-xs text-slate-500">{{ t.billedTo }}</p>
                <p class="mt-1 font-black">{{ job?.clientName || "-" }}</p>
                <p class="whitespace-pre-line text-sm">{{ job?.clientAddress }}</p>
            </div>
            <div class="min-w-0 break-words text-right sm:col-start-3 sm:row-start-1" data-invoice-number-date>
                <p class="font-mono font-bold">{{ invoice.invoiceNumber }}</p>
                <p class="mt-1 text-sm text-slate-500">{{ date(invoice.date) }}</p>
            </div>
        </section>
        <h2 v-if="job?.title" class="mt-8 text-sm font-black">{{ tr(job.title) }}</h2>
        <div class="mt-5 overflow-x-auto">
        <table class="document-items-table w-full text-left text-xs">
            <thead class="bg-slate-100 text-xs uppercase text-slate-500">
                <tr>
                    <th class="px-3 py-3">{{ t.no }}</th>
                    <th class="px-3 py-3">{{ t.itemDescription }}</th>
                    <th class="px-3 py-3">{{ t.qty }}</th>
                    <th class="px-3 py-3">{{ t.unitPrice }}</th>
                    <th class="px-3 py-3 text-right">{{ t.amount }}</th>
                </tr>
            </thead>
            <tbody>
                <tr
                    v-for="(item, index) in items"
                    :key="item.id"
                    class="border-b"
                >
                    <td class="px-3 py-3">{{ index + 1 }}</td>
                    <td class="px-3 py-3 font-bold">
                        {{ tr(item.description) }}
                    </td>
                    <td class="px-3 py-3">
                        {{ Number(item.quantity) }} {{ item.unit }}
                    </td>
                    <td class="px-3 py-3">{{ money(item.unitPrice) }}</td>
                    <td class="px-3 py-3 text-right font-bold">
                        {{ money(item.total) }}
                    </td>
                </tr>
            </tbody>
        </table>
        </div>
        <section class="invoice-closing mt-3">
        <div class="invoice-conditions space-y-3">
        <DocumentTextBox v-if="invoiceTerms(invoice.description)" :title="t.terms" :value="tr(invoiceTerms(invoice.description))" compact />
                <section
                    v-if="
                        finance.showAccount !== false &&
                        (finance.bankName ||
                        finance.accountNumber ||
                        finance.accountName)
                    "
                    class="invoice-bank break-words rounded-xl border p-3 text-xs"
                >
                    <h4 class="font-black">{{ t.paymentAccount }}</h4>
                    <dl class="mt-2 grid grid-cols-[max-content_minmax(0,1fr)] gap-x-3 gap-y-1">
                        <dt class="text-slate-500">{{ t.bank }}</dt>
                        <dd class="font-bold">{{ finance.bankName || "-" }}</dd>
                        <dt class="text-slate-500">{{ t.accountNumber }}</dt>
                        <dd class="font-bold">
                            {{ finance.accountNumber || "-" }}
                        </dd>
                        <dt class="text-slate-500">{{ t.accountName }}</dt>
                        <dd class="font-bold">
                            {{ finance.accountName || "-" }}
                        </dd>
                    </dl>
                </section>
                <div class="invoice-history-row flex items-start justify-between gap-3">
                    <section class="invoice-history min-w-0 flex-1 break-words rounded-xl border p-3 text-xs">
                        <h4 class="font-black">{{ t.paymentHistory }}</h4>
                        <ol v-if="paymentHistory.length" class="mt-2 space-y-2">
                            <li v-for="payment in paymentHistory" :key="payment.id" class="invoice-payment-entry text-[10px] leading-relaxed">
                                <div class="flex flex-wrap justify-between gap-x-2">
                                    <span>{{ date(payment.date) }}</span>
                                    <strong>{{ money(payment.amount) }}</strong>
                                </div>
                                <p class="break-words text-slate-500">{{ payment.paymentMethod || t.methodMissing }}<span v-if="payment.description"> · {{ payment.description }}</span></p>
                            </li>
                        </ol>
                        <p v-else class="mt-2 text-[10px] text-slate-500">{{ t.noPayments }}</p>
                    </section>
                    <div
                        v-if="invoice.status === 'Lunas'"
                        class="invoice-lunas-stamp pointer-events-none mt-2 shrink-0 -rotate-6 rounded-lg border-[3px] border-double border-red-600 bg-white/80 px-3 py-1 text-base font-black uppercase tracking-[0.2em] text-red-600"
                        role="img"
                                    :aria-label="t.paidStamp"
                    >
                        {{ t.paidStamp }}
                    </div>
                </div>
        </div>
        <div class="invoice-summary-column space-y-5">
            <section class="invoice-payment-summary rounded-xl border p-3 text-xs" :aria-label="t.paymentSummary">
            <dl v-if="showBreakdown" class="mb-2 space-y-1 border-b pb-2">
                <div class="flex flex-wrap justify-between gap-2"><dt>{{ t.subtotal }}</dt><dd class="font-bold">{{ money(invoice.subtotal) }}</dd></div>
                <div v-if="Number(invoice.discount) > 0" class="flex flex-wrap justify-between gap-2"><dt>{{ t.discount }}</dt><dd class="font-bold">- {{ money(invoice.discount) }}</dd></div>
                <div v-if="Number(invoice.taxAmount) > 0" class="flex flex-wrap justify-between gap-2"><dt>{{ t.tax }} ({{ Number(invoice.taxPercent) }}%)</dt><dd class="font-bold">{{ money(invoice.taxAmount) }}</dd></div>
            </dl>
            <dl>
                <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <dt>{{ t.totalInvoice }}</dt>
                    <dd class="text-base font-bold">{{ money(invoice.amount) }}</dd>
                </div>
            </dl>
            <dl class="mt-3 space-y-2 border-t pt-2">
                <div class="flex flex-wrap justify-between gap-2">
                    <dt>{{ t.totalPaid }}</dt><dd class="font-bold">{{ money(totalPaid) }}</dd>
                </div>
                <div class="flex flex-wrap justify-between gap-2 border-t pt-2 font-bold" data-invoice-remaining>
                    <dt>{{ t.balanceDue }}</dt><dd>{{ money(remainingPayment) }}</dd>
                </div>
            </dl>
            </section>
        <div class="document-signoff flex justify-end">
            <div class="w-full max-w-60 text-center text-xs">
                <DocumentVerificationQr :verification-url="verificationUrl" compact class="signature-qr" />
                <p>{{ t.regards }}</p>
                <div class="h-16" aria-hidden="true"></div>
                <p class="border-t pt-2 font-bold">Salfa Novia Roza, S.H., M.Kn.</p>
            </div>
        </div>
        </div>
        </section>
        </PrintBodyFrame>
        <PrintFooter data-pdf-footer :verification-url="verificationUrl" :office-name="branding.officeName" :show-verification="false" :printed-label="t.printedVia" class="document-footer" />
        <DocumentLanguageSwitch v-model="lang" :label="t.language" />
        <button
            type="button"
            onclick="window.print()"
            class="print:hidden fixed bottom-6 right-6 inline-flex h-12 items-center gap-3 rounded-xl bg-gradient-to-b from-emerald-500 to-emerald-700 px-5 font-black text-white shadow-lg shadow-emerald-900/20 transition hover:brightness-105"
        >
            <span class="grid h-8 w-8 place-items-center" aria-hidden="true"><Icon3D name="printer" /></span>
            {{ t.printInvoice }}
        </button>
    </main>
</template>

<style scoped>
.document-footer { margin-top: 24px; }
.document-signoff { break-inside: avoid; }
.invoice-bank { break-inside: avoid; }
.invoice-payment-entry { break-inside: avoid; }
.signature-qr { margin: 0 auto 8px; }
.invoice-closing { display: flex; flex-direction: column; align-items: flex-start; gap: 20px; break-inside: avoid; }
.invoice-conditions, .invoice-summary-column { min-width: 0; width: 100%; }
@media (min-width: 640px), print {
    .invoice-closing { flex-direction: row; }
    .invoice-conditions { flex: 1 1 0; }
    .invoice-summary-column { flex: 0 0 190px; }
}
</style>
