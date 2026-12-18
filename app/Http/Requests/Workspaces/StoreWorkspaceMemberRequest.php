<?php

declare(strict_types=1);

namespace App\Http\Requests\Workspaces;

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class StoreWorkspaceMemberRequest extends FormRequest
{
    /**
     * Laravel resolves validation before the controller body runs, so the
     * rules below — which reveal whether an email belongs to an account and
     * whether that person is already a member — must not be reachable by
     * someone who is not allowed to manage members.
     */
    public function authorize(): bool
    {
        return Gate::allows('manageMembers', $this->route('workspace'));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // The portal has no invitation flow yet, so membership can only be
            // granted to someone who already has an account.
            'email' => [
                'required',
                'email',
                'exists:users,email',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $workspace = $this->route('workspace');

                    if (! $workspace instanceof Workspace) {
                        return;
                    }

                    $user = User::query()->where('email', $value)->first();

                    if ($user !== null && $workspace->roleFor($user) !== null) {
                        $fail('That person is already a member of this workspace.');
                    }
                },
            ],
            'role' => ['required', Rule::enum(WorkspaceRole::class)->only(WorkspaceRole::assignable())],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.exists' => 'No account is registered with that email address.',
        ];
    }

    public function member(): User
    {
        return User::query()->where('email', $this->string('email')->toString())->sole();
    }

    public function role(): WorkspaceRole
    {
        return WorkspaceRole::from($this->string('role')->toString());
    }
}
