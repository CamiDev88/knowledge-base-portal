{{--
    One row of the documents table.

    Rendered both by the workspace page and by DocumentIngestionUpdated, which
    broadcasts it so a live status change produces exactly the markup a reload
    would. Keep it self-contained: it has no access to the surrounding page's
    variables when the event renders it.

    `data-document-id` is how the browser finds the row to replace.
--}}
<tr data-document-id="{{ $document->id }}" class="text-sm text-gray-700 dark:text-gray-300">
    <td class="px-6 py-4 font-medium text-gray-900 dark:text-gray-100">
        {{ $document->filename }}
    </td>
    <td class="px-6 py-4">
        <x-document-status :status="$document->status" />
        @if ($document->error_message)
            <p class="mt-1 text-xs text-red-600 dark:text-red-400">
                {{ $document->error_message }}
            </p>
        @endif
    </td>
    <td class="px-6 py-4">{{ $document->page_count ?? '—' }}</td>
    <td class="px-6 py-4">{{ $document->uploader?->name ?? __('Unknown') }}</td>
    <td class="px-6 py-4">{{ $document->created_at->diffForHumans() }}</td>
</tr>
