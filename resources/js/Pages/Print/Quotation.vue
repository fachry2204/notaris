<script setup lang="ts">
import { Head, usePage } from "@inertiajs/vue3";
import { computed } from "vue";
import PrintFooter from "@/Components/PrintFooter.vue";
import DocumentTextBox from "@/Components/DocumentTextBox.vue";
import Icon3D from "@/Components/Icon3D.vue";
import DocumentVerificationQr from "@/Components/DocumentVerificationQr.vue";
import PrintBodyFrame from "@/Components/PrintBodyFrame.vue";

const props = defineProps<{ quotation: any; items: any[]; verificationUrl: string; finance?: { bankName?: string; accountNumber?: string; accountName?: string } }>();
const hasBank = computed(() => Boolean(props.finance && (props.finance.bankName || props.finance.accountNumber || props.finance.accountName)));
const branding = computed(() => (usePage().props.branding || {}) as { officeName?: string; officeAddress?: string; logoUrl?: string | null });
const money = (value: any) =>
    new Intl.NumberFormat("id-ID", {
        style: "currency",
        currency: "IDR",
        maximumFractionDigits: 0,
    }).format(Number(value || 0));
const date = (value: any) =>
    String(value || "").replace(
        /^(\d{4})-(\d{2})-(\d{2}).*$/,
        (_, year, month, day) => `${day}-${month}-${year}`,
    ) || "-";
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
        <div class="print:hidden mb-4 flex justify-end">
            <button
                type="button"
                onclick="window.print()"
                class="inline-flex h-12 items-center gap-3 rounded-xl bg-gradient-to-b from-emerald-500 to-emerald-700 px-5 font-black text-white shadow-lg shadow-emerald-900/20 transition hover:brightness-105"
            >
                <span class="grid h-8 w-8 place-items-center" aria-hidden="true"><Icon3D name="printer" /></span>
                Cetak Quotation
            </button>
        </div>
        <PrintBodyFrame>
        <section class="mt-2 grid grid-cols-2 items-start gap-x-6 gap-y-4 sm:grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)]">
        <div class="col-span-2 text-center sm:col-span-1 sm:col-start-2 sm:row-start-1" data-quotation-title>
            <h1 class="text-3xl font-black">QUOTATION</h1>
            <p class="mt-1 text-sm text-slate-500">Penawaran Harga</p>
        </div>
            <div class="min-w-0 break-words sm:col-start-1 sm:row-start-1" data-quotation-recipient>
                <p
                    class="text-xs font-black uppercase tracking-wider text-slate-400"
                >
                    Kepada
                </p>
                <h2 class="mt-2 text-base font-black">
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
                    PIC Quotation
                </p>
                <h2 class="mt-2 font-black">{{ quotation.picName }}</h2>
                <p class="text-sm text-slate-600">
                    {{ quotation.picPhone || quotation.picEmail }}
                </p>
            </div>
        </section>
        <h2 class="mt-8 text-base font-black">{{ quotation.subject }}</h2>
        <div class="mt-5 overflow-x-auto">
        <table class="document-items-table w-full text-left text-sm">
            <thead class="bg-slate-100 text-xs uppercase text-slate-500">
                <tr>
                    <th class="p-3">No.</th>
                    <th>Deskripsi</th>
                    <th>Qty</th>
                    <th>Harga</th>
                    <th class="pr-3 text-right">Jumlah</th>
                </tr>
            </thead>
            <tbody>
                <tr
                    v-for="(item, index) in items"
                    :key="item.id"
                    class="border-b"
                >
                    <td class="p-3">{{ index + 1 }}</td>
                    <td class="font-bold">{{ item.description }}</td>
                    <td>{{ Number(item.quantity) }} {{ item.unit }}</td>
                    <td>{{ money(item.unitPrice) }}</td>
                    <td class="pr-3 text-right font-bold">
                        {{ money(item.total) }}
                    </td>
                </tr>
            </tbody>
        </table>
        </div>
        <div
            class="mt-6 grid grid-cols-1 items-start gap-5 sm:grid-cols-[minmax(0,1fr)_16rem]"
        >
            <div class="flex w-full min-w-0 flex-col gap-5">
                <DocumentTextBox v-if="quotation.notes" title="Catatan" :value="quotation.notes" />
                <DocumentTextBox v-if="quotation.terms" title="Syarat dan Ketentuan" :value="quotation.terms" />
                <template v-if="hasBank && !quotation.notes">
    <section class="quotation-bank w-full break-words rounded-xl border p-3 text-xs">
            <h4 class="font-black">Rekening Pembayaran</h4>
            <div class="mt-2 space-y-2">
                <div><p class="text-slate-500">Bank</p><p class="font-bold">{{ finance?.bankName || "-" }}</p></div>
                <div><p class="text-slate-500">Nomor Rekening</p><p class="font-bold">{{ finance?.accountNumber || "-" }}</p></div>
                <div><p class="text-slate-500">Atas Nama</p><p class="font-bold">{{ finance?.accountName || "-" }}</p></div>
            </div>
        </section>
                </template>
            </div>
            <div class="flex w-full min-w-0 flex-col gap-4">
                <dl class="w-full space-y-2 text-sm">
                    <div class="flex justify-between">
                        <dt>Subtotal</dt>
                        <dd class="font-bold">{{ money(quotation.subtotal) }}</dd>
                    </div>
                    <div class="flex justify-between">
                        <dt>Diskon</dt>
                        <dd class="font-bold">- {{ money(quotation.discount) }}</dd>
                    </div>
                    <div class="flex justify-between">
                        <dt>Pajak ({{ Number(quotation.taxPercent) }}%)</dt>
                        <dd class="font-bold">{{ money(quotation.taxAmount) }}</dd>
                    </div>
                    <div class="flex justify-between border-t-2 pt-3 text-lg">
                        <dt class="font-black">Total Penawaran</dt>
                        <dd class="font-black text-pink-600">
                            {{ money(quotation.grandTotal) }}
                        </dd>
                    </div>
                </dl>
                <section v-if="hasBank && quotation.notes" class="quotation-bank w-full break-words rounded-xl border p-3 text-xs">
        <h4 class="font-black">Rekening Pembayaran</h4>
        <div class="mt-2 space-y-2">
            <div><p class="text-slate-500">Bank</p><p class="font-bold">{{ finance?.bankName || "-" }}</p></div>
            <div><p class="text-slate-500">Nomor Rekening</p><p class="font-bold">{{ finance?.accountNumber || "-" }}</p></div>
            <div><p class="text-slate-500">Atas Nama</p><p class="font-bold">{{ finance?.accountName || "-" }}</p></div>
        </div>
    </section>
            </div>
        </div>
        </PrintBodyFrame>
        <div class="document-signoff mb-6 mt-auto flex justify-end">
            <div class="w-full max-w-60 text-center text-xs">
                <DocumentVerificationQr :verification-url="verificationUrl" compact class="signature-qr" />
                <p>Hormat kami,</p>
                <div class="h-8" aria-hidden="true"></div>
                <p class="border-t pt-2 font-black">{{ quotation.picName }}</p>
                <p class="text-xs text-slate-500">PIC Quotation</p>
            </div>
        </div>
        <PrintFooter data-pdf-footer :verification-url="verificationUrl" :office-name="branding.officeName" :show-verification="false" class="document-footer" />

    </main>
</template>

<style scoped>
.document-footer { margin-top: 24px; }
.document-signoff { break-inside: avoid; }
.signature-qr { margin: 0 auto 8px; }
.quotation-closing { display: grid; grid-template-columns: minmax(0, 1fr); align-items: end; gap: 20px; break-inside: avoid; }
@media (min-width: 640px), print { .quotation-closing { grid-template-columns: minmax(0, 1fr) 190px; } }
@media screen {
    .quotation-print-document { display: flex; flex-direction: column; min-height: 297mm; }
    .quotation-print-document .print-body-frame { margin-bottom: 24px; }
    .quotation-print-document .document-footer { margin-top: auto; }
}
</style>
