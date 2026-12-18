/**
 * Live document ingestion updates for the workspace page.
 *
 * The server sends the row already rendered by Blade (see
 * App\Events\DocumentIngestionUpdated), so there is no presentation logic
 * here to drift from the template — this module only decides where the row
 * goes. It does nothing on pages without a workspace channel, and nothing at
 * all when broadcasting is not configured.
 */
export default function listenForDocumentUpdates() {
    const region = document.querySelector('[data-workspace-channel]');

    if (!region || !window.Echo) {
        return;
    }

    const rows = region.querySelector('[data-documents]');

    if (!rows) {
        return;
    }

    window.Echo.private(`workspaces.${region.dataset.workspaceChannel}`).listen(
        '.document.ingestion.updated',
        (payload) => placeRow(rows, payload),
    );
}

function placeRow(rows, payload) {
    const row = parseRow(payload.row_html);

    if (!row || !payload.document_id) {
        return;
    }

    const existing = rows.querySelector(
        `[data-document-id="${CSS.escape(payload.document_id)}"]`,
    );

    if (existing) {
        existing.replaceWith(row);

        return;
    }

    // A document someone else just uploaded. The table is ordered newest
    // first, so it belongs on top, and the empty-state row has to go.
    rows.querySelector('[data-documents-empty]')?.remove();
    rows.prepend(row);
}

/**
 * A bare `<tr>` string cannot be parsed with innerHTML on a div — the parser
 * discards table rows outside a table. A <template> keeps them.
 */
function parseRow(html) {
    if (typeof html !== 'string' || html.trim() === '') {
        return null;
    }

    const template = document.createElement('template');
    template.innerHTML = html.trim();

    return template.content.firstElementChild;
}
