/**
 * Bahasa label pada dokumen cetak (quotation dan invoice). Hanya teks tetap yang diterjemahkan;
 * isian pengguna (judul, deskripsi item, catatan, syarat) diterjemahkan lewat DocumentTranslationService; nama tampil apa adanya.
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

/** Terjemahan isian pengguna (judul, deskripsi item, catatan, syarat) yang disiapkan server; kuncinya teks sumber. */
export type DocTranslations = Record<string, string>;

/** Teks dalam bahasa dokumen; bila belum ada terjemahan English, teks asli tetap dipakai. */
export const translateDoc = (translations: DocTranslations | undefined, lang: DocLang, text: unknown): string => {
    const source = String(text ?? "");
    if (lang === "id") return source;
    return translations?.[source.trim()] ?? source;
};

/** Tambahkan ?lang=en ke alamat cetak (hanya bila bukan Indonesia). */
export const withDocLang = (url: string, lang: DocLang): string => {
    if (lang === "id") return url;
    const [path, hash = ""] = url.split("#");
    return `${path}${path.includes("?") ? "&" : "?"}lang=${lang}${hash ? `#${hash}` : ""}`;
};

export const docMoney = (lang: DocLang, value: unknown): string => {
    const number = Number(value || 0);
    if (lang === "en") return `Rp ${new Intl.NumberFormat("en-US", { maximumFractionDigits: 0 }).format(number)}`;
    return new Intl.NumberFormat("id-ID", { style: "currency", currency: "IDR", maximumFractionDigits: 0 }).format(number);
};

export const docDate = (lang: DocLang, value: unknown): string => {
    const match = String(value || "").match(/^(\d{4})-(\d{2})-(\d{2})/);
    if (!match) return "-";
    if (lang === "en") return new Intl.DateTimeFormat("en-GB", { day: "2-digit", month: "short", year: "numeric" }).format(new Date(Number(match[1]), Number(match[2]) - 1, Number(match[3])));
    return `${match[3]}-${match[2]}-${match[1]}`;
};
