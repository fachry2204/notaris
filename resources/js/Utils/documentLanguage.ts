/**
 * Bahasa label pada dokumen cetak (quotation dan invoice). Teks tetap diterjemahkan otomatis; isian pengguna
 * (judul, deskripsi item, catatan, syarat) hanya diterjemahkan bila pengguna mengisinya saat cetak/unduh (lihat
 * temporaryTranslations), tanpa disimpan di server. Nama tampil apa adanya.
 */
export type DocLang = "id" | "en";

export const DOC_LANGUAGES: { value: DocLang; label: string }[] = [
    { value: "id", label: "Indonesia" },
    { value: "en", label: "English" },
];

const text = {
    id: {
        quotation: "QUOTATION", priceOffer: "Penawaran Harga", to: "Kepada", quotationPic: "PIC Quotation",
        no: "No.", description: "Deskripsi", itemDescription: "Keterangan", qty: "Qty", unitPrice: "Harga", amount: "Jumlah",
        subtotal: "Subtotal", discount: "Diskon", tax: "Pajak", totalQuotation: "Total Penawaran",
        notes: "Catatan", terms: "Syarat dan Ketentuan", paymentAccount: "Rekening Pembayaran", bank: "Bank",
        accountNumber: "Nomor Rekening", accountName: "Atas Nama", regards: "Hormat kami,", printQuotation: "Cetak Quotation",
        invoice: "INVOICE", paymentRequest: "Tagihan Pembayaran", billedTo: "Ditagihkan kepada", file: "Berkas",
        quotationFile: "Berkas Quotation", totalInvoice: "Total Invoice", paymentHistory: "Riwayat Pembayaran",
        totalPaid: "Total Dibayar", balanceDue: "Sisa Pembayaran", noPayments: "Belum ada pembayaran.",
        methodMissing: "Metode tidak tercatat", paidStamp: "Lunas", paymentSummary: "Ringkasan pembayaran",
        printInvoice: "Cetak Invoice", printedVia: "Dicetak Melalui", language: "Bahasa dokumen",
    },
    en: {
        quotation: "QUOTATION", priceOffer: "Price Quotation", to: "To", quotationPic: "Quotation PIC",
        no: "No.", description: "Description", itemDescription: "Description", qty: "Qty", unitPrice: "Unit Price", amount: "Amount",
        subtotal: "Subtotal", discount: "Discount", tax: "Tax", totalQuotation: "Total Quotation",
        notes: "Notes", terms: "Terms and Conditions", paymentAccount: "Payment Account", bank: "Bank",
        accountNumber: "Account Number", accountName: "Account Holder", regards: "Sincerely,", printQuotation: "Print Quotation",
        invoice: "INVOICE", paymentRequest: "Payment Request", billedTo: "Billed to", file: "File",
        quotationFile: "Quotation File", totalInvoice: "Total Invoice", paymentHistory: "Payment History",
        totalPaid: "Total Paid", balanceDue: "Balance Due", noPayments: "No payments yet.",
        methodMissing: "Payment method not recorded", paidStamp: "Paid", paymentSummary: "Payment summary",
        printInvoice: "Print Invoice", printedVia: "Printed via", language: "Document language",
    },
} as const;

export type DocText = { [K in keyof (typeof text)["id"]]: string };

export const docText = (lang: DocLang): DocText => text[lang];

/** Bahasa awal dari parameter ?lang= pada alamat; selain "en" dianggap Indonesia. */
export const initialDocLang = (url: string): DocLang => {
    const query = url.includes("?") ? url.slice(url.indexOf("?") + 1).split("#")[0] : "";
    return new URLSearchParams(query).get("lang") === "en" ? "en" : "id";
};

/** Terjemahan isian pengguna (judul, deskripsi item, catatan, syarat) untuk satu proses cetak; kuncinya teks sumber. */
export type DocTranslations = Record<string, string>;

/** Teks dalam bahasa dokumen; bila belum ada terjemahan English, teks asli tetap dipakai. */
export const translateDoc = (translations: DocTranslations | undefined, lang: DocLang, text: unknown): string => {
    const source = String(text ?? "");
    if (lang === "id") return source;
    return translations?.[source.trim()] ?? source;
};

/** Tambahkan ?lang=en (dan ?trk= bila ada terjemahan sementara) ke alamat cetak (hanya bila bukan Indonesia). */
export const withDocLang = (url: string, lang: DocLang, translationToken?: string | null): string => {
    if (lang === "id") return url;
    const [path, hash = ""] = url.split("#");
    const token = translationToken ? `&trk=${encodeURIComponent(translationToken)}` : "";
    return `${path}${path.includes("?") ? "&" : "?"}lang=${lang}${token}${hash ? `#${hash}` : ""}`;
};

/** Isian bebas yang tampil pada dokumen (tanpa duplikat dan tanpa yang kosong), untuk diterjemahkan saat cetak English. */
export const documentFreeTexts = (parts: unknown[]): string[] => {
    const seen = new Set<string>();
    for (const part of parts) {
        const text = String(part ?? "").trim();
        if (text) seen.add(text);
    }
    return [...seen];
};

export const docMoney = (lang: DocLang, value: unknown): string => {
    const number = Number(value || 0);
    if (lang === "en") return `IDR ${new Intl.NumberFormat("en-US", { maximumFractionDigits: 0 }).format(number)}`;
    return new Intl.NumberFormat("id-ID", { style: "currency", currency: "IDR", maximumFractionDigits: 0 }).format(number);
};

export const docDate = (lang: DocLang, value: unknown): string => {
    const match = String(value || "").match(/^(\d{4})-(\d{2})-(\d{2})/);
    if (!match) return "-";
    if (lang === "en") return new Intl.DateTimeFormat("en-GB", { day: "2-digit", month: "short", year: "numeric" }).format(new Date(Number(match[1]), Number(match[2]) - 1, Number(match[3])));
    return `${match[3]}-${match[2]}-${match[1]}`;
};

/**
 * Terjemahan sementara untuk satu proses cetak/unduh. Disimpan di browser (bukan di server atau data dokumen) dengan
 * token acak pada alamat cetak, lalu dibuang otomatis setelah beberapa menit.
 */
const TEMP_PREFIX = "doc-translation:";
const TEMP_MAX_AGE_MS = 10 * 60 * 1000;

const purgeExpired = () => {
    try {
        const now = Date.now();
        for (let index = localStorage.length - 1; index >= 0; index--) {
            const key = localStorage.key(index);
            if (!key?.startsWith(TEMP_PREFIX)) continue;
            const at = Number(JSON.parse(localStorage.getItem(key) || "{}")?.at || 0);
            if (!at || now - at > TEMP_MAX_AGE_MS) localStorage.removeItem(key);
        }
    } catch { /* penyimpanan browser tidak tersedia: abaikan */ }
};

export const saveTemporaryTranslations = (translations: DocTranslations): string | null => {
    const entries = Object.entries(translations).filter(([, value]) => value.trim());
    if (!entries.length) return null;
    try {
        purgeExpired();
        const token = Array.from(crypto.getRandomValues(new Uint8Array(9)), (byte) => byte.toString(16).padStart(2, "0")).join("");
        localStorage.setItem(TEMP_PREFIX + token, JSON.stringify({ at: Date.now(), map: Object.fromEntries(entries.map(([key, value]) => [key.trim(), value.trim()])) }));
        return token;
    } catch { return null; }
};

export const readTemporaryTranslations = (url: string): DocTranslations => {
    const query = url.includes("?") ? url.slice(url.indexOf("?") + 1).split("#")[0] : "";
    const token = new URLSearchParams(query).get("trk");
    if (!token || !/^[0-9a-f]{18}$/.test(token)) return {};
    try {
        const stored = JSON.parse(localStorage.getItem(TEMP_PREFIX + token) || "{}");
        if (!stored?.at || Date.now() - Number(stored.at) > TEMP_MAX_AGE_MS) return {};
        return stored.map && typeof stored.map === "object" ? stored.map : {};
    } catch { return {}; }
};
