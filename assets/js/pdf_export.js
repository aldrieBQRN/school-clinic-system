/**
 * Shared PDF export for list pages.
 * Fetches every row matching the current filters, then lays the table out
 * page by page so long lists and long text are never cut off.
 */

(function() {
    'use strict';

    // Letter landscape with 0.5in margins is 960 x 720 CSS pixels.
    const PAGE_WIDTH = 960;
    const PAGE_HEIGHT = 719.8;
    const FOOTER_HEIGHT = 26;
    const MAX_WORD = 30; // Longer words get break points so they can wrap
    const MAX_CELL_TEXT = 1200; // Longer text continues on a following row
    const PAGES_PER_CANVAS = 6; // Keeps each canvas well below browser size limits

    const STYLES = `
        .html2pdf__container { margin-left: 0 !important; } /* centering shifts the capture when a scrollbar is present */
        .pdf-export { width: ${PAGE_WIDTH}px; background: #fff; color: #2D4A38; font-family: 'Outfit', 'Segoe UI', sans-serif; }
        .pdf-export * { font-variant-numeric: normal !important; }
        .pdf-page { position: relative; width: ${PAGE_WIDTH}px; box-sizing: border-box; background: #fff; }
        .pdf-page-footer { position: absolute; left: 0; right: 0; bottom: 0; text-align: right; font-size: 11px; color: #4F6D5D; }
        .pdf-table { width: ${PAGE_WIDTH}px; border-collapse: collapse; text-align: left; font-size: 13px; }
        .pdf-table th, .pdf-table td { padding: 10px 12px; border-bottom: 1px solid #D8E6DD; vertical-align: top; white-space: normal; line-height: 1.4; }
        .pdf-table th { background: #F0F4F1; font-size: 11px; font-weight: 700; color: #4F6D5D; text-transform: uppercase; letter-spacing: 0.5px; white-space: nowrap; }
        .pdf-table td[data-label$="ID"], .pdf-table td[data-label*="Date"], .pdf-table td[data-label="Age"], .pdf-table td[data-label="Vitals"] { white-space: nowrap; font-family: inherit !important; }
        .pdf-table td[data-label="Diagnosis"], .pdf-table td[data-label="Complaint"], .pdf-table td[data-label="Patient Details"] { min-width: 120px; }
        .pdf-table td[data-label="Username"] { font-family: inherit !important; }
        .pdf-table .med-name, .pdf-table .stock-count { font-size: 13px; }
        .pdf-table .med-category { font-size: 11px; }
    `;

    function nextFrame() {
        return new Promise(resolve => setTimeout(resolve, 0));
    }

    // Remove screen-only styling that truncates or pins cells.
    function cleanTable(table) {
        table.querySelectorAll('.action-col, td[data-label="Actions"]').forEach(el => el.remove());
        table.querySelectorAll('thead th').forEach(th => {
            if (th.textContent.trim().toLowerCase() === 'actions') th.remove();
        });
        table.querySelectorAll('th, td, td *').forEach(el => {
            ['whiteSpace', 'overflow', 'textOverflow', 'maxWidth', 'width'].forEach(prop => el.style[prop] = '');
        });
        table.removeAttribute('id');
        table.removeAttribute('style');
        table.className = 'pdf-table';
        addBreakPoints(table);
        splitLongRows(table);
        return table;
    }

    function textNodesOf(element) {
        const walker = document.createTreeWalker(element, NodeFilter.SHOW_TEXT);
        const nodes = [];
        while (walker.nextNode()) nodes.push(walker.currentNode);
        return nodes;
    }

    // The canvas renderer cannot break inside a word, so add invisible break points.
    function addBreakPoints(table) {
        const longWord = new RegExp('([^ \t\r\n]{' + MAX_WORD + '})(?=[^ \t\r\n])', 'g');
        table.querySelectorAll('tbody td').forEach(cell => {
            textNodesOf(cell).forEach(node => {
                node.nodeValue = node.nodeValue.replace(longWord, '$1\u200B');
            });
        });
    }

    // Split very long text into continuation rows so no line is cut by a page edge.
    function splitLongRows(table) {
        Array.from(table.tBodies[0].rows).forEach(row => {
            const cells = Array.from(row.cells);
            const index = cells.findIndex(cell => cell.textContent.length > MAX_CELL_TEXT);
            if (index === -1) return;

            const node = textNodesOf(cells[index]).sort((a, b) => b.length - a.length)[0];
            const pieces = [];
            let rest = node.nodeValue.trim();
            while (rest.length > MAX_CELL_TEXT) {
                let cut = rest.lastIndexOf(' ', MAX_CELL_TEXT);
                if (cut < MAX_CELL_TEXT / 2) cut = MAX_CELL_TEXT;
                pieces.push(rest.slice(0, cut));
                rest = rest.slice(cut).trim();
            }
            pieces.push(rest);

            // Anything after the long text (such as the "Dispensed" line) stays at the end.
            const trailing = [];
            while (node.nextSibling) {
                trailing.push(node.nextSibling);
                node.nextSibling.remove();
            }

            node.nodeValue = pieces[0];
            let last = row;
            pieces.slice(1).forEach(piece => {
                const next = row.cloneNode(false);
                cells.forEach((cell, i) => {
                    const copy = cell.cloneNode(false);
                    if (i === index) copy.textContent = piece;
                    next.appendChild(copy);
                });
                Array.from(last.cells).forEach(cell => cell.style.borderBottom = 'none');
                last.after(next);
                last = next;
            });
            last.cells[index].append(...trailing);
        });
    }

    async function fetchExportDocument() {
        const url = new URL(window.location.href);
        ['page', 'success', 'error'].forEach(param => url.searchParams.delete(param));
        url.searchParams.set('export', '1');

        const response = await fetch(url);
        if (!response.ok) throw new Error('Export request failed: ' + response.status);
        return new DOMParser().parseFromString(await response.text(), 'text/html');
    }

    function buildPages(host, header, table) {
        const full = document.createElement('div');
        full.className = 'pdf-export';
        full.append(header, table);
        host.appendChild(full);

        // Measure once so every page shares the same column widths.
        const widths = Array.from(table.querySelectorAll('thead th')).map(th => th.getBoundingClientRect().width);
        const headHeight = table.tHead.getBoundingClientRect().height;
        const headerHeight = table.getBoundingClientRect().top - full.getBoundingClientRect().top;
        const rows = Array.from(table.tBodies[0].rows);
        const heights = rows.map(row => row.getBoundingClientRect().height);

        const pages = [];
        let current = null;

        function startPage() {
            const page = document.createElement('div');
            page.className = 'pdf-page';
            const pageTable = document.createElement('table');
            pageTable.className = 'pdf-table';
            pageTable.style.tableLayout = 'fixed';
            const colgroup = document.createElement('colgroup');
            widths.forEach(width => {
                const col = document.createElement('col');
                col.style.width = width + 'px';
                colgroup.appendChild(col);
            });
            pageTable.append(colgroup, table.tHead.cloneNode(true), document.createElement('tbody'));

            let used = headHeight;
            if (!pages.length) {
                page.appendChild(header);
                used += headerHeight;
            }
            page.appendChild(pageTable);
            current = { page, body: pageTable.tBodies[0], used };
            pages.push(current);
        }

        startPage();
        rows.forEach((row, i) => {
            // The 4px allowance absorbs sub-pixel rounding between layouts.
            const fits = current.used + heights[i] + FOOTER_HEIGHT + 4 <= PAGE_HEIGHT;
            if (!fits && current.body.rows.length) startPage();
            current.body.appendChild(row);
            current.used += heights[i];
        });

        full.remove();

        // A single row taller than a page spans as many pages as it needs.
        const spans = pages.map(p => Math.max(1, Math.ceil((p.used + FOOTER_HEIGHT) / PAGE_HEIGHT)));
        const total = spans.reduce((sum, span) => sum + span, 0);
        let number = 0;
        pages.forEach((p, i) => {
            number += spans[i];
            p.page.style.height = (PAGE_HEIGHT * spans[i]) + 'px';
            const footer = document.createElement('div');
            footer.className = 'pdf-page-footer';
            footer.textContent = 'Page ' + number + ' of ' + total;
            p.page.appendChild(footer);
        });

        return pages.map(p => p.page);
    }

    async function exportFilteredPDF(filename, customHeader) {
        const button = document.querySelector('[onclick^="exportToPDF"]');
        if (button && button.disabled) return;
        const buttonHtml = button ? button.innerHTML : '';
        if (button) {
            button.disabled = true;
            button.innerHTML = '<i class="ph-bold ph-spinner-gap" style="display: inline-block; animation: spin 1s linear infinite;"></i> Exporting...';
        }

        const style = document.createElement('style');
        style.textContent = STYLES;
        const host = document.createElement('div');
        host.style.cssText = 'position: absolute; left: -9999px; top: 0; width: ' + PAGE_WIDTH + 'px;';

        try {
            const doc = await fetchExportDocument();
            const sourceTable = doc.querySelector('.data-table');
            if (!sourceTable) throw new Error('No table in the export response.');

            const table = cleanTable(document.importNode(sourceTable, true));
            const header = customHeader || document.importNode(doc.getElementById('pdfHeader'), true);
            header.removeAttribute('id');
            header.style.display = 'block';

            document.head.appendChild(style);
            document.body.appendChild(host);

            // The logo and fonts must be ready before heights are measured.
            host.appendChild(header);
            await Promise.all(Array.from(header.querySelectorAll('img')).map(img => img.decode().catch(() => {})));
            if (document.fonts && document.fonts.ready) await document.fonts.ready;
            await nextFrame();

            const pages = buildPages(host, header, table);
            const chunks = [];
            for (let i = 0; i < pages.length; i += PAGES_PER_CANVAS) {
                const chunk = document.createElement('div');
                chunk.className = 'pdf-export';
                chunk.append(...pages.slice(i, i + PAGES_PER_CANVAS));
                chunks.push(chunk);
            }

            let worker = html2pdf().set({
                margin: 0.5,
                filename: filename,
                image: { type: 'jpeg', quality: 0.95 },
                html2canvas: { scale: 2, useCORS: true, backgroundColor: '#ffffff', scrollX: 0, scrollY: 0 },
                jsPDF: { unit: 'in', format: 'letter', orientation: 'landscape' },
                pagebreak: { mode: [] }
            }).from(chunks[0]).toPdf();

            chunks.slice(1).forEach(chunk => {
                worker = worker.get('pdf').then(pdf => {
                    pdf.addPage();
                }).from(chunk).toContainer().toCanvas().toPdf();
            });

            await worker.save();
        } catch (error) {
            console.error(error);
            const message = 'The PDF could not be created. Please refresh the page and try again.';
            if (window.Swal) Swal.fire({ title: 'Export Failed', text: message, icon: 'error', confirmButtonText: 'Got it' });
            else alert(message);
        } finally {
            host.remove();
            style.remove();
            if (button) {
                button.disabled = false;
                button.innerHTML = buttonHtml;
            }
        }
    }

    window.exportFilteredPDF = exportFilteredPDF;
})();
