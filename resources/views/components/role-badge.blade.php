@props(['role'])

@php
    $classes = match ($role) {
        \App\Enums\WorkspaceRole::OWNER => 'bg-indigo-100 text-indigo-800 dark:bg-indigo-900 dark:text-indigo-200',
        \App\Enums\WorkspaceRole::ADMIN => 'bg-sky-100 text-sky-800 dark:bg-sky-900 dark:text-sky-200',
        \App\Enums\WorkspaceRole::MEMBER => 'bg-gray-100 text-gray-800 dark:bg-gray-700 dark:text-gray-200',
        \App\Enums\WorkspaceRole::VIEWER => 'bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-400',
        // Keeps a status or role this view predates rendering as a neutral
        // badge instead of throwing UnhandledMatchError on the whole page.
        default => 'bg-gray-100 text-gray-800 dark:bg-gray-700 dark:text-gray-200',
    };
@endphp

<span {{ $attributes->merge(['class' => "inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium {$classes}"]) }}>
    {{ $role->label() }}
</span>
