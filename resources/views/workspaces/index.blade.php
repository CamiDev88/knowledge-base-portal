<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
                {{ __('Workspaces') }}
            </h2>

            <a href="{{ route('workspaces.create') }}">
                <x-primary-button type="button">{{ __('New workspace') }}</x-primary-button>
            </a>
        </div>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <x-alert :status="session('status')" />

            @if ($workspaces->isEmpty())
                <div class="bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg p-6 text-center">
                    <p class="text-gray-600 dark:text-gray-400">
                        {{ __('You are not a member of any workspace yet.') }}
                    </p>
                    <p class="mt-2 text-sm text-gray-500 dark:text-gray-500">
                        {{ __('Create one to start uploading documents, or ask a colleague to add you to theirs.') }}
                    </p>
                </div>
            @else
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($workspaces as $workspace)
                        <a href="{{ route('workspaces.show', $workspace) }}"
                           class="block bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg p-6 hover:shadow-md transition">
                            <div class="flex items-start justify-between gap-2">
                                <h3 class="font-semibold text-gray-900 dark:text-gray-100">{{ $workspace->name }}</h3>
                                <x-role-badge :role="$workspace->pivot->role" />
                            </div>
                            <p class="mt-3 text-sm text-gray-500 dark:text-gray-400">
                                {{ trans_choice(':count document|:count documents', $workspace->documents_count, ['count' => $workspace->documents_count]) }}
                            </p>
                        </a>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</x-app-layout>
