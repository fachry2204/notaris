export const DEFAULT_DOCUMENT_TERMS = [
    "- Apabila akan lanjut proses diwajibkan DP 50 % dari total pembayaran,",
    "- Biaya diatas belum termasuk jika ada kekurangan bayar pajak dari Kpp/ dispenda, HPL, PNBP BN, ganti nama bank, roya tambahan, kembali batas, peningkatan Hak, Balik Nama Waris, dll (jika ada).",
    "- Apabila ada tunggakan PBB sebelum AJB & Balik Nama, maka menjadi tanggung jawab Penjual.",
    "- Apabila berkas asli akan dikirimkan ke alamat Klien, maka biaya pengiriman akan  dibayarkan oleh Klien,",
    "- Biaya ini dibayarkan sebelum/sesaat setelah tandatangan akta,",
    "- Khusus PPh & BPHTB wajib dibayarkan sebelum AJB.",
].join("\n");

export const DEFAULT_INVOICE_TERMS = [
    "Biaya ini dibayarkan sebelum/sesaat setelah tandatangan akta.",
    "- Apabila berkas asli akan dikirimkan ke alamat klien, maka biaya pengiriman akan dibayarkan oleh klien.",
].join("\n");

// Replace the previous shared default without discarding individually edited terms.
export function invoiceTerms(value?: string | null): string {
    const normalize = (text: string) => text.replace(/\s+/g, " ").trim().toLowerCase();
    if (!value?.trim()) return "";
    return normalize(value) === normalize(DEFAULT_DOCUMENT_TERMS)
        ? DEFAULT_INVOICE_TERMS
        : value;
}

const join = (lines: string[]) => lines.join("\n");

export const QUOTATION_TERM_PRESETS: { label: string; text: string }[] = [
    { label: "AJB", text: DEFAULT_DOCUMENT_TERMS },
    {
        label: "Balik Nama Waris",
        text: join([
            "- Apabila lanjut proses maka wajib DP 50 % dari total pembayaran,",
            "- Biaya tersebut belum termasuk SPS/PNBP pajak ke Negara, diketahui saat berkas masuk ke loket BPN.",
            "- Biaya diatas belum termasuk jika ada kekurangan bayar pajak dari Kpp/ dispenda, HPL, PNBP BN, ganti nama bank, roya tambahan, kembali batas, peningkatan Hak, dll (jika ada).",
            "- Apabila ada tunggakan PBB sebelum Balik Nama Waris, maka menjadi tanggung jawab Klien.",
            "- Apabila berkas asli akan dikirimkan ke alamat Klien, maka biaya pengiriman akan dibayarkan oleh Klien,",
            "- Biaya ini dibayarkan sebelum/sesaat setelah Balik Nama Waris,",
            "- Khusus BPHTB wajib dibayarkan sebelum Balik Nama Waris.",
        ]),
    },
    {
        label: "Notaris",
        text: join([
            "- Apabila lanjut proses maka wajib DP 50 % dari total pembayaran",
            "- Biaya ini dibayarkan sebelum/sesaat setelah tandatangan akta.",
            "- Apabila Berkas Asli akan dikirimkan ke alamat Klien, maka biaya pengiriman akan dibayarkan oleh Klien",
        ]),
    },
];
