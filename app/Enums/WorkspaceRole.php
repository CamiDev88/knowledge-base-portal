<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * A member's role within a single workspace.
 *
 * Roles are hierarchical: every role implicitly carries the abilities of the
 * ones below it, which is what `atLeast()` expresses. The mapping from role to
 * concrete ability lives in the policies, not here — this enum only knows the
 * ordering.
 */
enum WorkspaceRole: string
{
    case OWNER = 'owner';
    case ADMIN = 'admin';
    case MEMBER = 'member';
    case VIEWER = 'viewer';

    public function label(): string
    {
        return match ($this) {
            self::OWNER => 'Owner',
            self::ADMIN => 'Admin',
            self::MEMBER => 'Member',
            self::VIEWER => 'Viewer',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::OWNER => 'Full control, including deleting the workspace.',
            self::ADMIN => 'Manages members and documents.',
            self::MEMBER => 'Uploads documents and asks questions.',
            self::VIEWER => 'Reads documents and asks questions.',
        };
    }

    public function atLeast(self $minimum): bool
    {
        return $this->rank() <= $minimum->rank();
    }

    /** Lower is more privileged. */
    private function rank(): int
    {
        return match ($this) {
            self::OWNER => 0,
            self::ADMIN => 1,
            self::MEMBER => 2,
            self::VIEWER => 3,
        };
    }

    /**
     * Roles that can be handed out when inviting or editing a member. Ownership
     * is established by creating the workspace and transferred deliberately, so
     * it is never one of the options.
     *
     * @return list<self>
     */
    public static function assignable(): array
    {
        return [self::ADMIN, self::MEMBER, self::VIEWER];
    }
}
