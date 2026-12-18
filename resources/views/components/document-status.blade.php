@props(['status'])

@php
    $classes = match ($status) {
        \App\Rag\Contract\DocumentStatus::READY => 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200',
        \App\Rag\Contract\DocumentStatus::FAILED => 'bg-red-100 text-red-800 dark:bg-red-900 dark:text-red-200',
        \App\Rag\Contract\DocumentStatus::PENDING => 'bg-amber-100 text-amber-800 dark:bg-amber-900 dark:text-amber-200',
        // Keeps a status or role this view predates rendering as a neutral
        // badge instead of throwing UnhandledMatchError on the whole page.
        default => 'bg-gray-100 text-gray-800 dark:bg-gray-700 dark:text-gray-200',
    };
@endphp

<span {{ $attributes->merge(['class' => "inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium {$classes}"]) }}>
    {{ ucfirst($status->value) }}
</span>
