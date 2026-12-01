import { paginatePrintBody } from "@/Utils/printPagination";

export async function downloadPrintPdf(printUrl: string, filename: string): Promise<void> {
    const frame = document.createElement("iframe");
    frame.title = "Menyiapkan PDF dokumen";
    Object.assign(frame.style, { position: "fixed", left: "0", top: "0", width: "794px", height: "1123px", opacity: "0", pointerEvents: "none", border: "0", zIndex: "-1" });
    try {
        const loaded = new Promise<void>((resolve, reject) => {
            frame.onload = () => resolve();
            frame.onerror = () => reject(new Error("Halaman cetak tidak dapat dimuat"));
        });
        frame.src = printUrl;
        document.body.appendChild(frame);
        await loaded;
        const doc = frame.contentDocument;
        if (!doc) throw new Error("Halaman cetak tidak tersedia");
        const main = await new Promise<HTMLElement>((resolve, reject) => {
            const find = () => {
                const element = doc.querySelector<HTMLElement>("main");
                const qr = element?.querySelector<HTMLImageElement>('img[alt="QR verifikasi dokumen"]');
                const images = element ? Array.from(element.querySelectorAll<HTMLImageElement>("img")) : [];
                if (element && qr?.complete && qr.naturalWidth && images.every((image) => image.complete && image.naturalWidth)) { clearInterval(timer); clearTimeout(timeout); resolve(element); }
            };
            const timer = window.setInterval(find, 100);
            const timeout = window.setTimeout(() => { clearInterval(timer); reject(new Error("Dokumen atau QR verifikasi belum siap")); }, 10000);
            find();
        });
        await doc.fonts.ready;
        const [{ default: html2canvas }, { jsPDF }] = await Promise.all([import("html2canvas"), import("jspdf")]);
        const canvas = await html2canvas(main, {
            scale: 2, backgroundColor: "#ffffff", useCORS: true, windowWidth: 794,
            ignoreElements: (element) => element.classList.contains("print:hidden"),
            onclone: (clonedDocument) => {
                const view = clonedDocument.defaultView;
                if (!view) return;
                // html2canvas menggambar teks sel tabel sekitar 5px lebih rendah dari tampilan layar sehingga menempel
                // pada garis bawah. Padding dipindah dari atas ke bawah (jumlah tetap) agar teks tampak di tengah.
                for (const cell of clonedDocument.querySelectorAll<HTMLElement>(".document-items-table th, .document-items-table td")) {
                    const style = view.getComputedStyle(cell);
                    const top = parseFloat(style.paddingTop) || 0;
                    const bottom = parseFloat(style.paddingBottom) || 0;
                    const shift = Math.min(5, top);
                    cell.style.setProperty("padding-top", `${top - shift}px`, "important");
                    cell.style.setProperty("padding-bottom", `${bottom + shift}px`, "important");
                }
                for (const element of clonedDocument.querySelectorAll<HTMLElement>("*")) {
                    const computed = view.getComputedStyle(element);
                    for (const property of ["color", "background-color", "border-top-color", "border-right-color", "border-bottom-color", "border-left-color"]) {
                        const original = computed.getPropertyValue(property);
                        const converted = original.replace(/color\(srgb\s+([\d.]+)\s+([\d.]+)\s+([\d.]+)(?:\s*\/\s*([\d.]+))?\)/g, (_match, r, g, b, a) => `rgba(${Math.round(Number(r) * 255)}, ${Math.round(Number(g) * 255)}, ${Math.round(Number(b) * 255)}, ${a ?? 1})`);
                        if (converted !== original) element.style.setProperty(property, converted, "important");
                    }
                }
            },
        });
        const pdf = new jsPDF({ unit: "mm", format: "a4" });
        const pageWidth = 190;
        const pageHeight = 277;
        const pixelsPerPage = Math.floor(canvas.width * pageHeight / pageWidth);
        const bounds = main.getBoundingClientRect();
        const repeatingHeader = main.querySelector<HTMLElement>("[data-pdf-header]");
        const repeatingFooter = main.querySelector<HTMLElement>("[data-pdf-footer]");
        if (repeatingHeader && repeatingFooter) {
            const toRange = (element: Element) => {
                const rect = element.getBoundingClientRect();
                return { top: Math.round((rect.top - bounds.top) * 2), bottom: Math.round((rect.bottom - bounds.top) * 2) };
            };
            const header = toRange(repeatingHeader);
            const footer = toRange(repeatingFooter);
            // Leave room for font descenders and html2canvas's text baseline rounding.
            const bleed = 32;
            footer.bottom = Math.min(canvas.height, footer.bottom + bleed);
            const pixelsPerMm = canvas.width / pageWidth;
            const headerHeight = (header.bottom - header.top) / pixelsPerMm;
            const footerHeight = (footer.bottom - footer.top) / pixelsPerMm;
            const gap = 4;
            const bodyTop = 10 + headerHeight + gap;
            const footerTop = 297 - 10 - footerHeight;
            const capacity = Math.floor((footerTop - gap - bodyTop) * pixelsPerMm);
            const footerMargin = parseFloat(doc.defaultView?.getComputedStyle(repeatingFooter).marginTop || "0") || 0;
            let bodyBottom = Math.max(header.bottom, Math.min(footer.top, Math.round(footer.top - footerMargin * 2 + bleed)));
            let bodyInkBottom = bodyBottom;
            // Do not turn trailing layout whitespace into a page with only header/footer.
            const rendered = canvas.getContext("2d");
            if (rendered && bodyBottom > header.bottom) {
                const height = bodyBottom - header.bottom;
                const pixels = rendered.getImageData(0, header.bottom, canvas.width, height).data;
                scan: for (let row = height - 1; row >= 0; row--) {
                    for (let column = 0; column < canvas.width; column++) {
                        const pixel = (row * canvas.width + column) * 4;
                        if (pixels[pixel + 3] && Math.min(pixels[pixel], pixels[pixel + 1], pixels[pixel + 2]) < 180) {
                            bodyInkBottom = header.bottom + row + 1;
                            bodyBottom = Math.min(bodyBottom, header.bottom + row + 5);
                            break scan;
                        }
                    }
                }
            }
            // Text boxes can be split line by line (see the text-line blocks below), so they are not kept whole.
            const blocks = Array.from(main.querySelectorAll("tr, thead, dl, section, li, .mt-16, .document-signoff"))
                .filter(element => !repeatingHeader.contains(element) && !repeatingFooter.contains(element))
                .filter(element => !element.classList.contains("document-text-box"))
                .map(toRange);
            // Also protect individual text lines inside sections taller than a page.
            const walker = doc.createTreeWalker(main, NodeFilter.SHOW_TEXT);
            while (walker.nextNode()) {
                const node = walker.currentNode;
                if (!node.textContent?.trim() || node.parentElement?.closest('[class~="print:hidden"]') || repeatingHeader.contains(node) || repeatingFooter.contains(node)) continue;
                const range = doc.createRange();
                range.selectNodeContents(node);
                for (const rect of Array.from(range.getClientRects())) {
                    if (rect.height) blocks.push({ top: Math.floor((rect.top - bounds.top) * 2), bottom: Math.ceil((rect.bottom - bounds.top) * 2) });
                }
            }
            const draw = (top: number, bottom: number, y: number) => {
                if (bottom <= top) return;
                const slice = document.createElement("canvas");
                slice.width = canvas.width;
                slice.height = bottom - top;
                const context = slice.getContext("2d");
                if (!context) throw new Error("Gagal menyusun halaman PDF");
                context.fillStyle = "#ffffff";
                context.fillRect(0, 0, slice.width, slice.height);
                context.drawImage(canvas, 0, top, canvas.width, slice.height, 0, 0, canvas.width, slice.height);
                pdf.addImage(slice.toDataURL("image/jpeg", 0.95), "JPEG", 10, y, pageWidth, slice.height / pixelsPerMm);
            };
            const pages = paginatePrintBody(header.bottom, bodyBottom, capacity, blocks);
            while (pages.length > 1 && pages[pages.length - 1].top >= bodyInkBottom) pages.pop();
            pages.forEach((body, index) => {
                if (index) pdf.addPage();
                draw(header.top, header.bottom, 10);
                draw(body.top, body.bottom, bodyTop);
                draw(footer.top, footer.bottom, footerTop);
            });
            pdf.save(filename);
            return;
        }
        const avoidBreaks = Array.from(main.querySelectorAll("tr, footer, header, dl, section, .mt-16"))
            .map((element) => { const rect = element.getBoundingClientRect(); return { top: (rect.top - bounds.top) * 2, bottom: (rect.bottom - bounds.top) * 2 }; })
            .filter((item) => item.bottom - item.top < pixelsPerPage);
        let offset = 0;
        while (offset < canvas.height) {
            let end = Math.min(offset + pixelsPerPage, canvas.height);
            if (end < canvas.height) {
                const overlapping = avoidBreaks.filter((item) => item.top < end && item.bottom > end && item.top > offset + pixelsPerPage * 0.35);
                if (overlapping.length) end = Math.floor(Math.min(...overlapping.map((item) => item.top)));
            }
            const slice = document.createElement("canvas");
            slice.width = canvas.width;
            slice.height = end - offset;
            const context = slice.getContext("2d");
            if (!context) throw new Error("Gagal menyusun halaman PDF");
            context.fillStyle = "#ffffff";
            context.fillRect(0, 0, slice.width, slice.height);
            context.drawImage(canvas, 0, offset, canvas.width, slice.height, 0, 0, canvas.width, slice.height);
            if (offset > 0) pdf.addPage();
            pdf.addImage(slice.toDataURL("image/jpeg", 0.95), "JPEG", 10, 10, pageWidth, slice.height * pageWidth / canvas.width);
            offset = end;
        }
        pdf.save(filename);
    } finally {
        frame.remove();
    }
}
