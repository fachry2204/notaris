<script setup lang="ts">
import SmartSelect from "@/Components/SmartSelect.vue";
import { computed, ref } from "vue";
import { Head, Link, useForm } from "@inertiajs/vue3";
import {
    ArrowLeft,
    FileSignature,
    Plus,
    Save,
    Trash2,
    UserCheck,
    UserPlus,
    UserRound,
} from "@lucide/vue";
import AppLayout from "@/Layouts/AppLayout.vue";
import { QUOTATION_TERM_PRESETS } from "@/Utils/documentTerms";
import TaxEstimate from "@/Components/TaxEstimate.vue";
import NjopReceipt from "@/Components/NjopReceipt.vue";
import DocumentTermsField from "@/Components/DocumentTermsField.vue";
import { readTaxEstimate, updateTaxEstimate, updateNjopReceipt } from "@/Utils/taxEstimate";
import CurrencyInput from '@/Components/CurrencyInput.vue';
import ModeToggle from "@/Components/ModeToggle.vue";

const props = defineProps<{
    quotation: any | null;
    items: any[];
    clients: any[];
    staff: any[];
}>();
const today = new Date();
const showTaxEstimate = ref(false);
const showNjopReceipt = ref(false);
const taxEstimateVersion = ref(0);
const notesInput = ref<HTMLTextAreaElement | null>(null);
function addTaxEstimate() {
    form.notes = updateTaxEstimate(form.notes, readTaxEstimate(form.notes));
    taxEstimateVersion.value++;
    showTaxEstimate.value = true;
}
function clearNotes() {
    form.notes = "";
    showTaxEstimate.value = false;
    showNjopReceipt.value = false;
    notesInput.value?.focus();
}
function addNjopReceipt() {
    form.notes = updateNjopReceipt(form.notes, readTaxEstimate(form.notes));
    showNjopReceipt.value = true;
}
const dateValue = (date: Date) => date.toISOString().slice(0, 10);
// Dokumen yang pajaknya dulu diisi nominal dibuka dalam mode Rp, supaya angkanya tidak bergeser karena pembulatan persen.
const taxSource: any = props.quotation;
const taxStored = Number(taxSource?.taxAmount || 0);
const taxableAtLoad = Math.max(0, Number(taxSource?.subtotal || 0) - Number(taxSource?.discount || 0));
const startInAmount = taxStored > 0 && Math.abs(taxableAtLoad * Number(taxSource?.taxPercent || 0) / 100 - taxStored) >= 0.5;
const form = useForm({
    editReason: "",
    clientMode: props.quotation?.clientId ? "existing" : "new",
    clientId: props.quotation?.clientId || "",
    clientName: props.quotation?.clientName || "",
    clientPhone: props.quotation?.clientPhone || "",
    clientEmail: props.quotation?.clientEmail || "",
    clientAddress: props.quotation?.clientAddress || "",
    picUserId: props.quotation?.picUserId || "",
    subject: props.quotation?.subject || "",
    quotationDate:
        props.quotation?.quotationDate?.slice(0, 10) || dateValue(today),
    validUntil: props.quotation?.validUntil?.slice(0, 10) || null,
    status: props.quotation?.status || "Draft",
    discount: Number(props.quotation?.discount || 0),
    discountPercent: null as number | null,
    taxPercent: Number(props.quotation?.taxPercent || 0),
    taxAmount: (startInAmount ? taxStored : null) as number | null,
    notes: (props.quotation?.notes ?? "").replace(/^Kwitansi(?=\s*: Rp )/gm, "Nilai Transaksi"),
    terms: props.quotation
        ? props.quotation.terms ?? ""
        : "",
    items: props.items.length
        ? props.items.map((item) => ({
              description: item.description,
              quantity: Number(item.quantity),
              unit: item.unit,
              unitPrice: Number(item.unitPrice),
          }))
        : [{ description: "", quantity: 1, unit: "item", unitPrice: 0 }],
});
const selectedExistingClient = computed(() =>
    props.clients.find((client) => client.id === form.clientId),
);
const addItem = () =>
    form.items.push({
        description: "",
        quantity: 1,
        unit: "item",
        unitPrice: 0,
    });
const removeItem = (index: number) => {
    if (form.items.length > 1) form.items.splice(index, 1);
};
const subtotal = computed(() =>
    form.items.reduce(
        (sum, item) =>
            sum + Number(item.quantity || 0) * Number(item.unitPrice || 0),
        0,
    ),
);
const discountMode = ref<'percent' | 'amount'>('amount');
const discount = computed(() => discountMode.value === 'percent'
    ? Math.round(subtotal.value * Math.min(100, Math.max(0, Number(form.discountPercent || 0))) / 100 * 100) / 100
    : Math.min(Number(form.discount || 0), subtotal.value));
const discountPercentShown = computed(() => discountMode.value === 'percent'
    ? Number(form.discountPercent || 0)
    : (subtotal.value > 0 ? Math.round(discount.value / subtotal.value * 1000000) / 10000 : 0));
const setDiscountMode = (mode: 'percent' | 'amount') => {
    if (mode === discountMode.value) return;
    if (mode === 'percent') form.discountPercent = discountPercentShown.value;
    else form.discount = discount.value;
    discountMode.value = mode;
};
const taxMode = ref<'percent' | 'amount'>(startInAmount ? 'amount' : 'percent');
const tax = computed(() => {
    const taxable = Math.max(0, subtotal.value - discount.value);
    if (taxMode.value === 'amount') return Math.min(Math.max(0, Number(form.taxAmount || 0)), taxable);
    return taxable * (Number(form.taxPercent || 0) / 100);
});
const taxPercentShown = computed(() => {
    const taxable = Math.max(0, subtotal.value - discount.value);
    return taxMode.value === 'amount' ? (taxable > 0 ? Math.round(tax.value / taxable * 1000000) / 10000 : 0) : Number(form.taxPercent || 0);
});
// Pindah mode membawa nilai yang sedang berlaku, jadi tidak perlu menghitung ulang manual.
const setTaxMode = (mode: 'percent' | 'amount') => {
    if (mode === taxMode.value) return;
    if (mode === 'amount') form.taxAmount = tax.value;
    else form.taxPercent = taxPercentShown.value;
    taxMode.value = mode;
};
form.transform((data) => ({ ...data, taxAmount: taxMode.value === 'amount' ? data.taxAmount : null, discountPercent: discountMode.value === 'percent' ? data.discountPercent : null }));
const grandTotal = computed(
    () => Math.max(0, subtotal.value - discount.value) + tax.value,
);
const money = (value: any) =>
    new Intl.NumberFormat("id-ID", {
        style: "currency",
        currency: "IDR",
        maximumFractionDigits: 0,
    }).format(Number(value || 0));
const formatNumber = (value: number | string) =>
    new Intl.NumberFormat("id-ID", {
        maximumFractionDigits: 0,
    }).format(Number(value || 0));
const updateUnitPrice = (item: { unitPrice: number }, event: Event) => {
    const value = (event.target as HTMLInputElement).value.replace(/\D/g, "");
    item.unitPrice = value ? Number(value) : 0;
};
const selectAmount = (event: FocusEvent) => {
    (event.target as HTMLInputElement).select();
};
const save = () =>
    props.quotation
        ? form.put(`/dashboard/quotation/${props.quotation.id}`)
        : form.post("/dashboard/quotation");

const clientOptions = computed(() => (props.clients || []).map((c: any) => ({ value: c.id, label: c.name })));
const picOptions = computed(() => (props.staff || []).map((person: any) => ({ value: person.id, label: person.fullName, hint: person.role })));

</script>

<template>
    <Head :title="quotation ? 'Edit Quotation' : 'Buat Quotation'" />
    <AppLayout>
        <main class="mx-auto max-w-6xl space-y-6 p-4">
            <header class="ds-detail-heading flex items-center gap-4">
                <Link
                    :href="
                        quotation
                            ? `/dashboard/quotation/${quotation.id}`
                            : '/dashboard/quotation'
                    "
                    class="grid h-11 w-11 shrink-0 place-items-center rounded-full hover:bg-pink-50"
                >
                    <ArrowLeft class="h-5 w-5" />
                </Link>
                <div>
                    <h1 class="text-2xl font-black">
                        {{
                            quotation ? "Edit Quotation" : "Buat Quotation Baru"
                        }}
                    </h1>
                    <p class="text-sm text-slate-500">
                        Lengkapi client, PIC, dan rincian item penawaran.
                    </p>
                </div>
            </header>

            <form @submit.prevent="save" class="space-y-6">
                <section
                    class="rounded-3xl border border-slate-200 bg-white p-6 md:p-8"
                >
                    <div class="mb-6 flex items-center gap-3">
                        <FileSignature class="h-5 w-5 text-pink-600" />
                        <h2 class="text-lg font-black">Informasi Quotation</h2>
                    </div>
                    <div class="grid gap-5 md:grid-cols-2">
                        <div class="md:col-span-2">
                            <span class="label">Jenis Client</span>
                            <div class="grid gap-3 sm:grid-cols-2">
                                <label
                                    class="client-mode"
                                    :class="
                                        form.clientMode === 'existing'
                                            ? 'client-mode-active'
                                            : ''
                                    "
                                >
                                    <input
                                        v-model="form.clientMode"
                                        type="radio"
                                        value="existing"
                                        class="sr-only"
                                    />
                                    <UserCheck class="h-5 w-5" />
                                    <span>
                                        <b class="block">Client Lama</b>
                                        <small>Pilih dari Data Client</small>
                                    </span>
                                </label>
                                <label
                                    class="client-mode"
                                    :class="
                                        form.clientMode === 'new'
                                            ? 'client-mode-active'
                                            : ''
                                    "
                                >
                                    <input
                                        v-model="form.clientMode"
                                        type="radio"
                                        value="new"
                                        class="sr-only"
                                    />
                                    <UserPlus class="h-5 w-5" />
                                    <span>
                                        <b class="block">Client Baru</b>
                                        <small>Isi data secara manual</small>
                                    </span>
                                </label>
                            </div>
                        </div>

                        <label v-if="form.clientMode === 'existing'">
                            <span class="label">Pilih Client Lama</span>
                            <SmartSelect v-model="form.clientId" :options="clientOptions" placeholder="Pilih dari Data Client" required />
                            <span v-if="form.errors.clientId" class="error">{{
                                form.errors.clientId
                            }}</span>
                        </label>
                        <div
                            v-if="
                                form.clientMode === 'existing' &&
                                selectedExistingClient
                            "
                            class="rounded-2xl border border-pink-100 bg-pink-50/60 p-4 text-sm"
                        >
                            <p class="font-black text-slate-800">
                                {{ selectedExistingClient.name }}
                            </p>
                            <p class="mt-1 text-slate-500">
                                {{
                                    selectedExistingClient.phone ||
                                    "Nomor HP belum tersedia"
                                }}
                            </p>
                            <p class="text-slate-500">
                                {{
                                    selectedExistingClient.email ||
                                    "Email belum tersedia"
                                }}
                            </p>
                        </div>

                        <template v-if="form.clientMode === 'new'">
                            <label>
                                <span class="label">Nama Client Baru</span>
                                <input
                                    v-model="form.clientName"
                                    required
                                    class="field"
                                    placeholder="Masukkan nama client"
                                />
                                <span
                                    v-if="form.errors.clientName"
                                    class="error"
                                    >{{ form.errors.clientName }}</span
                                >
                            </label>
                            <label>
                                <span class="label"
                                    >Nomor Handphone Client</span
                                >
                                <input
                                    v-model="form.clientPhone"
                                    v-phone
                                    class="field"
                                    placeholder="Contoh: 081234567890"
                                />
                            </label>
                            <label>
                                <span class="label">Email Client (opsional)</span>
                                <input
                                    v-model="form.clientEmail"
                                    type="email"
                                    class="field"
                                    placeholder="nama@email.com"
                                />
                                <span
                                    v-if="form.errors.clientEmail"
                                    class="error"
                                    >{{ form.errors.clientEmail }}</span
                                >
                            </label>
                            <label class="md:col-span-2">
                                <span class="label">Alamat Client (opsional)</span>
                                <textarea
                                    v-model="form.clientAddress"
                                    rows="2"
                                    class="field h-auto py-3"
                                    placeholder="Masukkan alamat client"
                                ></textarea>
                            </label>
                        </template>
                        <label class="md:col-span-2">
                            <span class="label">Judul Penawaran</span>
                            <input
                                v-model="form.subject"
                                required
                                class="field"
                                placeholder="Contoh: Penawaran Jasa Pendirian PT"
                            />
                        </label>
                        <label>
                            <span class="label">Tanggal Quotation</span>
                            <input
                                v-model="form.quotationDate"
                                type="date"
                                required
                                class="field"
                            />
                        </label>
                        <label>
                            <span class="label">PIC Quotation</span>
                            <span class="relative block">
                                <UserRound
                                    :stroke-width="2.4"
                                    class="pointer-events-none absolute left-4 top-1/2 z-10 h-5 w-5 -translate-y-1/2 text-pink-500"
                                />
                                <SmartSelect v-model="form.picUserId" :options="picOptions" placeholder="Pilih PIC quotation" required leading-icon />
                            </span>
                            <span v-if="form.errors.picUserId" class="error">{{
                                form.errors.picUserId
                            }}</span>
                        </label>
                        <label>
                            <span class="label">Status</span>
                            <select
                                v-model="form.status"
                                disabled
                                required
                                class="field"
                            >
                                <option>Draft</option>
                                <option>Diterbitkan</option>
                                <option>Dikirim</option>
                                <option>Disetujui</option>
                                <option>Ditolak</option>
                                <option>Kedaluwarsa</option>
                            </select>
                        </label>
                    </div>
                </section>

                <section
                    class="rounded-3xl border border-slate-200 bg-white p-6 md:p-8"
                >
                    <div
                        class="mb-5 flex flex-col justify-between gap-3 sm:flex-row sm:items-center"
                    >
                        <div>
                            <h2 class="text-lg font-black">Item Quotation</h2>
                            <p class="text-sm text-slate-500">
                                Tambahkan seluruh layanan atau biaya yang
                                ditawarkan.
                            </p>
                        </div>
                        <button
                            type="button"
                            @click="addItem"
                            class="inline-flex h-10 items-center justify-center gap-2 rounded-xl bg-pink-50 px-4 text-sm font-black text-pink-600"
                        >
                            <Plus class="h-4 w-4" /> Tambah Item
                        </button>
                    </div>

                    <div class="space-y-3">
                        <article
                            v-for="(item, index) in form.items"
                            :key="index"
                            class="grid grid-cols-2 gap-x-2.5 gap-y-3 rounded-2xl border border-slate-200 bg-slate-50/60 p-3 md:p-4 lg:grid-cols-[minmax(200px,1fr)_80px_100px_150px_120px_44px] lg:items-end"
                        >
                            <label class="col-span-2 lg:col-span-1">
                                <span class="label">Deskripsi Item</span>
                                <input
                                    v-model="item.description"
                                    required
                                    class="field"
                                    placeholder="Nama jasa atau biaya"
                                />
                            </label>
                            <label>
                                <span class="label">Qty</span>
                                <input
                                    v-model.number="item.quantity"
                                    type="number"
                                    min="0.01"
                                    step="0.01"
                                    required
                                    class="field"
                                />
                            </label>
                            <label>
                                <span class="label">Satuan</span>
                                <input
                                    v-model="item.unit"
                                    required
                                    class="field"
                                    placeholder="item"
                                />
                            </label>
                            <label>
                                <span class="label">Harga Satuan</span>
                                <input
                                    :value="formatNumber(item.unitPrice)"
                                    type="text"
                                    inputmode="numeric"
                                    autocomplete="off"
                                    @input="updateUnitPrice(item, $event)"
                                    @focus="selectAmount"
                                    required
                                    class="field"
                                />
                            </label>
                            <div>
                                <span class="label">Jumlah</span>
                                <div class="flex h-12 items-center font-black">
                                    {{
                                        money(
                                            Number(item.quantity || 0) *
                                                Number(item.unitPrice || 0),
                                        )
                                    }}
                                </div>
                            </div>
                            <button
                                type="button"
                                title="Hapus item"
                                :disabled="form.items.length === 1"
                                @click="removeItem(index)"
                                class="col-span-2 grid h-9 w-full lg:col-span-1 lg:h-11 place-items-center rounded-xl bg-rose-50 text-rose-600 disabled:cursor-not-allowed disabled:opacity-30 lg:w-11"
                            >
                                <Trash2 class="h-4 w-4" />
                            </button>
                        </article>
                    </div>
                    <p v-if="form.errors.items" class="error mt-3">
                        {{ form.errors.items }}
                    </p>
                </section>

                <div class="grid gap-6 lg:grid-cols-[1fr_380px]">
                    <section
                        class="space-y-5 rounded-3xl border border-slate-200 bg-white p-6"
                    >
                        <DocumentTermsField id="quotation-terms" v-model="form.terms" :presets="QUOTATION_TERM_PRESETS" />
                        <div class="quotation-notes space-y-3">
                            <div class="notes-toolbar">
                                <label for="quotation-notes" class="label">Catatan Tambahan</label>
                                <div class="notes-actions">
                                    <button type="button" aria-label="Clear Catatan Tambahan" @click="clearNotes">Clear</button>
                                    <button type="button" :aria-expanded="showNjopReceipt" aria-controls="quotation-njop-receipt" @click="addNjopReceipt">Isi NJOP dan Nilai Transaksi</button>
                                    <button type="button" :aria-expanded="showTaxEstimate" aria-controls="quotation-tax-estimate" @click="addTaxEstimate">Tambah Pajak</button>
                                </div>
                            </div>
                            <div v-if="showNjopReceipt" id="quotation-njop-receipt">
                                <NjopReceipt v-model="form.notes" />
                            </div>
                            <div v-if="showTaxEstimate" id="quotation-tax-estimate">
                                <TaxEstimate :key="taxEstimateVersion" v-model="form.notes" />
                            </div>
                            <textarea
                                id="quotation-notes"
                                ref="notesInput"
                                v-model="form.notes"
                                rows="5"
                                class="field document-notes"
                                placeholder="Catatan tambahan untuk client"
                            ></textarea>
                        </div>
                    </section>
                    <section
                        class="self-start rounded-3xl border border-slate-200 bg-white p-6 lg:sticky lg:top-24"
                    >
                        <h2 class="font-black">Ringkasan Harga</h2>
                        <div class="mt-5 space-y-4">
                            <div class="flex justify-between text-sm">
                                <span class="text-slate-500">Subtotal</span>
                                <b>{{ money(subtotal) }}</b>
                            </div>
                            <div class="grid grid-cols-[1fr_150px] items-center gap-3">
                                <span class="flex items-center gap-2 text-sm text-slate-500">Diskon <ModeToggle :model-value="discountMode" label="Jenis diskon" @update:model-value="setDiscountMode" /></span>
                                <input
                                    v-if="discountMode === 'percent'"
                                    v-model.number="form.discountPercent"
                                    type="number"
                                    min="0"
                                    max="100"
                                    step="0.0001"
                                    class="h-10 rounded-xl border-slate-200 text-right text-sm font-bold"
                                    aria-label="Persen diskon"
                                />
                                <CurrencyInput
                                    v-else
                                    v-model="form.discount"
                                    empty-as="zero"
                                    :max="subtotal"
                                    class="h-10 rounded-xl border-slate-200 text-right text-sm font-bold"
                                    aria-label="Nominal diskon"
                                />
                            </div>
                            <div class="grid grid-cols-[1fr_150px] items-center gap-3">
                                <span class="flex items-center gap-2 text-sm text-slate-500">Pajak <ModeToggle :model-value="taxMode" label="Jenis pajak" @update:model-value="setTaxMode" /></span>
                                <CurrencyInput
                                    v-if="taxMode === 'amount'"
                                    v-model="form.taxAmount"
                                    empty-as="zero"
                                    class="h-10 rounded-xl border-slate-200 text-right text-sm font-bold"
                                    aria-label="Nominal pajak"
                                />
                                <input
                                    v-else
                                    v-model.number="form.taxPercent"
                                    type="number"
                                    min="0"
                                    max="100"
                                    step="0.0001"
                                    class="h-10 rounded-xl border-slate-200 text-right text-sm font-bold"
                                    aria-label="Persen pajak"
                                />
                            </div>
                            <div class="flex justify-between text-sm">
                                <span class="text-slate-500">Nilai Pajak ({{ taxPercentShown }}%)</span>
                                <b>{{ money(tax) }}</b>
                            </div>
                            <div
                                class="flex items-center justify-between border-t border-slate-200 pt-5"
                            >
                                <span class="font-black">Total Penawaran</span>
                                <b class="text-xl text-pink-600">{{
                                    money(grandTotal)
                                }}</b>
                            </div>
                        </div>
                    </section>
                </div>

                <label v-if="quotation" class="block rounded-2xl border bg-white p-5">
                    <span class="label">Alasan perubahan <span class="text-rose-600">*</span></span>
                    <textarea v-model="form.editReason" required maxlength="2000" rows="3" class="field h-auto py-3" placeholder="Jelaskan alasan perubahan quotation"></textarea>
                    <span v-if="form.errors.editReason" class="error">{{ form.errors.editReason }}</span>
                </label>
                <div class="flex justify-end">
                    <button
                        :disabled="form.processing"
                        class="save-action inline-flex h-12 items-center gap-2 rounded-xl bg-pink-500 px-7 font-black text-white shadow-lg shadow-pink-500/20 disabled:opacity-50"
                    >
                        <Save class="h-5 w-5" />
                        {{
                            form.processing
                                ? "Menyimpan..."
                                : quotation
                                  ? "Simpan Perubahan"
                                  : "Simpan Quotation"
                        }}
                    </button>
                </div>
            </form>
        </main>
    </AppLayout>
</template>

<style scoped>
.notes-toolbar { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px; }
.notes-toolbar .label { margin-bottom: 0; }
.notes-actions { display: flex; flex-wrap: wrap; gap: 8px; }
.notes-actions button { min-height: 44px; padding: 8px 12px; border: 1px solid var(--border, #c8ad7f); border-radius: 10px; background: var(--card, #fffcf6); color: var(--foreground, #292c2d); font-size: 12px; font-weight: 700; cursor: pointer; }
.notes-actions button:hover { background: var(--muted, #f6f1e7); }
.notes-actions button:focus-visible { outline: 2px solid var(--primary, #806329); outline-offset: 2px; }
.label {
    display: block;
    margin-bottom: 0.5rem;
    font-size: 0.7rem;
    font-weight: 900;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    color: #64748b;
}
.field {
    height: 3rem;
    width: 100%;
    border: 1px solid #e2e8f0;
    border-radius: 0.75rem;
    background: white;
    padding-left: 1rem;
    padding-right: 1rem;
    font-size: 0.875rem;
    font-weight: 700;
}
.field.document-terms,
.field.document-notes {
    display: block;
    min-height: 140px;
    height: 140px;
    padding: 12px 16px;
    line-height: 1.75;
    resize: vertical;
}
.field.document-notes {
    min-height: 180px;
    height: 180px;
}
.field-with-icon {
    padding-left: 2.75rem;
}
.client-mode {
    display: flex;
    min-height: 4.25rem;
    cursor: pointer;
    align-items: center;
    gap: 0.75rem;
    border: 1px solid #e2e8f0;
    border-radius: 1rem;
    background: white;
    padding: 0.875rem 1rem;
    color: #64748b;
    transition: 150ms ease;
}
.client-mode small {
    display: block;
    margin-top: 0.125rem;
    font-size: 0.75rem;
    font-weight: 600;
}
.client-mode-active {
    border-color: #f472b6;
    background: #fdf2f8;
    color: #db2777;
    box-shadow: 0 0 0 3px rgb(244 114 182 / 12%);
}
.error {
    display: block;
    margin-top: 0.375rem;
    font-size: 0.75rem;
    font-weight: 700;
    color: #e11d48;
}
</style>
