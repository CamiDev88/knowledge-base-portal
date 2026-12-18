<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-4">
            <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
                {{ $workspace->name }} — {{ __('Audit log') }}
            </h2>

            <a href="{{ route('workspaces.show', $workspace) }}"
               class="text-sm text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-gray-100">
                {{ __('Back to documents') }}
            </a>
        </div>
    </x-slot>

    <div class="py-12">
        <div class="max-w-5xl mx-auto sm:px-6 lg:px-8 space-y-4">
            <div class="bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg overflow-hidden">
                <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                    <thead class="bg-gray-50 dark:bg-gray-900/40">
                        <tr class="text-left text-xs font-medium uppercase tracking-wider text-gray-500 dark:text-gray-400">
                            <th class="px-6 py-3">{{ __('When') }}</th>
                            <th class="px-6 py-3">{{ __('Who') }}</th>
                            <th class="px-6 py-3">{{ __('Action') }}</th>
                            <th class="px-6 py-3">{{ __('Subject') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                        @forelse ($events as $event)
                            <tr class="text-sm text-gray-700 dark:text-gray-300 align-top">
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div>{{ $event->created_at->diffForHumans() }}</div>
                                    <div class="text-xs text-gray-500 dark:text-gray-500">
                                        {{ $event->created_at->toDayDateTimeString() }}
                                    </div>
                                </td>
                                <td class="px-6 py-4">{{ $event->actor_name }}</td>
                                <td class="px-6 py-4">{{ $event->actionLabel() }}</td>
                                <td class="px-6 py-4">
                                    <div class="break-words">{{ $event->subject ?? '—' }}</div>
                                    @if ($event->context)
                                        <div class="mt-1 text-xs text-gray-500 dark:text-gray-500">
                                            @foreach ($event->context as $key => $value)
                                                <span class="mr-2">{{ $key }}: {{ $value ?? '—' }}</span>
                                            @endforeach
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-6 py-6 text-sm text-gray-500 dark:text-gray-400">
                                    {{ __('Nothing has happened in this workspace yet.') }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{ $events->links() }}
        </div>
    </div>
</x-app-layout>
