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
