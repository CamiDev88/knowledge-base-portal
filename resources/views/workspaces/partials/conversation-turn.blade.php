{{--
    One exchange in a thread: what was asked, what came back, and the sources
    the answer was grounded in.

    `$turn->resolved_question` is present only when the RAG API rewrote a
    follow-up to stand on its own before retrieving. Showing it is what keeps
    a thread readable later: without it there is no way to tell what "and
    why?" was taken to mean.
--}}
{{-- Anchored so asking lands on the answer: a thread is read top to bottom,
     so a new turn is at the bottom, and redirecting to the page alone would
     leave it below the fold with nothing visibly changed. --}}
<div id="turn-{{ $turn->id }}" class="bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg p-6 scroll-mt-6">
    <p class="font-medium text-gray-900 dark:text-gray-100">{{ $turn->question }}</p>
    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
        {{ $turn->asker?->name ?? __('Unknown') }} · {{ $turn->created_at->diffForHumans() }}
    </p>

    @if ($turn->resolved_question)
        <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">
            {{ __('Understood as') }}:
            <span class="italic">{{ $turn->resolved_question }}</span>
        </p>
    @endif

    <p class="mt-4 text-sm text-gray-700 dark:text-gray-300 whitespace-pre-line">{{ $turn->answer }}</p>

    @if ($turn->citations !== [])
        <div class="mt-4 border-t border-gray-200 dark:border-gray-700 pt-3">
            <p class="text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">
                {{ __('Sources') }}
            </p>
            <ul class="mt-2 space-y-2">
                @foreach ($turn->citations as $citation)
                    <li class="text-xs text-gray-600 dark:text-gray-400">
                        <span class="font-medium text-gray-800 dark:text-gray-200">{{ $citation->filename }}</span>
                        · {{ __('page :n', ['n' => $citation->pageNumber]) }}
                        <p class="mt-1 italic">{{ Str::limit($citation->snippet, 200) }}</p>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif
</div>
