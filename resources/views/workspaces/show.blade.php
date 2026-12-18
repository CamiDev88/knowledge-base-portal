<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-4">
            <div class="flex items-center gap-3">
                <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
                    {{ $workspace->name }}
                </h2>
                @if ($role)
                    <x-role-badge :role="$role" />
                @endif
            </div>

            <div class="flex items-center gap-3">
                <a href="{{ route('workspaces.conversations.index', $workspace) }}"
                   class="text-sm text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-gray-100">
                    {{ __('Conversations') }}
                </a>

                <a href="{{ route('workspaces.members.index', $workspace) }}"
                   class="text-sm text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-gray-100">
                    {{ __('Members') }}
                </a>

                @can('viewAudit', $workspace)
                    <a href="{{ route('workspaces.audit.index', $workspace) }}"
                       class="text-sm text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-gray-100">
                        {{ __('Audit log') }}
                    </a>
                @endcan

                @can('delete', $workspace)
                    <form method="POST" action="{{ route('workspaces.destroy', $workspace) }}"
                          onsubmit="return confirm('{{ __('Delete this workspace and all of its records?') }}')">
                        @csrf
                        @method('DELETE')
                        <x-danger-button>{{ __('Delete workspace') }}</x-danger-button>
                    </form>
                @endcan
            </div>
        </div>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
            <x-alert :status="session('status')" />

            @unless ($ragHealthy)
                <div class="rounded-md bg-amber-50 dark:bg-amber-900/40 p-4 border border-amber-200 dark:border-amber-800">
                    <p class="text-sm font-medium text-amber-800 dark:text-amber-200">
                        {{ __('The document service is unreachable. Uploads and status updates will fail until it is back.') }}
                    </p>
                </div>
            @endunless

            @can('create', [App\Models\Document::class, $workspace])
                <div class="bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg p-6">
                    <h3 class="font-medium text-gray-900 dark:text-gray-100">{{ __('Upload a document') }}</h3>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                        {{ __('PDF only, up to 20 MB. Processing happens in the background and the status below updates on its own when it finishes.') }}
                    </p>

                    <form method="POST" action="{{ route('workspaces.documents.store', $workspace) }}"
                          enctype="multipart/form-data" class="mt-4 flex flex-wrap items-center gap-3">
                        @csrf
                        <input type="file" name="file" accept="application/pdf" required
                               class="block text-sm text-gray-600 dark:text-gray-400
                                      file:mr-4 file:rounded-md file:border-0 file:bg-gray-800 dark:file:bg-gray-200
                                      file:px-4 file:py-2 file:text-sm file:font-semibold
                                      file:text-white dark:file:text-gray-800" />
                        <x-primary-button>{{ __('Upload') }}</x-primary-button>
                    </form>
                </div>
            @endcan

            {{-- The workspace's private broadcast channel; resources/js/document-updates.js
                 listens here and swaps rows in place. Without JavaScript, or with the
                 queue worker down, the page still refreshes pending documents on load. --}}
            <div class="bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg"
                 data-workspace-channel="{{ $workspace->id }}">
                <div class="flex items-center justify-between p-6 pb-4">
                    <h3 class="font-medium text-gray-900 dark:text-gray-100">{{ __('Documents') }}</h3>

                    @can('sync', [App\Models\Document::class, $workspace])
                        <form method="POST" action="{{ route('workspaces.documents.sync', $workspace) }}">
                            @csrf
                            {{-- Breeze's secondary button defaults to type="button" (it is
                                 built for modal cancel actions), so submitting needs saying. --}}
                            <x-secondary-button type="submit">{{ __('Refresh status') }}</x-secondary-button>
                        </form>
                    @endcan
                </div>

                {{-- Rendered even when empty: a document uploaded by someone else
                     arrives over the channel, and it needs a table to arrive into. --}}
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                        <thead class="bg-gray-50 dark:bg-gray-900/40">
                            <tr class="text-left text-xs font-medium uppercase tracking-wider text-gray-500 dark:text-gray-400">
                                <th class="px-6 py-3">{{ __('File') }}</th>
                                <th class="px-6 py-3">{{ __('Status') }}</th>
                                <th class="px-6 py-3">{{ __('Pages') }}</th>
                                <th class="px-6 py-3">{{ __('Uploaded by') }}</th>
                                <th class="px-6 py-3">{{ __('Uploaded') }}</th>
                            </tr>
                        </thead>
                        <tbody data-documents class="divide-y divide-gray-200 dark:divide-gray-700">
                            @forelse ($documents as $document)
                                @include('workspaces.partials.document-row', ['document' => $document])
                            @empty
                                <tr data-documents-empty>
                                    <td colspan="5" class="px-6 py-6 text-sm text-gray-500 dark:text-gray-400">
                                        {{ __('No documents yet.') }}
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
