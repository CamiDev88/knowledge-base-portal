<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-4">
            <div class="flex items-center gap-3 min-w-0">
                <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight truncate">
                    {{ $conversation->title }}
                </h2>
                @if ($role)
                    <x-role-badge :role="$role" />
                @endif
            </div>

            <div class="flex items-center gap-4 text-sm shrink-0">
                <a href="{{ route('workspaces.conversations.index', $workspace) }}"
                   class="text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-gray-100">
                    {{ __('All conversations') }}
                </a>
                <a href="{{ route('workspaces.show', $workspace) }}"
                   class="text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-gray-100">
                    {{ __('Documents') }}
                </a>
            </div>
        </div>
    </x-slot>

    <div class="py-12">
        <div class="max-w-4xl mx-auto sm:px-6 lg:px-8 space-y-6">
            <x-alert :status="session('status')" />

            {{-- Oldest first: a thread is read in the order it happened, and
                 a follow-up only makes sense after what it follows. --}}
            <div class="space-y-4">
                @foreach ($turns as $turn)
                    @include('workspaces.partials.conversation-turn', ['turn' => $turn])
                @endforeach
            </div>

            <x-ask-form :action="route('workspaces.conversations.questions.store', [$workspace, $conversation])"
                        :quota="$quota"
                        :max-question-length="$maxQuestionLength"
                        :ready-documents="$readyDocuments"
                        :heading="__('Continue this conversation')"
                        :submit="__('Ask')"
                        :note="__('A follow-up may refer to what was already said — it is resolved against the conversation before the documents are searched.')"
                        :placeholder="__('And what about the second one?')" />

            <x-quota-card :workspace="$workspace" :quota="$quota" />
        </div>
    </div>
</x-app-layout>
