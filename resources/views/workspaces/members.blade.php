<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-4">
            <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
                {{ $workspace->name }} — {{ __('Members') }}
            </h2>

            <a href="{{ route('workspaces.show', $workspace) }}"
               class="text-sm text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-gray-100">
                {{ __('Back to documents') }}
            </a>
        </div>
    </x-slot>

    <div class="py-12">
        <div class="max-w-4xl mx-auto sm:px-6 lg:px-8 space-y-6">
            <x-alert :status="session('status')" />

            @can('manageMembers', $workspace)
                <div class="bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg p-6">
                    <h3 class="font-medium text-gray-900 dark:text-gray-100">{{ __('Add a member') }}</h3>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                        {{ __('The person needs an account on this portal already.') }}
                    </p>

                    <form method="POST" action="{{ route('workspaces.members.store', $workspace) }}"
                          class="mt-4 flex flex-wrap items-end gap-3">
                        @csrf

                        <div class="grow min-w-64">
                            <x-input-label for="email" :value="__('Email')" />
                            <x-text-input id="email" name="email" type="email" class="mt-1 block w-full"
                                          :value="old('email')" required />
                        </div>

                        <div>
                            <x-input-label for="role" :value="__('Role')" />
                            <select id="role" name="role"
                                    class="mt-1 block border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300
                                           focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm">
                                @foreach ($assignableRoles as $assignable)
                                    <option value="{{ $assignable->value }}" @selected(old('role') === $assignable->value)>
                                        {{ $assignable->label() }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <x-primary-button>{{ __('Add') }}</x-primary-button>
                    </form>

                    <dl class="mt-6 space-y-1 text-xs text-gray-500 dark:text-gray-400">
                        @foreach ($assignableRoles as $assignable)
                            <div class="flex gap-2">
                                <dt class="font-semibold">{{ $assignable->label() }}:</dt>
                                <dd>{{ $assignable->description() }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </div>
            @endcan

            <div class="bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg overflow-hidden">
                <h3 class="font-medium text-gray-900 dark:text-gray-100 p-6 pb-4">{{ __('Current members') }}</h3>

                <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                    <thead class="bg-gray-50 dark:bg-gray-900/40">
                        <tr class="text-left text-xs font-medium uppercase tracking-wider text-gray-500 dark:text-gray-400">
                            <th class="px-6 py-3">{{ __('Name') }}</th>
                            <th class="px-6 py-3">{{ __('Role') }}</th>
                            <th class="px-6 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                        @foreach ($memberships as $membership)
                            <tr class="text-sm text-gray-700 dark:text-gray-300">
                                <td class="px-6 py-4">
                                    <div class="font-medium text-gray-900 dark:text-gray-100">{{ $membership->user->name }}</div>
                                    <div class="text-xs text-gray-500 dark:text-gray-400">{{ $membership->user->email }}</div>
                                </td>
                                <td class="px-6 py-4">
                                    <x-role-badge :role="$membership->role" />
                                </td>
                                <td class="px-6 py-4">
                                    @can('manageMember', [$workspace, $membership->user])
                                        <div class="flex items-center justify-end gap-2">
                                            <form method="POST"
                                                  action="{{ route('workspaces.members.update', [$workspace, $membership->user]) }}"
                                                  class="flex items-center gap-2">
                                                @csrf
                                                @method('PATCH')
                                                <select name="role" onchange="this.form.submit()"
                                                        class="text-xs border-gray-300 dark:border-gray-700 dark:bg-gray-900
                                                               dark:text-gray-300 rounded-md shadow-sm">
                                                    @foreach ($assignableRoles as $assignable)
                                                        <option value="{{ $assignable->value }}"
                                                                @selected($membership->role === $assignable)>
                                                            {{ $assignable->label() }}
                                                        </option>
                                                    @endforeach
                                                </select>
                                            </form>

                                            <form method="POST"
                                                  action="{{ route('workspaces.members.destroy', [$workspace, $membership->user]) }}"
                                                  onsubmit="return confirm('{{ __('Remove this member?') }}')">
                                                @csrf
                                                @method('DELETE')
                                                <x-danger-button>{{ __('Remove') }}</x-danger-button>
                                            </form>
                                        </div>
                                    @endcan
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-app-layout>
