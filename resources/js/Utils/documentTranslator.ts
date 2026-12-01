/**
 * Saran terjemahan Indonesia → English untuk isian dokumen (judul, deskripsi item, catatan, syarat) dari kamus istilah
 * notaris yang tersimpan di aplikasi. Tidak ada data yang dikirim ke luar dan tidak ada yang disimpan; hasilnya hanya
 * menjadi isian awal pada formulir terjemahan yang tetap bisa diedit pengguna sebelum cetak/unduh.
 */
export type SuggestionStatus = "full" | "partial" | "none";
export type Suggestion = { text: string; status: SuggestionStatus };

/** Samakan variasi penulisan: huruf besar/kecil, spasi, tanda "- ", tanda baca akhir, "50 %" dan "Kpp/ dispenda". */
const normalize = (value: string): string => value
    .toLowerCase()
    .replace(/\s+/g, " ")
    .replace(/\s*\/\s*/g, "/")
    .replace(/\s+%/g, "%")
    .replace(/^[-•*\s]+/, "")
    .replace(/[\s,.;:]+$/, "")
    .trim();

/** Kalimat baku (syarat dan ketentuan bawaan) → terjemahan utuh. Kunci ditulis biasa lalu dinormalkan. */
const SENTENCE_SOURCE: [string[], string][] = [
    [["Apabila akan lanjut proses diwajibkan DP 50 % dari total pembayaran", "Apabila lanjut proses maka wajib DP 50 % dari total pembayaran"],
        "If you wish to proceed, a 50% down payment of the total payment is required"],
    [["Biaya diatas belum termasuk jika ada kekurangan bayar pajak dari Kpp/ dispenda, HPL, PNBP BN, ganti nama bank, roya tambahan, kembali batas, peningkatan Hak, Balik Nama Waris, dll (jika ada)"],
        "The above fee does not include any underpaid taxes to the Tax Office (KPP)/regional revenue office (Dispenda), HPL, PNBP BN, bank name change, additional roya (mortgage release), boundary restoration, rights upgrade, inheritance title transfer, etc. (if any)"],
    [["Biaya diatas belum termasuk jika ada kekurangan bayar pajak dari Kpp/ dispenda, HPL, PNBP BN, ganti nama bank, roya tambahan, kembali batas, peningkatan Hak, dll (jika ada)"],
        "The above fee does not include any underpaid taxes to the Tax Office (KPP)/regional revenue office (Dispenda), HPL, PNBP BN, bank name change, additional roya (mortgage release), boundary restoration, rights upgrade, etc. (if any)"],
    [["Biaya tersebut belum termasuk SPS/PNBP pajak ke Negara, diketahui saat berkas masuk ke loket BPN"],
        "The above fee does not include SPS/PNBP and taxes payable to the State, which are determined when the documents are submitted at the BPN counter"],
    [["Apabila ada tunggakan PBB sebelum AJB & Balik Nama, maka menjadi tanggung jawab Penjual"],
        "If there are any outstanding Land and Building Tax (PBB) arrears before the Deed of Sale and Purchase (AJB) and title transfer, they shall be the Seller's responsibility"],
    [["Apabila ada tunggakan PBB sebelum Balik Nama Waris, maka menjadi tanggung jawab Klien"],
        "If there are any outstanding Land and Building Tax (PBB) arrears before the inheritance title transfer, they shall be the Client's responsibility"],
    [["Apabila berkas asli akan dikirimkan ke alamat Klien, maka biaya pengiriman akan dibayarkan oleh Klien"],
        "If the original documents are to be sent to the Client's address, the shipping cost will be paid by the Client"],
    [["Biaya ini dibayarkan sebelum/sesaat setelah tandatangan akta"],
        "This fee is payable before/immediately after the signing of the deed"],
    [["Biaya ini dibayarkan sebelum/sesaat setelah Balik Nama Waris"],
        "This fee is payable before/immediately after the inheritance title transfer"],
    [["Khusus PPh & BPHTB wajib dibayarkan sebelum AJB"],
        "Specifically, Income Tax (PPh) and Land and Building Rights Acquisition Duty (BPHTB) must be paid before the Deed of Sale and Purchase (AJB)"],
    [["Khusus BPHTB wajib dibayarkan sebelum Balik Nama Waris"],
        "Specifically, the Land and Building Rights Acquisition Duty (BPHTB) must be paid before the inheritance title transfer"],
];
const SENTENCES = new Map<string, string>(SENTENCE_SOURCE.flatMap(([keys, english]) => keys.map((key) => [normalize(key), english] as [string, string])));

/** Istilah dan frasa notaris → English (huruf kecil; huruf besar/kapital mengikuti teks sumber). */
const PHRASES: Record<string, string> = {
    // Akta dan dokumen
    "akta keterangan hak waris": "deed of heirship certificate", "akta pernyataan waris": "inheritance statement deed",
    "keterangan hak waris": "certificate of inheritance rights", "surat keterangan waris": "certificate of heirship",
    "akta pendirian": "deed of establishment", "akta perubahan": "deed of amendment", "akta jual beli": "deed of sale and purchase",
    "perjanjian pengikatan jual beli": "sale and purchase binding agreement", "pengikatan jual beli": "sale and purchase binding agreement",
    "akta hibah": "deed of grant", "akta kuasa": "deed of power of attorney", "surat kuasa": "power of attorney",
    "akta pembagian hak bersama": "deed of division of joint rights", "akta pemberian hak tanggungan": "deed of mortgage right grant",
    "hak tanggungan": "mortgage right", "akta pernyataan keputusan rapat": "deed of statement of meeting resolutions",
    "pernyataan keputusan rapat": "statement of meeting resolutions", "keputusan rapat": "meeting resolutions",
    "perubahan anggaran dasar": "amendment to the articles of association", "anggaran dasar": "articles of association",
    "akta": "deed", "wasiat": "will", "ahli waris": "heir", "waris": "inheritance",
    // Badan usaha
    "perseroan terbatas": "limited liability company", "persekutuan komanditer": "limited partnership", "perseroan komanditer": "limited partnership",
    "yayasan": "foundation", "perkumpulan": "association", "koperasi": "cooperative", "badan hukum": "legal entity",
    "non badan hukum": "non-legal entity", "izin usaha": "business license",
    // Proses
    "pendirian": "establishment", "perubahan": "amendment", "pembubaran": "dissolution", "penggabungan sertifikat": "certificate merger",
    "penggabungan": "merger", "peleburan": "consolidation", "pengambilalihan": "acquisition", "pemecahan sertifikat": "certificate splitting",
    "peningkatan hak": "rights upgrade", "balik nama waris": "inheritance title transfer", "balik nama": "title transfer",
    "pengecekan sertifikat": "certificate verification", "pengecekan wasiat": "will verification", "pengecekan": "verification", "pendaftaran": "registration",
    "pengesahan": "ratification", "persetujuan": "approval", "legalisasi": "legalization", "pengurusan": "processing", "roya": "roya (mortgage release)",
    "sertifikat": "certificate", "paket": "package",
    // Hak atas tanah
    "hak milik": "freehold title", "hak guna bangunan": "building use right", "hak guna usaha": "cultivation right", "hak pakai": "right of use",
    "tanah": "land", "bangunan": "building", "rumah": "house", "ruko": "shophouse", "apartemen": "apartment",
    // Biaya
    "jasa notaris": "notarial services", "biaya notaris": "notary fee", "biaya pengiriman": "shipping cost", "biaya pengurusan": "processing fee",
    "bea perolehan hak atas tanah dan bangunan": "land and building rights acquisition duty", "pajak penghasilan": "income tax",
    "pajak": "tax", "honorarium": "fee", "biaya": "fee", "tidak termasuk": "not included", "termasuk": "included",
    // Pihak
    "penjual": "seller", "pembeli": "buyer", "klien": "client", "pemberi kuasa": "principal", "penerima kuasa": "attorney",
    // Penghubung dan kata yang sudah English
    "atas nama": "on behalf of", "dan": "and", "atau": "or", "dengan": "with", "untuk": "for", "serta": "and",
    "include": "include", "exclude": "exclude", "notes": "notes",
};
const escapeRegex = (value: string) => value.replace(/[.*+?^${}()|[\]\\]/g, "\\$&");
const PHRASE_PATTERN = new RegExp(
    `(?<![\\p{L}\\p{N}])(${Object.keys(PHRASES).sort((a, b) => b.length - a.length).map(escapeRegex).join("|")})(?![\\p{L}\\p{N}])`,
    "giu",
);

/** Ikuti gaya penulisan sumber: HURUF BESAR tetap besar, awal kalimat tetap kapital. */
const matchCase = (source: string, english: string): string => {
    if (/\p{L}/u.test(source) && source === source.toUpperCase()) return english.toUpperCase();
    return /^\p{Lu}/u.test(source) ? english.charAt(0).toUpperCase() + english.slice(1) : english;
};

/** Terjemahkan satu baris; `complete` bernilai true bila tidak ada kata Indonesia yang tersisa. */
const translateLine = (line: string): { text: string; matched: boolean; complete: boolean } => {
    const prefix = line.match(/^\s*(?:[-•*]|\d+[.)])?\s*/u)?.[0] ?? "";
    const body = line.slice(prefix.length);
    const suffix = body.match(/[\s,.;:]*$/u)?.[0] ?? "";
    const core = body.slice(0, body.length - suffix.length);
    if (!core) return { text: line, matched: false, complete: true };

    const sentence = SENTENCES.get(normalize(core));
    if (sentence) return { text: prefix + sentence + suffix, matched: true, complete: true };

    let matched = false;
    let leftover = false;
    let result = "";
    let cursor = 0;
    for (const match of core.matchAll(PHRASE_PATTERN)) {
        const index = match.index ?? 0;
        const between = core.slice(cursor, index);
        if (/\p{L}/u.test(between)) leftover = true;
        result += between + matchCase(match[0], PHRASES[match[0].toLowerCase()]);
        cursor = index + match[0].length;
        matched = true;
    }
    const rest = core.slice(cursor);
    if (/\p{L}/u.test(rest)) leftover = true;
    result += rest;
    return { text: matched ? prefix + result + suffix : line, matched, complete: !leftover };
};

/** Saran terjemahan satu isian (boleh beberapa baris). */
export function suggestTranslation(source: string): Suggestion {
    const lines = source.split("\n").map(translateLine);
    const content = lines.filter((line, index) => source.split("\n")[index].trim());
    if (!content.some((line) => line.matched)) return { text: "", status: "none" };
    return { text: lines.map((line) => line.text).join("\n"), status: content.every((line) => line.matched && line.complete) ? "full" : "partial" };
}
