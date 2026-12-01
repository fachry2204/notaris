<script setup lang="ts">
import { Head, router, usePage } from "@inertiajs/vue3";
import { computed, ref, watch } from "vue";
import PrintFooter from "@/Components/PrintFooter.vue";
import DocumentTextBox from "@/Components/DocumentTextBox.vue";
import Icon3D from "@/Components/Icon3D.vue";
import DocumentVerificationQr from "@/Components/DocumentVerificationQr.vue";
import PrintBodyFrame from "@/Components/PrintBodyFrame.vue";
import DocumentLanguageSwitch from "@/Components/DocumentLanguageSwitch.vue";
import { docDate, docMoney, docText, initialDocLang, translateDoc, type DocLang, type DocTranslations } from "@/Utils/documentLanguage";

const props = defineProps<{ quotation: any; items: any[]; translations?: DocTranslations; verificationUrl: string; finance?: { bankName?: string; accountNumber?: string; accountName?: string } }>();
const hasBank = computed(() => Boolean(props.finance && (props.finance.bankName || props.finance.accountNumber || props.finance.accountName)));
const branding = computed(() => (usePage().props.branding || {}) as { officeName?: string; officeAddress?: string; officePhone?: string; logoUrl?: string | null });
// Bahasa label dokumen: ?lang=en dari alamat (mis. unduh PDF), atau dipilih lewat pemilih bahasa di halaman.
const lang = ref<DocLang>(initialDocLang(usePage().url));
const t = computed(() => docText(lang.value));
const money = (value: any) => docMoney(lang.value, value);
const date = (value: any) => docDate(lang.value, value);
const tr = (value: any) => translateDoc(props.translations, lang.value, value);
// Pemilih bahasa di halaman: saat beralih ke English tanpa ?lang=en, minta terjemahan ke server (sekali).
watch(lang, (value) => {
    if (value === "en" && !Object.keys(props.translations || {}).length) router.reload({ only: ["translations"], data: { lang: "en" } });
});
</script>

<template>
    <Head :title="quotation.quotationNumber" />
    <main class="quotation-print-document repeated-print-document mx-auto min-h-screen max-w-4xl bg-white p-10 text-slate-900">
        <header data-pdf-header data-print-columns="minmax(0, 1fr) auto" class="grid grid-cols-[auto_1fr] items-start gap-4 border-b-2 border-pink-500 pb-6 sm:grid-cols-[minmax(0,1fr)_auto]">
            <div class="col-span-2 flex min-w-0 items-start gap-4 sm:col-span-1">
                <img v-if="branding.logoUrl" :src="branding.logoUrl" :alt="`Logo ${branding.officeName || 'kantor'}`" class="h-16 w-16 shrink-0 object-contain" />
                <div>
                <p
                    class="text-xs font-black uppercase tracking-[0.2em] text-pink-600"
                >
                    {{ branding.officeName || "Kantor Notaris" }}
                </p>
                <p v-if="branding.officeAddress" class="mt-2 max-w-md whitespace-pre-line text-sm text-slate-600">{{ branding.officeAddress }}</p>
                </div>
            </div>
            <div class="shrink-0 text-right">
                <p class="font-mono font-black text-pink-600">
                    {{ quotation.quotationNumber }}
                </p>
                <p class="mt-1 text-sm">{{ date(quotation.quotationDate) }}</p>
            </div>
        </header>
        <PrintBodyFrame>
        <section class="mt-2 grid grid-cols-2 items-start gap-x-6 gap-y-4 sm:grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)]">
        <div class="col-span-2 text-center sm:col-span-1 sm:col-start-2 sm:row-start-1" data-quotation-title>
            <h1 class="text-xl font-black">{{ t.quotation }}</h1>
            <p class="mt-1 text-sm text-slate-500">{{ t.priceOffer }}</p>
        </div>
            <div class="min-w-0 break-words sm:col-start-1 sm:row-start-1" data-quotation-recipient>
                <p
                    class="text-xs font-black uppercase tracking-wider text-slate-400"
                >
                    {{ t.to }}
                </p>
                <h2 class="mt-2 text-sm font-black">
                    {{ quotation.clientName }}
                </h2>
                <p class="mt-1 whitespace-pre-line text-sm text-slate-600">
                    {{ quotation.clientAddress }}
                </p>
            </div>
            <div class="min-w-0 break-words text-right sm:col-start-3 sm:row-start-1" data-quotation-pic>
                <p
                    class="text-xs font-black uppercase tracking-wider text-slate-400"
                >
                    {{ t.quotationPic }}
                </p>
                <h2 class="mt-2 text-xs font-black">{{ quotation.picName }}</h2>
                <p class="text-sm text-slate-600">
                    {{ branding.officePhone }}
                </p>
            </div>
        </section>
        <h2 class="mt-8 text-xs font-black">{{ tr(quotation.subject) }}</h2>
        <div class="mt-5 overflow-x-auto">
        <table class="document-items-table quotation-items-table w-full text-left text-xs">
            <thead class="bg-slate-100 text-xs uppercase text-slate-500">
                <tr>
                    <th class="p-3">{{ t.no }}</th>
                    <th>{{ t.description }}</th>
                    <th>{{ t.qty }}</th>
                    <th>{{ t.unitPrice }}</th>
                    <th class="pr-3 text-right">{{ t.amount }}</th>
                </tr>
            </thead>
            <tbody>
                <tr
                    v-for="(item, index) in items"
                    :key="item.id"
                    class="border-b"
                >
                    <td class="p-3">{{ index + 1 }}</td>
                    <td class="font-bold">{{ tr(item.description) }}</td>
                    <td>{{ Number(item.quantity) }} {{ item.unit }}</td>
                    <td>{{ money(item.unitPrice) }}</td>
                    <td class="pr-3 text-right font-bold">
                        {{ money(item.total) }}
                    </td>
                </tr>
            </tbody>
        </table>
        </div>
        <div class="quotation-tail mt-6 flex flex-col gap-5">
            <div class="quotation-closing-row grid grid-cols-1 items-start gap-5 sm:grid-cols-[minmax(0,1fr)_16rem]">
            <div class="flex min-w-0 flex-col gap-5">
                <DocumentTextBox v-if="quotation.notes" :title="t.notes" :value="tr(quotation.notes)" />
                <DocumentTextBox v-if="quotation.terms" :title="t.terms" :value="tr(quotation.terms)" />
            </div>
            <div class="quotation-totals flex w-full min-w-0 flex-col gap-4">
                <dl class="w-full space-y-2 text-sm">
                    <div class="flex justify-between">
                        <dt>{{ t.subtotal }}</dt>
                        <dd class="font-bold">{{ money(quotation.subtotal) }}</dd>
                    </div>
                    <div class="flex justify-between">
                        <dt>{{ t.discount }}</dt>
                        <dd class="font-bold">- {{ money(quotation.discount) }}</dd>
                    </div>
                    <div class="flex justify-between">
                        <dt>{{ t.tax }} ({{ Number(quotation.taxPercent) }}%)</dt>
                        <dd class="font-bold">{{ money(quotation.taxAmount) }}</dd>
                    </div>
                    <div class="flex justify-between border-t-2 pt-3 text-base">
                        <dt class="font-black">{{ t.totalQuotation }}</dt>
                        <dd class="font-black text-pink-600">
                            {{ money(quotation.grandTotal) }}
                        </dd>
                    </div>
                </dl>
                <section v-if="hasBank" class="quotation-bank w-full break-words rounded-xl border p-3 text-xs">
                    <h4 class="font-black">{{ t.paymentAccount }}</h4>
                    <div class="mt-2 space-y-2">
                        <div><p class="text-slate-500">{{ t.bank }}</p><p class="font-bold">{{ finance?.bankName || "-" }}</p></div>
                        <div><p class="text-slate-500">{{ t.accountNumber }}</p><p class="font-bold">{{ finance?.accountNumber || "-" }}</p></div>
                        <div><p class="text-slate-500">{{ t.accountName }}</p><p class="font-bold">{{ finance?.accountName || "-" }}</p></div>
                    </div>
                </section>
            </div>
            </div>
        </div>
        <div class="document-signoff mt-8 flex justify-end">
            <div class="w-full max-w-60 text-center text-xs">
                <DocumentVerificationQr :verification-url="verificationUrl" compact class="signature-qr" />
                <p>{{ t.regards }}</p>
                <div class="h-8" aria-hidden="true"></div>
                <p class="border-t pt-2 font-black">{{ quotation.picName }}</p>
                <p class="text-xs text-slate-500">{{ t.quotationPic }}</p>
            </div>
        </div>
        </PrintBodyFrame>
        <PrintFooter data-pdf-footer :verification-url="verificationUrl" :office-name="branding.officeName" :show-verification="false" :printed-label="t.printedVia" class="document-footer" />
        <DocumentLanguageSwitch v-model="lang" :label="t.language" />
        <button
            type="button"
            onclick="window.print()"
            class="print:hidden fixed bottom-6 right-6 inline-flex h-12 items-center gap-3 rounded-xl bg-gradient-to-b from-emerald-500 to-emerald-700 px-5 font-black text-white shadow-lg shadow-emerald-900/20 transition hover:brightness-105"
        >
            <span class="grid h-8 w-8 place-items-center" aria-hidden="true"><Icon3D name="printer" /></span>
            {{ t.printQuotation }}
        </button>

    </main>
</template>

<style scoped>
.document-footer { margin-top: 24px; }
.document-signoff { break-inside: avoid; }
.signature-qr { margin: 0 auto 8px; }
.quotation-totals, .quotation-bank { break-inside: avoid; }
.quotation-items-table > thead > tr > th,
.quotation-items-table > tbody > tr > td { padding: 4px 8px; font-size: 11px; line-height: 1.35; vertical-align: middle; }
.quotation-tail :deep(.document-text-box) { break-inside: auto; }
.quotation-closing { display: grid; grid-template-columns: minmax(0, 1fr); align-items: end; gap: 20px; break-inside: avoid; }
@media (min-width: 640px), print { .quotation-closing { grid-template-columns: minmax(0, 1fr) 190px; } }
@media screen {
    .quotation-print-document { display: flex; flex-direction: column; min-height: 297mm; }
    .quotation-print-document .print-body-frame { margin-bottom: 24px; }
    .quotation-print-document .document-footer { margin-top: auto; }
}
</style>
