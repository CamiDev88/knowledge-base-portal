@props([
    'action',
    'quota',
    'maxQuestionLength',
    'readyDocuments',
    'heading',
    'placeholder',
    'submit' => null,
    'note' => null,
])

{{-- The one place a question is composed, used to open a thread and to
     continue one. The two differ only in where the form posts. --}}
<div class="bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg p-6">
    <h3 class="font-medium text-gray-900 dark:text-gray-100">{{ $heading }}</h3>

    @if ($readyDocuments === 0)
        <p class="mt-1 text-sm text-amber-700 dark:text-amber-400">
            {{ __('No documents are ready yet, so there is nothing to answer from.') }}
        </p>
    @elseif ($note)
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ $note }}</p>
    @else
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
            {{ trans_choice('Answered from :count ready document|Answered from :count ready documents', $readyDocuments, ['count' => $readyDocuments]) }},
            {{ __('with citations back to the source page.') }}
        </p>
    @endif

    <form method="POST" action="{{ $action }}" class="mt-4 space-y-3">
        @csrf
        <textarea name="question" rows="3" required
                  maxlength="{{ $maxQuestionLength }}"
                  @disabled($quota->isExhausted())
                  class="block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300
                         focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm
                         disabled:opacity-50"
                  placeholder="{{ $placeholder }}">{{ old('question') }}</textarea>

        <x-input-error :messages="$errors->get('question')" />

        <div class="flex items-center gap-3">
            {{-- A Blade directive inside a component tag breaks the component
                 compiler; a bound attribute is the supported form, and the bag
                 omits it entirely when false. --}}
            <x-primary-button :disabled="$quota->isExhausted()">{{ $submit ?? __('Ask') }}</x-primary-button>
            @if ($quota->isExhausted())
                <span class="text-sm text-red-600 dark:text-red-400">
                    {{ __('Monthly limit reached.') }}
                </span>
            @endif
        </div>
    </form>
</div>
