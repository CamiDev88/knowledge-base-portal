@props(['status' => null])

@if ($status)
    <div class="mb-4 rounded-md bg-green-50 dark:bg-green-900/40 p-4 border border-green-200 dark:border-green-800">
        <p class="text-sm font-medium text-green-800 dark:text-green-200">{{ $status }}</p>
    </div>
@endif

@if ($errors->any())
    <div class="mb-4 rounded-md bg-red-50 dark:bg-red-900/40 p-4 border border-red-200 dark:border-red-800">
        <ul class="list-disc list-inside space-y-1 text-sm text-red-800 dark:text-red-200">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif
