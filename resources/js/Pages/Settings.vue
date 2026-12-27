<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { Head, Link, useForm } from "@inertiajs/vue3";
import {
    Building2,
    CheckCircle2,
    CreditCard,
    Hash,
    Image,
    KeyRound,
    Mail,
    MapPin,
    MessageSquare,
    Monitor,
    Save,
    Shield,
    Upload,
    Users,
    Sparkles,
} from "@lucide/vue";
import AppLayout from "@/Layouts/AppLayout.vue";
import PageHeader from "@/Components/DesignSystem/PageHeader.vue";
import MessageHistory from "@/Components/MessageHistory.vue";
const p = defineProps<{ settings: any; admins: any[]; initialTab?: string; geminiModels: Record<string, string> }>();
const defaults = [
    {
        id: "ADMINISTRATOR",
        name: "Administrator",
        color: "pink",
        permissions: {
            dashboard: true,
            client: true,
            berkas: true,
            finance: true,
            invoice: true,
            settings: true,
        },
    },
    {
        id: "PIMPINAN",
        name: "Pimpinan",
        color: "blue",
        permissions: {
            dashboard: true,
            client: true,
            berkas: true,
            finance: true,
            invoice: true,
            settings: false,
        },
    },
    {
        id: "STAFFADMIN",
        name: "Staff Admin",
        color: "emerald",
        permissions: {
            dashboard: true,
            client: true,
            berkas: true,
            finance: false,
            invoice: false,
            settings: false,
        },
    },
    {
        id: "SUPPORT_OFFICER",
        name: "Support Officer",
        color: "amber",
        permissions: {
            dashboard: true,
            client: false,
            berkas: false,
            finance: false,
            invoice: false,
            settings: false,
        },
    },
];
const accountSwitches = [
    { key: "showAccountQuotation", label: "Tampilkan rekening di Quotation" },
    { key: "showAccountInvoice", label: "Tampilkan rekening di Invoice" },
] as const;
const f = useForm({
    general: {
        appName: p.settings.general?.appName || "NOTARIS DIGITAL",
        officeName: p.settings.general?.officeName || "",
        officeAddress: p.settings.general?.officeAddress || "",
        officeMapUrl: p.settings.general?.officeMapUrl || "",
        officeEmail: p.settings.general?.officeEmail || "",
        officePhone: p.settings.general?.officePhone || "",
    },
    branding: {
        logoUrl: p.settings.branding?.logoUrl || "",
        faviconUrl: p.settings.branding?.faviconUrl || "",
        primaryColor:
            !p.settings.branding?.primaryColor ||
            p.settings.branding.primaryColor === "#F47EAB"
                ? "#C99A3D"
                : p.settings.branding.primaryColor,
    },
    frontend: {
        loginEyebrow: p.settings.frontend?.loginEyebrow || "Notaris Digital",
        loginTitle: p.settings.frontend?.loginTitle || "Selamat datang",
        loginSubtitle:
            p.settings.frontend?.loginSubtitle || "Masuk menggunakan akun Anda.",
        trackingEyebrow:
            p.settings.frontend?.trackingEyebrow || "Notaris Digital",
        trackingTitle: p.settings.frontend?.trackingTitle || "Lacak berkas Anda",
        trackingSubtitle:
            p.settings.frontend?.trackingSubtitle ||
            "Masukkan nomor berkas, nomor HP, atau email untuk melihat status dan progres berkas.",
        trackingPlaceholder:
            p.settings.frontend?.trackingPlaceholder ||
            "Nomor berkas / nomor HP / email",
    },
    finance: {
        bankName: p.settings.finance?.bankName || "",
        accountNumber: p.settings.finance?.accountNumber || "",
        accountName: p.settings.finance?.accountName || "",
        showAccountQuotation: (p.settings.finance?.showAccountQuotation ?? p.settings.finance?.showAccount) !== false,
        showAccountInvoice: (p.settings.finance?.showAccountInvoice ?? p.settings.finance?.showAccount) !== false,
    },
    documentNumbers: {
        quotation: p.settings.documentNumbers?.quotation || "QUO",
        invoice: p.settings.documentNumbers?.invoice || "INV",
        badan_hukum: p.settings.documentNumbers?.badan_hukum || "BHM",
        non_badan_hukum: p.settings.documentNumbers?.non_badan_hukum || "NBH",
        ppat: p.settings.documentNumbers?.ppat || "PPAT",
    },
    email: {
        enabled: Boolean(p.settings.email?.enabled),
        host: p.settings.email?.host || "smtp.gmail.com",
        port: Number(p.settings.email?.port || 465),
        encryption: p.settings.email?.encryption || "ssl",
        username: p.settings.email?.username || "",
        appPassword: p.settings.email?.appPassword || "",
        fromAddress: p.settings.email?.fromAddress || "",
        fromName: p.settings.email?.fromName || "Notaris Digital",
    },
    roles: defaults.map(role => {
        const saved = (p.settings.roles || []).find((item: any) => item.id === role.id);
        const merged = { ...role, ...saved, permissions: { ...role.permissions, ...saved?.permissions } };
        if (role.id === "SUPPORT_OFFICER") merged.name = "Support Officer";
        if (role.id === "SUPPORT_OFFICER") Object.assign(merged.permissions, { client: false, berkas: false, invoice: false, finance: false, settings: false });
        return merged;
    }).concat((p.settings.roles || []).filter((item: any) => !defaults.some(role => role.id === item.id))),
    gemini: {
        enabled: Boolean(p.settings.gemini?.enabled),
        model: p.settings.gemini?.model || "gemini-2.5-flash",
        apiKey: p.settings.gemini?.apiKey || "",
    },
    whatsapp: {
        categories: { quotation: true, invoice: true, job: true, attendance: false, ...p.settings.whatsapp?.categories } as Record<string, boolean>,
        enabled: Boolean(p.settings.whatsapp?.enabled),
        provider: p.settings.whatsapp?.provider || "fonnte",
        endpointUrl:
            p.settings.whatsapp?.endpointUrl || "https://api.fonnte.com/send",
        apiToken: p.settings.whatsapp?.apiToken || "",
    },
    notificationTemplates: p.settings.notificationTemplates as Record<string, { subject: string; email: string; whatsapp: string }>,
});
const tab = ref(p.initialTab || "system");
const templateType = ref<'quotation' | 'invoice' | 'job' | 'attendance'>('quotation');
const templateChannel = ref<'email' | 'whatsapp'>('email');
const templateTypes = [{ id: 'quotation', label: 'Quotation' }, { id: 'invoice', label: 'Invoice' }, { id: 'job', label: 'Progres Berkas' }, {id:'attendance',label:'Absensi'}] as const;
watch(templateType, type => { if (type === 'attendance') templateChannel.value = 'whatsapp'; });
const whatsappCategories = [
    {id:'quotation',title:'Quotation diterbitkan',text:'Client menerima nomor, judul, total, dan tautan quotation.'},
    {id:'invoice',title:'Invoice dikirim',text:'Client menerima total tagihan, jatuh tempo, status, dan tautan invoice.'},
    {id:'job',title:'Pembaruan berkas',text:'Client menerima nomor berkas, perihal, status terbaru, dan tautan pelacakan.'},
    {id:'attendance',title:'Absensi karyawan',text:'Konfirmasi masuk, pulang, mulai dan selesai lembur hanya ke nomor karyawan yang melakukan absensi.'},
] as const;
const templateFields: Record<string, string> = { nama_client: 'Nama penerima', nomor: 'Nomor dokumen', perihal: 'Judul pekerjaan atau dokumen', tautan: 'Tautan dokumen atau pelacakan', pic: 'Nama PIC atau tim', total: 'Total tagihan atau penawaran', jatuh_tempo: 'Tanggal jatuh tempo invoice', status: 'Status invoice atau berkas' };
Object.assign(templateFields, {nama_karyawan:'Nama karyawan yang absen',jenis_absensi:'Masuk, pulang, mulai / selesai lembur',tanggal:'Tanggal absensi',jam:'Jam absensi',jenis_lokasi:'Office, WFH, WFC atau Dinas Luar',lokasi:'Alamat absensi',nama_kantor:'Nama kantor dari Pengaturan'});
const placeholders: Record<string, string[]> = { quotation: ['nama_client', 'nomor', 'perihal', 'total', 'tautan', 'pic'], invoice: ['nama_client', 'nomor', 'perihal', 'total', 'jatuh_tempo', 'status', 'tautan', 'pic'], job: ['nama_client', 'nomor', 'perihal', 'status', 'tautan', 'pic'] };
placeholders.attendance = ['nama_karyawan','jenis_absensi','tanggal','jam','jenis_lokasi','lokasi','nama_kantor'];
const insertPlaceholder = (name: string) => { f.notificationTemplates[templateType.value][templateChannel.value] += `{${name}}`; };
const testRecipient = ref({ email: '', whatsapp: '' });
const testResult = ref<Record<string, { message: string; ok: boolean } | null>>({ email: null, whatsapp: null });
const testSending = ref('');
const sendTest = async (channel: 'email' | 'whatsapp') => {
    testResult.value[channel] = null;
    testSending.value = channel;
    try {
        const token = (document.querySelector('meta[name=csrf-token]') as HTMLMetaElement)?.content;
        const response = await fetch('/dashboard/settings/test-notification', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token },
            body: JSON.stringify({ channel, recipient: testRecipient.value[channel].trim() }),
        });
        const result = await response.json();
        testResult.value[channel] = { ok: response.ok, message: result.errors?.recipient?.[0] || result.message || 'Pengiriman gagal.' };
    } catch {
        testResult.value[channel] = { ok: false, message: 'Tidak dapat menghubungi server. Periksa koneksi dan coba lagi.' };
    } finally { testSending.value = ''; }
};
const geminiCheck = ref<{ ok: boolean; message: string } | null>(null);
const geminiChecking = ref(false);
const checkGemini = async () => {
    geminiCheck.value = null; geminiChecking.value = true;
    try {
        const token = (document.querySelector('meta[name=csrf-token]') as HTMLMetaElement)?.content;
        const response = await fetch('/dashboard/settings/test-gemini', {
            method: 'POST', credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token },
            body: JSON.stringify({ apiKey: f.gemini.apiKey, model: f.gemini.model }),
        });
        const result = await response.json().catch(() => ({}));
        geminiCheck.value = { ok: response.ok && result.ok !== false, message: result.message || 'Cek koneksi gagal. Coba lagi.' };
    } catch {
        geminiCheck.value = { ok: false, message: 'Tidak dapat menghubungi server. Periksa koneksi dan coba lagi.' };
    } finally { geminiChecking.value = false; }
};
const uploading = ref("");
const uploadMessage = ref("");
const uploadError = ref("");
const upload = async (type: "logo" | "favicon", e: Event) => {
    const input = e.target as HTMLInputElement;
    const file = input.files?.[0];
    if (!file) return;
    uploading.value = type; uploadMessage.value = ""; uploadError.value = "";
    try {
        const fd = new FormData(); fd.append("type", type); fd.append("file", file);
        const token = (document.querySelector("meta[name=csrf-token]") as HTMLMetaElement)?.content;
        const res = await fetch("/dashboard/settings/upload", { method: "POST", credentials: "same-origin", headers: { "X-CSRF-TOKEN": token, Accept: "application/json" }, body: fd });
        const data = await res.json().catch(() => ({}));
        if (!res.ok || !data.url) throw new Error(data.errors?.file?.[0] || data.message || "Unggahan gagal. Periksa file dan coba lagi.");
        f.branding[type === "logo" ? "logoUrl" : "faviconUrl"] = data.url;
        uploadMessage.value = `${type === "logo" ? "Logo" : "Favicon"} berhasil diunggah. Klik Simpan Pengaturan untuk menerapkan.`;
    } catch (error) { uploadError.value = error instanceof Error ? error.message : "Unggahan gagal. Coba lagi."; }
    finally { uploading.value = ""; input.value = ""; }
};
const permissions = [
    "dashboard",
    "client",
    "berkas",
    "finance",
    "invoice",
    "settings",
];
type DocumentNumberKey =
    "quotation" | "invoice" | "badan_hukum" | "non_badan_hukum" | "ppat";
const documentNumberFields: { key: DocumentNumberKey; label: string }[] = [
    { key: "quotation", label: "Huruf Depan Quotation" },
    { key: "invoice", label: "Huruf Depan Invoice" },
    { key: "badan_hukum", label: "Huruf Depan Berkas Badan Hukum" },
    {
        key: "non_badan_hukum",
        label: "Huruf Depan Berkas Non Badan Hukum",
    },
    { key: "ppat", label: "Huruf Depan Berkas PPAT" },
];
const officeMapHref = computed(() => {
    try {
        const url = new URL(f.general.officeMapUrl);
        return ["http:", "https:"].includes(url.protocol) ? url.href : "";
    } catch { return ""; }
});
const save = () =>
    f.put("/dashboard/settings", {
        preserveScroll: true,
    });
</script>
<template>
    <Head title="Pengaturan" /><AppLayout
        ><main class="mx-auto max-w-7xl space-y-6 p-4">
            <PageHeader hide-mobile-icon title="Pengaturan Sistem" section="Manajemen Sistem / Pengaturan" description="Konfigurasi kantor, rekening, role, administrator, dan WhatsApp." />
            <nav class="flex flex-wrap gap-2 rounded-2xl border bg-white p-2">
                <button
                    v-for="x in [
                        { id: 'system', l: 'Sistem', i: Building2 },
                        { id: 'frontend', l: 'Halaman Depan', i: Monitor },
                        { id: 'numbers', l: 'Nomor Dokumen', i: Hash },
                        { id: 'email', l: 'Email SMTP', i: Mail },
                        { id: 'templates', l: 'Template Notifikasi', i: MessageSquare },
                        { id: 'messages', l: 'Status Pesan', i: Mail },
                        { id: 'admins', l: 'Administrator', i: Users },
                        { id: 'roles', l: 'Role & Akses', i: Shield },
                        { id: 'whatsapp', l: 'WhatsApp', i: MessageSquare },
                    ]"
                    @click="tab = x.id"
                    class="flex h-10 items-center gap-2 rounded-xl px-4 text-sm font-bold"
                    :class="
                        tab === x.id
                            ? 'bg-pink-500 text-white'
                            : 'text-slate-500 hover:bg-pink-50'
                    "
                >
                    <component :is="x.i" class="h-4 w-4" />{{ x.l }}
                </button>
            </nav>
            <form @submit.prevent="save">
                <MessageHistory v-if="tab === 'messages'" />
                <div
                    v-if="f.recentlySuccessful"
                    class="mb-6 flex items-center gap-2 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-bold text-emerald-700"
                >
                    <CheckCircle2 class="h-5 w-5" />
                    Pengaturan berhasil disimpan dan sudah aktif.
                </div>
                <div v-if="tab === 'system'" class="grid items-start gap-6 lg:grid-cols-2">
                    <section class="space-y-4 rounded-3xl border bg-white p-6">
                        <h2 class="flex items-center gap-2 font-black">
                            <Building2 class="h-5 w-5 text-pink-500" />Informasi
                            Kantor
                        </h2>
                        <input
                            v-model="f.general.appName"
                            placeholder="Nama aplikasi"
                            class="field"
                        /><input
                            v-model="f.general.officeName"
                            placeholder="Nama kantor"
                            class="field"
                        /><textarea
                            v-model="f.general.officeAddress"
                            placeholder="Alamat"
                            class="field h-24 py-3"
                        ></textarea
                        ><input
                            v-model="f.general.officeEmail"
                            type="email"
                            placeholder="Email"
                            class="field"
                        /><input
                            v-model="f.general.officePhone"
                            placeholder="Telepon"
                            class="field"
                        />
                        <div class="space-y-2">
                            <label for="office-map-url" class="block text-sm font-bold">Link Google Maps Kantor</label>
                            <input id="office-map-url" v-model="f.general.officeMapUrl" type="url" maxlength="2048" placeholder="https://maps.app.goo.gl/..." class="field" aria-describedby="office-map-help" />
                            <p id="office-map-help" class="text-xs text-stone-600">Tempel tautan lokasi kantor dari Google Maps, lalu simpan pengaturan.</p>
                            <p v-if="f.errors['general.officeMapUrl']" role="alert" class="text-sm text-red-700">{{ f.errors['general.officeMapUrl'] }}</p>
                            <a v-if="officeMapHref" :href="officeMapHref" target="_blank" rel="noopener noreferrer" class="inline-flex min-h-10 items-center gap-2 rounded-xl border border-amber-700 px-4 py-2 text-sm font-bold text-amber-900 hover:bg-amber-50"><MapPin class="h-4 w-4" />Buka Google Maps</a>
                        </div>
                    </section>
                    <div class="space-y-6">
                    <section class="space-y-4 rounded-3xl border bg-white p-6">
                        <h2 class="flex items-center gap-2 font-black">
                            <CreditCard class="h-5 w-5 text-pink-500" />Rekening
                            Bank
                        </h2>
                        <input
                            v-model="f.finance.bankName"
                            placeholder="Nama bank"
                            class="field"
                        /><input
                            v-model="f.finance.accountNumber"
                            placeholder="Nomor rekening"
                            class="field"
                        /><input
                            v-model="f.finance.accountName"
                            placeholder="Nama pemilik"
                            class="field"
                        />
                        <div class="space-y-2">
                            <button
                                v-for="item in accountSwitches"
                                :key="item.key"
                                type="button"
                                role="switch"
                                :aria-checked="f.finance[item.key]"
                                @click="f.finance[item.key] = !f.finance[item.key]"
                                class="flex min-h-12 w-full items-center justify-between gap-3 rounded-xl border px-4 text-left text-sm font-bold transition"
                                :class="f.finance[item.key] ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-[#E2D8C6] bg-white text-stone-700'"
                            >
                                <span>
                                    {{ item.label }}
                                    <span class="block text-xs font-normal text-stone-500">{{ f.finance[item.key] ? 'Nomor rekening ikut tercetak dan diunduh.' : 'Rekening disembunyikan dari cetak dan PDF.' }}</span>
                                </span>
                                <span class="relative inline-flex h-6 w-11 shrink-0 items-center rounded-full transition" :class="f.finance[item.key] ? 'bg-emerald-600' : 'bg-stone-300'" aria-hidden="true">
                                    <span class="inline-block h-5 w-5 transform rounded-full bg-white shadow transition" :class="f.finance[item.key] ? 'translate-x-5' : 'translate-x-0.5'"></span>
                                </span>
                            </button>
                        </div>
                    </section>
                    <section class="space-y-4 rounded-3xl border bg-white p-6" aria-labelledby="gemini-settings-title">
                        <h2 id="gemini-settings-title" class="flex items-center gap-2 font-black">
                            <Sparkles class="h-5 w-5 text-pink-500" />API Gemini
                        </h2>
                        <button
                            type="button"
                            role="switch"
                            :aria-checked="f.gemini.enabled"
                            @click="f.gemini.enabled = !f.gemini.enabled"
                            class="flex min-h-12 w-full items-center justify-between gap-3 rounded-xl border px-4 text-left text-sm font-bold transition"
                            :class="f.gemini.enabled ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-[#E2D8C6] bg-white text-stone-700'"
                        >
                            <span>Aktifkan fitur AI Gemini</span>
                            <span class="relative inline-flex h-6 w-11 shrink-0 rounded-full transition" :class="f.gemini.enabled ? 'bg-emerald-600' : 'bg-stone-300'" aria-hidden="true">
                                <span class="absolute top-0.5 h-5 w-5 rounded-full bg-white shadow transition-all" :class="f.gemini.enabled ? 'left-[22px]' : 'left-0.5'"></span>
                            </span>
                        </button>
                        <div class="space-y-2">
                            <label for="gemini-api-key" class="block text-sm font-bold">API Key Gemini</label>
                            <input id="gemini-api-key" v-model="f.gemini.apiKey" type="password" autocomplete="off" placeholder="AIza…" class="field" />
                            <p class="text-xs text-stone-600">Kunci disimpan terenkripsi dan tidak ditampilkan lagi. Ketik key baru untuk mengganti, atau kosongkan untuk menghapus.</p>
                            <p v-if="f.errors['gemini.apiKey']" role="alert" class="text-sm text-red-700">{{ f.errors['gemini.apiKey'] }}</p>
                        </div>
                        <div class="space-y-2">
                            <label for="gemini-model" class="block text-sm font-bold">Model</label>
                            <select id="gemini-model" v-model="f.gemini.model" class="field">
                                <option v-for="(label, id) in geminiModels" :key="id" :value="id">{{ label }}</option>
                            </select>
                        </div>
                        <div class="space-y-2">
                            <button type="button" class="secondary inline-flex items-center gap-2 rounded-xl border border-amber-300 px-4 py-2 text-sm font-bold text-amber-800 hover:bg-amber-50 disabled:opacity-60" :disabled="geminiChecking" @click="checkGemini">{{ geminiChecking ? 'Memeriksa…' : 'Cek koneksi' }}</button>
                            <p class="text-xs text-stone-500">Memakai key dan model yang tampil di form ini (tanpa perlu disimpan), dengan permintaan kecil yang sama seperti fitur AI.</p>
                            <p v-if="geminiCheck" role="status" class="rounded-xl border px-3 py-2 text-sm font-semibold" :class="geminiCheck.ok ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-rose-200 bg-rose-50 text-rose-700'">{{ geminiCheck.ok ? '✓ ' : '✗ ' }}{{ geminiCheck.message }}</p>
                        </div>
                    </section>
                    </div>
                    <section
                        class="space-y-4 rounded-3xl border bg-white p-6 lg:col-span-2"
                    >
                        <h2 class="flex items-center gap-2 font-black">
                            <Image class="h-5 w-5 text-pink-500" />Logo &
                            Favicon
                        </h2>
                        <div class="grid gap-4 md:grid-cols-2">
                            <label
                                class="rounded-2xl border-2 border-dashed p-6 text-center"
                                ><img
                                    v-if="f.branding.logoUrl"
                                    :src="f.branding.logoUrl"
                                    class="mx-auto mb-3 max-h-14" /><Upload
                                    v-else
                                    class="mx-auto mb-3 text-pink-500" /><span
                                    class="font-bold"
                                    >{{
                                        uploading === "logo"
                                            ? "Mengupload..."
                                            : "Upload Logo"
                                    }}</span
                                ><input
                                    type="file"
                                    accept="image/*"
                                    @change="upload('logo', $event)"
                                    class="mt-3 block w-full text-xs" /></label
                            ><label
                                class="rounded-2xl border-2 border-dashed p-6 text-center"
                                ><img
                                    v-if="f.branding.faviconUrl"
                                    :src="f.branding.faviconUrl"
                                    class="mx-auto mb-3 h-10 w-10" /><Upload
                                    v-else
                                    class="mx-auto mb-3 text-pink-500" /><span
                                    class="font-bold"
                                    >{{
                                        uploading === "favicon"
                                            ? "Mengupload..."
                                            : "Upload Favicon"
                                    }}</span
                                ><input
                                    type="file"
                                    accept="image/*"
                                    @change="upload('favicon', $event)"
                                    class="mt-3 block w-full text-xs"
                            /></label>
                        </div>

                        <p v-if="uploadMessage" role="status" class="text-sm font-semibold text-emerald-700">{{ uploadMessage }}</p>
                        <p v-if="uploadError" role="alert" class="text-sm font-semibold text-red-700">{{ uploadError }}</p>
                        <p class="text-xs text-slate-500">Gunakan gambar maksimal 2 MB. Simpan pengaturan setelah unggahan selesai.</p>
                        <div class="mt-6 border-t pt-6">
                            <h3 class="font-black text-slate-800">Warna Utama Tema (Primary Color)</h3>
                            <p class="mt-1 text-xs text-slate-500">Pilih warna utama aplikasi. Warna tombol, badge aktif, dan aksen navigasi akan menyesuaikan secara otomatis.</p>
                            <div class="mt-4 flex flex-wrap items-center gap-3">
                                <button
                                    v-for="color in [
                                        { name: 'Notary Gold', hex: '#C99A3D' },
                                        { name: 'Royal Indigo', hex: '#4F46E5' },
                                        { name: 'Ocean Sky', hex: '#0284C7' },
                                        { name: 'Emerald Teal', hex: '#0D9488' },
                                        { name: 'Deep Violet', hex: '#7C3AED' },
                                        { name: 'Warm Amber', hex: '#F59E0B' },
                                        { name: 'Crimson Rose', hex: '#E11D48' },
                                        { name: 'Slate Dark', hex: '#334155' },
                                    ]"
                                    :key="color.hex"
                                    type="button"
                                    @click="f.branding.primaryColor = color.hex"
                                    class="group relative flex items-center gap-2 rounded-xl border px-3 py-2 text-xs font-bold transition-all"
                                    :class="f.branding.primaryColor === color.hex ? 'border-slate-800 bg-slate-900 text-white shadow-md' : 'border-slate-200 bg-white text-slate-700 hover:border-slate-300'"
                                >
                                    <span class="h-4 w-4 rounded-full border border-black/10 shadow-inner" :style="{ backgroundColor: color.hex }"></span>
                                    <span>{{ color.name }}</span>
                                </button>
                                <div class="flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs font-bold">
                                    <span>Kustom HEX:</span>
                                    <input type="color" v-model="f.branding.primaryColor" class="h-6 w-8 cursor-pointer rounded border-0 bg-transparent p-0" />
                                    <span class="font-mono text-slate-500">{{ f.branding.primaryColor }}</span>
                                </div>
                            </div>
                        </div>
                    </section>
                </div>
                <section
                    v-else-if="tab === 'frontend'"
                    class="grid gap-6 lg:grid-cols-2"
                >
                    <div class="space-y-4 rounded-3xl border bg-white p-6">
                        <div>
                            <h2 class="flex items-center gap-2 font-black">
                                <Monitor class="h-5 w-5 text-pink-500" />Halaman Login
                            </h2>
                            <p class="mt-1 text-sm text-slate-500">
                                Konten untuk login pengguna dan Administrator.
                            </p>
                        </div>
                        <label><span class="input-label">Label aplikasi</span><input v-model="f.frontend.loginEyebrow" class="field" /></label>
                        <label><span class="input-label">Judul login</span><input v-model="f.frontend.loginTitle" class="field" /></label>
                        <label><span class="input-label">Keterangan login</span><textarea v-model="f.frontend.loginSubtitle" class="field h-24 py-3" /></label>
                    </div>
                    <div class="space-y-4 rounded-3xl border bg-white p-6">
                        <div>
                            <h2 class="flex items-center gap-2 font-black">
                                <Monitor class="h-5 w-5 text-pink-500" />Halaman Pelacakan Berkas
                            </h2>
                            <p class="mt-1 text-sm text-slate-500">
                                Konten halaman publik untuk pengecekan berkas.
                            </p>
                        </div>
                        <label><span class="input-label">Label aplikasi</span><input v-model="f.frontend.trackingEyebrow" class="field" /></label>
                        <label><span class="input-label">Judul pelacakan</span><input v-model="f.frontend.trackingTitle" class="field" /></label>
                        <label><span class="input-label">Keterangan pelacakan</span><textarea v-model="f.frontend.trackingSubtitle" class="field h-24 py-3" /></label>
                        <label><span class="input-label">Contoh nomor berkas</span><input v-model="f.frontend.trackingPlaceholder" class="field" /></label>
                    </div>
                </section>
                <section
                    v-else-if="tab === 'numbers'"
                    class="rounded-3xl border bg-white p-6"
                >
                    <div class="mb-6 flex items-start gap-3">
                        <span
                            class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-pink-50 text-pink-500"
                        >
                            <Hash class="h-5 w-5" />
                        </span>
                        <div>
                            <h2 class="font-black">Format Nomor Dokumen</h2>
                            <p class="mt-1 text-sm text-slate-500">
                                Prefix berlaku untuk dokumen baru. Format nomor:
                                Format nomor otomatis: nomor urut/kode/bulan Romawi/tahun.
                            </p>
                        </div>
                    </div>
                    <div class="grid gap-5 md:grid-cols-2">
                        <label
                            v-for="item in documentNumberFields"
                            :key="item.key"
                            class="block rounded-2xl border border-slate-200 p-4"
                        >
                            <span
                                class="text-xs font-black uppercase tracking-wider text-slate-600"
                            >
                                {{ item.label }}
                            </span>
                            <input
                                v-model="f.documentNumbers[item.key]"
                                maxlength="10"
                                pattern="[A-Za-z]+"
                                required
                                class="field mt-3 uppercase"
                                @input="
                                    f.documentNumbers[item.key] =
                                        f.documentNumbers[
                                            item.key
                                        ].toUpperCase()
                                "
                            />
                            <p class="mt-2 text-xs text-slate-500">
                                Contoh:
                                <span class="font-mono font-bold text-pink-600">
                                    {{
                                        f.documentNumbers[item.key] || "PREFIX"
                                    }}/24072026/0001
                                </span>
                            </p>
                            <p
                                v-if="f.errors[`documentNumbers.${item.key}`]"
                                class="mt-2 text-xs font-bold text-red-500"
                            >
                                {{ f.errors[`documentNumbers.${item.key}`] }}
                            </p>
                        </label>
                    </div>
                    <div
                        class="mt-6 rounded-2xl bg-slate-50 px-4 py-3 text-sm text-slate-600"
                    >
                        Nomor yang sudah pernah dibuat tetap dipertahankan dan
                        tidak akan berubah ketika prefix diperbarui.
                    </div>
                </section>
                <section
                    v-else-if="tab === 'email'"
                    class="grid gap-6 lg:grid-cols-2"
                >
                    <div class="space-y-4 rounded-3xl border bg-white p-6">
                        <div class="flex items-start justify-between gap-4">
                            <div>
                                <h2 class="flex items-center gap-2 font-black">
                                    <Mail class="h-5 w-5 text-pink-500" />
                                    Google SMTP
                                </h2>
                                <p class="mt-1 text-sm text-slate-500">
                                    Koneksi Email global untuk Quotation,
                                    Invoice, Berkas, dan Absensi.
                                </p>
                            </div>
                            <button
                                type="button"
                                role="switch"
                                :aria-checked="f.email.enabled"
                                @click="f.email.enabled = !f.email.enabled"
                                class="inline-flex items-center gap-3 rounded-full border px-3 py-2 text-sm font-black transition"
                                :class="
                                    f.email.enabled
                                        ? 'border-emerald-200 bg-emerald-50 text-emerald-700'
                                        : 'border-slate-200 bg-slate-50 text-slate-500'
                                "
                            >
                                <span
                                    class="relative h-6 w-11 rounded-full transition"
                                    :class="
                                        f.email.enabled
                                            ? 'bg-emerald-500'
                                            : 'bg-slate-300'
                                    "
                                >
                                    <span
                                        class="absolute top-1 h-4 w-4 rounded-full bg-white shadow transition"
                                        :class="
                                            f.email.enabled
                                                ? 'left-6'
                                                : 'left-1'
                                        "
                                    />
                                </span>
                                {{ f.email.enabled ? "Aktif" : "Tidak aktif" }}
                            </button>
                        </div>
                        <p
                            v-if="f.email.enabled"
                            class="rounded-xl bg-amber-50 px-4 py-3 text-xs font-bold text-amber-700"
                        >
                            Lengkapi konfigurasi, lalu klik Simpan Pengaturan.
                        </p>
                        <div
                            class="grid gap-4 sm:grid-cols-2"
                            :class="{ 'opacity-50': !f.email.enabled }"
                        >
                            <label>
                                <span class="input-label">SMTP Host</span>
                                <input
                                    v-model="f.email.host"
                                    :disabled="!f.email.enabled"
                                    class="field"
                                />
                            </label>
                            <label>
                                <span class="input-label">Port</span>
                                <input
                                    v-model.number="f.email.port"
                                    type="number"
                                    :disabled="!f.email.enabled"
                                    class="field"
                                />
                            </label>
                            <label>
                                <span class="input-label">Enkripsi</span>
                                <select
                                    v-model="f.email.encryption"
                                    :disabled="!f.email.enabled"
                                    class="field"
                                >
                                    <option value="ssl">SSL (Port 465)</option>
                                    <option value="tls">
                                        STARTTLS (Port 587)
                                    </option>
                                </select>
                            </label>
                            <label>
                                <span class="input-label">Email Google</span>
                                <input
                                    v-model="f.email.username"
                                    type="email"
                                    :disabled="!f.email.enabled"
                                    placeholder="nama@gmail.com"
                                    class="field"
                                />
                            </label>
                        </div>
                        <label class="block">
                            <span class="input-label">Google App Password</span>
                            <input
                                v-model="f.email.appPassword"
                                type="password"
                                :disabled="!f.email.enabled"
                                autocomplete="new-password"
                                placeholder="16 digit App Password"
                                class="field"
                            />
                            <span class="mt-1 block text-xs text-slate-500">
                                Password tersimpan tidak ditampilkan lagi: ketik yang baru untuk mengganti, kosongkan untuk menghapus.
                            </span>
                            <span class="mt-1 block text-xs text-slate-500">
                                Gunakan App Password Google, bukan password akun
                                Gmail.
                            </span>
                        </label>
                        <div
                            class="grid gap-4 sm:grid-cols-2"
                            :class="{ 'opacity-50': !f.email.enabled }"
                        >
                            <label>
                                <span class="input-label">Email Pengirim</span>
                                <input
                                    v-model="f.email.fromAddress"
                                    type="email"
                                    :disabled="!f.email.enabled"
                                    class="field"
                                />
                            </label>
                            <label>
                                <span class="input-label">Nama Pengirim</span>
                                <input
                                    v-model="f.email.fromName"
                                    :disabled="!f.email.enabled"
                                    class="field"
                                />
                            </label>
                        </div>
                        <div class="space-y-2 border-t border-slate-200 pt-4">
                            <label for="test-email" class="input-label">Email tujuan uji</label>
                            <input id="test-email" v-model="testRecipient.email" type="email" placeholder="nama@example.com" class="field" />
                            <p class="text-xs text-slate-500">Menggunakan pengaturan yang sudah disimpan. Simpan perubahan sebelum menguji.</p>
                            <button type="button" :disabled="!!testSending || !testRecipient.email.trim()" @click="sendTest('email')" class="rounded-xl bg-amber-500 px-4 py-2 text-sm font-bold text-black disabled:opacity-50">{{ testSending === 'email' ? 'Mengirim...' : 'Kirim Email Uji' }}</button>
                            <p v-if="testResult.email" role="status" class="text-sm font-semibold" :class="testResult.email.ok ? 'text-emerald-500' : 'text-rose-500'">{{ testResult.email.message }}</p>
                        </div>
                    </div>
                    <div class="space-y-5 rounded-3xl border bg-white p-6">
                        <div>
                            <h2 class="font-black">Template Email Otomatis</h2>
                            <p class="mt-1 text-sm text-slate-500">
                                Isi Email dibuat otomatis oleh sistem agar
                                konsisten dan informatif.
                            </p>
                        </div>
                        <div
                            v-for="item in [
                                {
                                    title: 'Quotation',
                                    text: 'Nomor quotation, rincian penawaran, total, masa berlaku, dan tautan dokumen.',
                                },
                                {
                                    title: 'Invoice',
                                    text: 'Nomor invoice, berkas terkait, total tagihan, jatuh tempo, status, dan tautan invoice.',
                                },
                                {
                                    title: 'Berkas',
                                    text: 'Nomor berkas, perihal, status terbaru, PIC, dan tautan pelacakan.',
                                },
                            ]"
                            :key="item.title"
                            class="flex gap-3 rounded-2xl bg-slate-50 p-4"
                        >
                            <CheckCircle2
                                class="mt-0.5 h-5 w-5 shrink-0 text-emerald-500"
                            />
                            <div>
                                <h3 class="text-sm font-black">
                                    {{ item.title }}
                                </h3>
                                <p
                                    class="mt-1 text-xs leading-5 text-slate-500"
                                >
                                    {{ item.text }}
                                </p>
                            </div>
                        </div>
                    </div>
                </section>
                <section
                    v-else-if="tab === 'admins'"
                    class="overflow-hidden rounded-3xl border bg-white"
                >
                    <header
                        class="flex items-center justify-between border-b p-6"
                    >
                        <h2 class="font-black">Daftar Administrator</h2>
                        <Link
                            href="/dashboard/pegawai/new"
                            class="rounded-xl bg-pink-500 px-4 py-2 text-sm font-bold text-white"
                            >Tambah Akun</Link
                        >
                    </header>
                    <table class="data-grid w-full text-left text-sm">
                        <thead class="bg-slate-50">
                            <tr>
                                <th class="p-4 pl-6">Nama</th>
                                <th>Username / Kontak</th>
                                <th>Role</th>
                                <th>Status</th>
                                <th class="pr-6 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="a in admins" class="border-t">
                                <td class="p-4 pl-6 font-black">
                                    {{ a.fullName }}
                                </td>
                                <td>
                                    <p>@{{ a.username }}</p>
                                    <p class="text-xs text-slate-500">
                                        {{ a.email }}
                                    </p>
                                </td>
                                <td>{{ a.role }}</td>
                                <td>
                                    {{ a.isActive ? "Aktif" : "Tidak Aktif" }}
                                </td>
                                <td class="pr-6 text-right">
                                    <Link
                                        :href="`/dashboard/pegawai/${a.id}/edit`"
                                        class="font-bold text-pink-600"
                                        >Edit</Link
                                    >
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </section>
                <section
                    v-else-if="tab === 'roles'"
                    class="overflow-hidden rounded-3xl border bg-white"
                >
                    <header class="border-b p-6">
                        <h2 class="font-black">Manajemen Role & Hak Akses</h2>
                    </header>
                    <div class="overflow-x-auto">
                        <table class="data-grid w-full text-left text-sm">
                            <thead class="bg-slate-50">
                                <tr>
                                    <th class="p-4 pl-6">Role</th>
                                    <th
                                        v-for="key in permissions"
                                        class="text-center capitalize"
                                    >
                                        {{ key }}
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="r in f.roles" class="border-t">
                                    <td class="p-4 pl-6 font-black">
                                        {{ r.name }}
                                    </td>
                                    <td
                                        v-for="key in permissions"
                                        class="text-center"
                                    >
                                        <input
                                            v-model="r.permissions[key]"
                                            :disabled="r.id === 'SUPPORT_OFFICER' && key !== 'dashboard'"
                                            type="checkbox"
                                            class="rounded text-pink-500"
                                        />
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>
                <div
                    v-else-if="tab === 'templates'"
                    class="grid gap-6 lg:grid-cols-[minmax(0,2fr)_minmax(260px,1fr)]"
                >
                    <section class="space-y-5 rounded-3xl border bg-white p-6">
                        <div><h2 class="text-lg font-black">Template Notifikasi</h2><p class="mt-1 text-sm text-slate-500">Pilih notifikasi dan kanal, lalu sesuaikan pesan untuk client atau karyawan. Klik Simpan Pengaturan untuk menerapkan perubahan.</p></div>
                        <div class="flex flex-wrap gap-2" aria-label="Jenis notifikasi">
                            <button v-for="item in templateTypes" :key="item.id" type="button" @click="templateType = item.id" :aria-pressed="templateType === item.id" class="rounded-xl border px-4 py-2 text-sm font-bold" :class="templateType === item.id ? 'border-amber-500 bg-amber-500 text-black' : 'border-slate-400 text-slate-500'">{{ item.label }}</button>
                        </div>
                        <div class="flex flex-wrap gap-2" aria-label="Kanal notifikasi">
                            <button v-for="channel in (templateType === 'attendance' ? ['whatsapp'] as const : ['email', 'whatsapp'] as const)" :key="channel" type="button" @click="templateChannel = channel" :aria-pressed="templateChannel === channel" class="rounded-xl border px-4 py-2 text-sm font-bold" :class="templateChannel === channel ? 'border-amber-500 bg-amber-500 text-black' : 'border-slate-400 text-slate-500'">{{ channel === 'email' ? 'Email' : 'WhatsApp' }}</button>
                        </div>
                        <label v-if="templateChannel === 'email'" class="block"><span class="input-label">Subjek Email</span><input v-model="f.notificationTemplates[templateType].subject" maxlength="200" class="field" /><span v-if="f.errors[`notificationTemplates.${templateType}.subject`]" class="text-sm text-rose-500">{{ f.errors[`notificationTemplates.${templateType}.subject`] }}</span></label>
                        <label class="block"><span class="input-label">Isi Pesan {{ templateChannel === 'email' ? 'Email' : 'WhatsApp' }}</span><textarea v-model="f.notificationTemplates[templateType][templateChannel]" rows="12" maxlength="10000" class="field min-h-52 resize-y"></textarea><span v-if="f.errors[`notificationTemplates.${templateType}.${templateChannel}`]" class="text-sm text-rose-500">{{ f.errors[`notificationTemplates.${templateType}.${templateChannel}`] }}</span></label>
                    </section>
                    <aside class="space-y-3 rounded-3xl border bg-white p-6"><h2 class="font-black">Placeholder yang tersedia</h2><p class="text-sm text-slate-500">Placeholder akan diganti otomatis dengan data sebenarnya. Klik untuk menambahkannya di akhir isi pesan.</p><button v-for="name in placeholders[templateType]" :key="name" type="button" @click="insertPlaceholder(name)" class="flex w-full items-center justify-between gap-2 rounded-xl border border-slate-200 px-3 py-2 text-left text-sm"><code class="font-bold text-amber-500">{{ '{' + name + '}' }}</code><span class="text-xs text-slate-500">{{ templateFields[name] }}</span></button><p class="text-xs text-slate-500">Untuk WhatsApp, gunakan tanda * di sekitar kata untuk membuat teks tebal.</p></aside>
                </div>
                <div
                    v-else-if="tab === 'whatsapp'"
                    class="grid grid-cols-1 gap-6"
                >
                    <section class="space-y-4 rounded-3xl border bg-white p-6">
                        <div class="flex items-start justify-between gap-4">
                            <div>
                                <h2 class="flex items-center gap-2 font-black">
                                    <KeyRound
                                        class="h-5 w-5 text-pink-500"
                                    />Fonnte WhatsApp API
                                </h2>
                                <p class="mt-1 text-sm text-slate-500">
                                    Gateway WhatsApp global untuk Quotation,
                                    Invoice, dan Berkas.
                                </p>
                            </div>
                            <button
                                type="button"
                                role="switch"
                                :aria-checked="f.whatsapp.enabled"
                                @click="
                                    f.whatsapp.enabled = !f.whatsapp.enabled
                                "
                                class="inline-flex items-center gap-3 rounded-full border px-3 py-2 text-sm font-black transition"
                                :class="
                                    f.whatsapp.enabled
                                        ? 'border-emerald-200 bg-emerald-50 text-emerald-700'
                                        : 'border-slate-200 bg-slate-50 text-slate-500'
                                "
                            >
                                <span
                                    class="relative h-6 w-11 rounded-full transition"
                                    :class="
                                        f.whatsapp.enabled
                                            ? 'bg-emerald-500'
                                            : 'bg-slate-300'
                                    "
                                >
                                    <span
                                        class="absolute top-1 h-4 w-4 rounded-full bg-white shadow transition"
                                        :class="
                                            f.whatsapp.enabled
                                                ? 'left-6'
                                                : 'left-1'
                                        "
                                    />
                                </span>
                                {{
                                    f.whatsapp.enabled ? "Aktif" : "Tidak aktif"
                                }}
                            </button>
                        </div>
                        <p
                            v-if="f.whatsapp.enabled"
                            class="rounded-xl bg-amber-50 px-4 py-3 text-xs font-bold text-amber-700"
                        >
                            Lengkapi token Fonnte, lalu klik Simpan Pengaturan.
                        </p>
                        <select
                            v-model="f.whatsapp.provider"
                            :disabled="!f.whatsapp.enabled"
                            class="field"
                            :class="{ 'opacity-50': !f.whatsapp.enabled }"
                        >
                            <option value="fonnte">Fonnte</option></select
                        ><input
                            v-model="f.whatsapp.endpointUrl"
                            :disabled="!f.whatsapp.enabled"
                            placeholder="Endpoint URL"
                            class="field"
                            :class="{ 'opacity-50': !f.whatsapp.enabled }"
                        /><input
                            v-model="f.whatsapp.apiToken"
                            type="password"
                            :disabled="!f.whatsapp.enabled"
                            placeholder="API Token"
                            class="field"
                            :class="{ 'opacity-50': !f.whatsapp.enabled }"
                        />
                        <p class="text-xs text-slate-500">Token tersimpan tidak ditampilkan lagi: ketik yang baru untuk mengganti, kosongkan untuk menghapus.</p>
                        <div class="space-y-2 border-t border-slate-200 pt-4">
                            <label for="test-whatsapp" class="input-label">Nomor WhatsApp tujuan uji</label>
                            <input id="test-whatsapp" v-model="testRecipient.whatsapp" type="tel" inputmode="tel" placeholder="628123456789" class="field" />
                            <p class="text-xs text-slate-500">Menggunakan pengaturan yang sudah disimpan. Simpan perubahan sebelum menguji.</p>
                            <button type="button" :disabled="!!testSending || !testRecipient.whatsapp.trim()" @click="sendTest('whatsapp')" class="rounded-xl bg-amber-500 px-4 py-2 text-sm font-bold text-black disabled:opacity-50">{{ testSending === 'whatsapp' ? 'Mengirim...' : 'Kirim Pesan Uji' }}</button>
                            <p v-if="testResult.whatsapp" role="status" class="text-sm font-semibold" :class="testResult.whatsapp.ok ? 'text-emerald-500' : 'text-rose-500'">{{ testResult.whatsapp.message }}</p>
                        </div>
                    </section>
                    <section class="space-y-5 rounded-3xl border bg-white p-6">
                        <div>
                            <h2 class="font-black">Pesan WhatsApp Otomatis</h2>
                            <p class="mt-1 text-sm text-slate-500">
                                Fonnte digunakan untuk notifikasi dokumen dan
                                konfirmasi absensi karyawan.
                            </p>
                        </div>
                        <p class="text-xs leading-relaxed text-stone-600">Atur setiap kategori, lalu klik Simpan Pengaturan. Pengiriman hanya berjalan jika Fonnte dan kategorinya aktif.</p>
                        <div v-for="item in whatsappCategories" :key="item.id" class="flex items-start gap-3 rounded-2xl border border-[#e9decd] bg-[#faf5ec] p-4">
                            <MessageSquare class="mt-1 h-5 w-5 shrink-0 text-emerald-600"/>
                            <div class="min-w-0 flex-1"><h3 class="text-sm font-black">{{ item.title }}</h3><p class="mt-1 text-xs leading-5 text-stone-600">{{ item.text }}</p><span class="mt-2 inline-block text-xs font-bold" :class="f.whatsapp.categories[item.id] ? 'text-emerald-800' : 'text-stone-500'">{{ f.whatsapp.categories[item.id] ? 'Aktif' : 'Tidak aktif' }}</span></div>
                            <button type="button" role="switch" :aria-label="item.title" :aria-checked="f.whatsapp.categories[item.id]" :disabled="f.processing" class="flex h-11 w-12 shrink-0 items-center justify-center rounded-lg focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-700 disabled:opacity-50" @click="f.whatsapp.categories[item.id] = !f.whatsapp.categories[item.id]"><span class="flex h-6 w-11 items-center rounded-full p-0.5 transition-colors" :class="f.whatsapp.categories[item.id] ? 'bg-emerald-600' : 'bg-stone-300'"><span class="h-5 w-5 rounded-full bg-white shadow-sm transition-transform" :class="f.whatsapp.categories[item.id] ? 'translate-x-5' : 'translate-x-0'"/></span></button>
                        </div>
                        <p class="text-xs leading-relaxed text-stone-600">Nomor Indonesia dinormalisasi saat kirim: 0812… menjadi 62812…. Nomor profil yang tersimpan tidak diubah.</p>
                        <button type="button" class="min-h-11 rounded-xl border border-amber-700 px-4 text-sm font-bold text-amber-900" @click="tab='templates';templateType='attendance'">Atur Template Absensi</button>
                    </section>
                </div>
                <p v-if="Object.keys(f.errors).length" role="alert" class="mt-6 rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm font-semibold text-rose-700">
                    Pengaturan belum tersimpan. Periksa isian berikut: {{ Object.values(f.errors).slice(0, 3).join(" ") }}
                </p>
                <button
                    v-if="tab !== 'admins' && tab !== 'messages'"
                    type="submit"
                    :disabled="f.processing || !!uploading"
                    class="save-action mt-6 inline-flex h-12 items-center gap-2 rounded-xl bg-pink-500 px-7 font-black text-white"
                >
                    <Save class="h-5 w-5" />{{
                        f.processing ? "Menyimpan..." : "Simpan Pengaturan"
                    }}
                </button>
            </form>
        </main></AppLayout
    >
</template>
<style scoped>
.field {
    height: 3rem;
    width: 100%;
    border-radius: 0.75rem;
    border: 1px solid #e2e8f0;
    background: #fff;
    padding: 0 1rem;
    font-weight: 600;
}
.input-label {
    margin-bottom: 0.5rem;
    display: block;
    font-size: 0.75rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: #64748b;
}
</style>
