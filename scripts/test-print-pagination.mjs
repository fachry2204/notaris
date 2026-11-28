import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import ts from 'typescript';
const source = await readFile(new URL('../resources/js/Utils/printPagination.ts', import.meta.url), 'utf8');
const { outputText } = ts.transpileModule(source, { compilerOptions: { module: ts.ModuleKind.ESNext } });
const { paginatePrintBody } = await import(`data:text/javascript;base64,${Buffer.from(outputText).toString('base64')}`);
assert.deepEqual(paginatePrintBody(100, 300, 500, []), [{ top: 100, bottom: 300 }]);
assert.deepEqual(paginatePrintBody(100, 100, 500, []), [{ top: 100, bottom: 100 }]);
assert.deepEqual(paginatePrintBody(100, 900, 500, [{ top: 450, bottom: 650 }]), [{ top: 100, bottom: 450 }, { top: 450, bottom: 900 }]);
const pages = paginatePrintBody(100, 2400, 500, [{ top: 100, bottom: 2300 }, { top: 590, bottom: 620 }, { top: 1080, bottom: 1110 }]);
assert.equal(pages[0].bottom, 590);
assert.equal(pages.at(-1).bottom, 2400);
pages.forEach((page, index) => {
    assert.ok(page.bottom > page.top && page.bottom - page.top <= 500);
    if (index) assert.equal(page.top, pages[index - 1].bottom);
});
assert.throws(() => paginatePrintBody(0, 100, 0, []));
console.log('Print pagination checks passed.');
