export type PrintRange = { top: number; bottom: number };

/** Partition only the document body; page furniture is drawn separately. */
export function paginatePrintBody(start: number, bottom: number, capacity: number, blocks: PrintRange[]): PrintRange[] {
    if (!Number.isFinite(capacity) || capacity <= 0) throw new Error("Area isi PDF tidak tersedia");
    const pages: PrintRange[] = [];
    let offset = start;
    while (offset < bottom) {
        let end = Math.min(offset + capacity, bottom);
        if (end < bottom) {
            // Repeat until the cut no longer crosses an eligible nested block.
            while (true) {
                // Any eligible block that starts after this page's first row and straddles the cut moves to the next page.
                const overlaps = blocks.filter(block => block.bottom - block.top <= capacity && block.top < end && block.bottom > end && block.top > offset + 2);
                if (!overlaps.length) break;
                const earlier = Math.floor(Math.min(...overlaps.map(block => block.top)));
                if (earlier >= end) break;
                end = earlier;
            }
        }
        pages.push({ top: offset, bottom: end });
        offset = end;
    }
    return pages.length ? pages : [{ top: start, bottom: start }];
}
