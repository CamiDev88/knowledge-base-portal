<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-4">
            <div class="flex items-center gap-3">
                <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
                    {{ $workspace->name }} — {{ __('Conversations') }}
                </h2>
                @if ($role)
                    <x-role-badge :role="$role" />
                @endif
            </div>

            <div class="flex items-center gap-4 text-sm">
                <a href="{{ route('workspaces.show', $workspace) }}"
                   class="text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-gray-100">
                    {{ __('Documents') }}
                </a>
                @can('viewAudit', $workspace)
                    <a href="{{ route('workspaces.audit.index', $workspace) }}"
                       class="text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-gray-100">
                        {{ __('Audit log') }}
                    </a>
                @endcan
            </div>
        </div>
    </x-slot>

    <div class="py-12">
        <div class="max-w-4xl mx-auto sm:px-6 lg:px-8 space-y-6">
            <x-alert :status="session('status')" />

            <x-quota-card :workspace="$workspace" :quota="$quota" />

            <x-ask-form :action="route('workspaces.questions.store', $workspace)"
                        :quota="$quota"
                        :max-question-length="$maxQuestionLength"
                        :ready-documents="$readyDocuments"
                        :heading="__('Start a conversation')"
                        :submit="__('Ask')"
                        :placeholder="__('What does the handbook say about refunds?')" />

            <div class="space-y-4">
                <h3 class="font-medium text-gray-900 dark:text-gray-100">{{ __('Earlier conversations') }}</h3>

                @forelse ($conversations as $conversation)
                    <a href="{{ route('workspaces.conversations.show', [$workspace, $conversation]) }}"
                       class="block bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg p-6
                              hover:bg-gray-50 dark:hover:bg-gray-700/40">
                        <p class="font-medium text-gray-900 dark:text-gray-100">{{ $conversation->title }}</p>
                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                            {{ trans_choice(':count question|:count questions', $conversation->questions_count, ['count' => $conversation->questions_count]) }}
                            · {{ $conversation->starter?->name ?? __('Unknown') }}
                            · {{ __('last asked :when', ['when' => $conversation->last_asked_at->diffForHumans()]) }}
                        </p>
                    </a>
                @empty
                    <div class="bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg p-6">
                        <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('No conversations yet.') }}</p>
                    </div>
                @endforelse

                {{ $conversations->links() }}
            </div>
        </div>
    </div>
</x-app-layout>
