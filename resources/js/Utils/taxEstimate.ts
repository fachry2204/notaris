export const TAX_ESTIMATE_NOTE = "(Perda DKI Jkt 1/2024, NPOPTKP 250 juta hanya berlaku untuk perolehan hak pertama kali)";
export type TaxEstimate = { pphBase: number; pphRate: number; bphtbBase: number; bphtbRate: number };
export const emptyTaxEstimate = (): TaxEstimate => ({ pphBase: 0, pphRate: 0, bphtbBase: 0, bphtbRate: 0 });
const amount = (value: number) => new Intl.NumberFormat("id-ID", { maximumFractionDigits: 2 }).format(value);
const tax = (base: number, rate: number) => Math.round(base * rate) / 100;
const blockPattern = /Estimasi Pajak-pajak\r?\nPPh : Rp ([\d.,]+) x ([\d.,]+)% = Rp [\d.,]+\r?\nBPHTB : Rp ([\d.,]+) x ([\d.,]+)% = Rp [\d.,]+\r?\nTotal Pajak : Rp [\d.,]+\r?\n\(Perda DKI Jkt 1\/2024, NPOPTKP 250 juta hanya berlaku untuk perolehan hak pertama kali\)/;
const fromIndonesian = (value: string) => Number(value.replace(/\./g, "").replace(",", "."));
export function readTaxEstimate(notes: string): TaxEstimate {
    const match = notes.match(blockPattern);
    return match ? { pphBase: fromIndonesian(match[1]), pphRate: fromIndonesian(match[2]), bphtbBase: fromIndonesian(match[3]), bphtbRate: fromIndonesian(match[4]) } : emptyTaxEstimate();
}
export function taxEstimateTotals(value: TaxEstimate) {
    const pph = tax(value.pphBase, value.pphRate);
    const bphtb = tax(value.bphtbBase, value.bphtbRate);
    return { pph, bphtb, total: Math.round((pph + bphtb) * 100) / 100 };
}
export function taxEstimateText(value: TaxEstimate): string {
    const { pph, bphtb, total } = taxEstimateTotals(value);
    return ["Estimasi Pajak-pajak", `PPh : Rp ${amount(value.pphBase)} x ${amount(value.pphRate)}% = Rp ${amount(pph)}`, `BPHTB : Rp ${amount(value.bphtbBase)} x ${amount(value.bphtbRate)}% = Rp ${amount(bphtb)}`, `Total Pajak : Rp ${amount(total)}`, TAX_ESTIMATE_NOTE].join("\n");
}
export function updateTaxEstimate(notes: string, value: TaxEstimate): string {
    const block = taxEstimateText(value);
    return blockPattern.test(notes) ? notes.replace(blockPattern, block) : [block, notes].filter(Boolean).join("\n\n");
}
