@props(['workspace', 'quota'])

{{-- This month's question allowance, with the owner's control over it. --}}
<div class="bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg p-6">
    <div class="flex items-start justify-between gap-4">
        <div>
            <h3 class="font-medium text-gray-900 dark:text-gray-100">{{ __('This month') }}</h3>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                {{ __(':used of :limit questions used', ['used' => $quota->used, 'limit' => $quota->limit]) }}
                · {{ __(':n remaining', ['n' => $quota->remaining()]) }}
            </p>
        </div>

        @can('manageQuota', $workspace)
            <form method="POST" action="{{ route('workspaces.quota.update', $workspace) }}"
                  class="flex items-end gap-2">
                @csrf
                @method('PATCH')
                <div>
                    <x-input-label for="monthly_question_limit" :value="__('Monthly limit')" class="text-xs" />
                    <x-text-input id="monthly_question_limit" name="monthly_question_limit" type="number"
                                  min="1" class="mt-1 block w-28 text-sm"
                                  :value="old('monthly_question_limit', $workspace->monthly_question_limit)"
                                  placeholder="{{ config('portal.monthly_question_limit') }}" />
                </div>
                <x-secondary-button type="submit">{{ __('Save') }}</x-secondary-button>
            </form>
        @endcan
    </div>

    <div class="mt-4 h-2 w-full rounded-full bg-gray-200 dark:bg-gray-700 overflow-hidden">
        <div class="h-2 rounded-full {{ $quota->isExhausted() ? 'bg-red-500' : 'bg-gray-800 dark:bg-gray-200' }}"
             style="width: {{ $quota->percentageUsed() }}%"></div>
    </div>

    @can('manageQuota', $workspace)
        <p class="mt-2 text-xs text-gray-500 dark:text-gray-500">
            {{ __('Leave the limit empty to follow the installation default (:n).', ['n' => config('portal.monthly_question_limit')]) }}
        </p>
    @endcan
</div>
