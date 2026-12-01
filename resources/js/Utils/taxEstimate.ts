export const TAX_ESTIMATE_NOTE = "(Perda DKI Jkt 1/2024, NPOPTKP 250 juta hanya berlaku untuk perolehan hak pertama kali)";
export type TaxEstimate = { totalNjop: number; receiptAmount: number; pphBase: number; pphRate: number; bphtbBase: number; bphtbRate: number };
export const emptyTaxEstimate = (): TaxEstimate => ({ totalNjop: 0, receiptAmount: 0, pphBase: 0, pphRate: 0, bphtbBase: 0, bphtbRate: 0 });
const amount = (value: number) => new Intl.NumberFormat("id-ID", { maximumFractionDigits: 2 }).format(value);
const tax = (base: number, rate: number) => Math.round(base * rate) / 100;
const blockPattern = /Estimasi Pajak-pajak\r?\n(?:Total NJOP : Rp ([\d.,]+)\r?\n(?:Nilai Transaksi|Kwitansi) : Rp ([\d.,]+)\r?\n)?PPh : Rp ([\d.,]+) x ([\d.,]+)%(?: = Rp [\d.,]+)?\r?\n(?:Total : Rp [\d.,]+\r?\n)?BPHTB : Rp ([\d.,]+) x ([\d.,]+)%(?: = Rp [\d.,]+)?\r?\n(?:Total : Rp [\d.,]+\r?\n)?Total Pajak : Rp [\d.,]+\r?\n\(Perda DKI Jkt 1\/2024, NPOPTKP 250 juta hanya berlaku untuk perolehan hak pertama kali\)/;
const fromIndonesian = (value: string) => Number(value.replace(/\./g, "").replace(",", "."));
const valuationPattern = /^Total NJOP : Rp ([\d.,]+)\r?\n(?:Nilai Transaksi|Kwitansi) : Rp ([\d.,]+)(?=\r?\n|$)/m;
export function readTaxEstimate(notes: string): TaxEstimate {
    const match = notes.match(blockPattern);
    const valuation = notes.match(valuationPattern);
    return {
        totalNjop: fromIndonesian(valuation?.[1] || '0'),
        receiptAmount: fromIndonesian(valuation?.[2] || '0'),
        pphBase: fromIndonesian(match?.[3] || '0'), pphRate: fromIndonesian(match?.[4] || '0'),
        bphtbBase: fromIndonesian(match?.[5] || '0'), bphtbRate: fromIndonesian(match?.[6] || '0'),
    };
}
export function updateNjopReceipt(notes: string, value: Pick<TaxEstimate, 'totalNjop' | 'receiptAmount'>): string {
    const block = `Total NJOP : Rp ${amount(value.totalNjop)}\nNilai Transaksi : Rp ${amount(value.receiptAmount)}`;
    return arrangeEstimateNotes(valuationPattern.test(notes) ? notes.replace(valuationPattern, block) : [block, notes].filter(Boolean).join('\n\n'));
}
function arrangeEstimateNotes(notes: string): string {
    const taxBlock = notes.match(blockPattern);
    const valuation = notes.match(valuationPattern);
    if (!taxBlock || !valuation) return notes;
    const ranges = [taxBlock, valuation].map(match => ({ start: match.index!, end: match.index! + match[0].length })).sort((a, b) => a.start - b.start);
    const [first, second] = ranges;
    let remainder: string;
    // Remove only the recognized blocks and their separator, preserving manual notes.
    if (second.start <= first.end || /^[\s=]*$/.test(notes.slice(first.end, second.start))) {
        remainder = notes.slice(0, first.start) + notes.slice(Math.max(first.end, second.end));
    } else {
        remainder = notes.slice(0, first.start) + notes.slice(first.end, second.start) + notes.slice(second.end);
    }
    const values = readTaxEstimate(notes);
    const combined = [`Total NJOP : Rp ${amount(values.totalNjop)}`, `Nilai Transaksi : Rp ${amount(values.receiptAmount)}`, '================================', taxEstimateText(values)].join('\n');
    return [combined, remainder.trim()].filter(Boolean).join('\n\n');
}
export function taxEstimateTotals(value: Pick<TaxEstimate, 'pphBase' | 'pphRate' | 'bphtbBase' | 'bphtbRate'>) {
    const pph = tax(value.pphBase, value.pphRate);
    const bphtb = tax(value.bphtbBase, value.bphtbRate);
    return { pph, bphtb, total: Math.round((pph + bphtb) * 100) / 100 };
}
export function taxEstimateText(value: TaxEstimate): string {
    const { pph, bphtb, total } = taxEstimateTotals(value);
    return ["Estimasi Pajak-pajak", `PPh : Rp ${amount(value.pphBase)} x ${amount(value.pphRate)}%`, `Total : Rp ${amount(pph)}`, `BPHTB : Rp ${amount(value.bphtbBase)} x ${amount(value.bphtbRate)}%`, `Total : Rp ${amount(bphtb)}`, `Total Pajak : Rp ${amount(total)}`, TAX_ESTIMATE_NOTE].join("\n");
}
export function updateTaxEstimate(notes: string, value: TaxEstimate): string {
    const block = taxEstimateText(value);
    let updated = blockPattern.test(notes) ? notes.replace(blockPattern, block) : [block, notes].filter(Boolean).join("\n\n");
    // Older notes kept NJOP/Kwitansi inside the tax block. Preserve them when editing taxes.
    if (valuationPattern.test(notes) && !valuationPattern.test(updated)) updated = updateNjopReceipt(updated, readTaxEstimate(notes));
    return arrangeEstimateNotes(updated);
}
