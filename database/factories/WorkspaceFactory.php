<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Workspace>
 */
class WorkspaceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->company(),
        ];
    }

    /**
     * Attach a member with the given role once the workspace exists.
     */
    public function withMember(User $user, WorkspaceRole $role = WorkspaceRole::MEMBER): static
    {
        return $this->afterCreating(function (Workspace $workspace) use ($user, $role): void {
            $workspace->members()->attach($user, ['role' => $role->value]);
        });
    }

    public function ownedBy(User $user): static
    {
        return $this->withMember($user, WorkspaceRole::OWNER);
    }
}
