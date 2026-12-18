<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ config('app.name') }}</title>

        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans antialiased bg-gray-100 dark:bg-gray-900">
        <div class="min-h-screen flex flex-col items-center justify-center px-6 py-12">
            <main class="w-full max-w-2xl">
                <div class="bg-white dark:bg-gray-800 shadow-sm rounded-lg p-8">
                    <h1 class="text-2xl font-semibold text-gray-900 dark:text-gray-100">
                        {{ config('app.name') }}
                    </h1>

                    <p class="mt-4 text-gray-600 dark:text-gray-400">
                        A multi-tenant portal for asking questions about your own documents. Upload PDFs into a
                        workspace and get answers with citations back to the exact page they came from.
                    </p>

                    <dl class="mt-8 grid gap-6 sm:grid-cols-3 text-sm">
                        <div>
                            <dt class="font-semibold text-gray-900 dark:text-gray-100">Isolated workspaces</dt>
                            <dd class="mt-1 text-gray-600 dark:text-gray-400">
                                Documents never cross from one tenant to another.
                            </dd>
                        </div>
                        <div>
                            <dt class="font-semibold text-gray-900 dark:text-gray-100">Roles per workspace</dt>
                            <dd class="mt-1 text-gray-600 dark:text-gray-400">
                                Owners, admins, members and read-only viewers.
                            </dd>
                        </div>
                        <div>
                            <dt class="font-semibold text-gray-900 dark:text-gray-100">Cited answers</dt>
                            <dd class="mt-1 text-gray-600 dark:text-gray-400">
                                Every answer points back to a source document and page.
                            </dd>
                        </div>
                    </dl>

                    @if (Route::has('login'))
                        <div class="mt-8 flex items-center gap-4">
                            @auth
                                <a href="{{ route('workspaces.index') }}"
                                   class="rounded-md bg-gray-800 dark:bg-gray-200 px-4 py-2 text-sm font-semibold
                                          text-white dark:text-gray-800 hover:opacity-90">
                                    Go to your workspaces
                                </a>
                            @else
                                <a href="{{ route('login') }}"
                                   class="rounded-md bg-gray-800 dark:bg-gray-200 px-4 py-2 text-sm font-semibold
                                          text-white dark:text-gray-800 hover:opacity-90">
                                    Log in
                                </a>

                                @if (Route::has('register'))
                                    <a href="{{ route('register') }}"
                                       class="text-sm font-semibold text-gray-700 dark:text-gray-300 hover:underline">
                                        Create an account
                                    </a>
                                @endif
                            @endauth
                        </div>
                    @endif
                </div>

                <p class="mt-6 text-center text-xs text-gray-500 dark:text-gray-500">
                    Answers are produced by the
                    <a href="https://github.com/CamiDev88/rag-document-api" class="underline">RAG Document API</a>,
                    reached through a single gateway in this application.
                </p>
            </main>
        </div>
    </body>
</html>
