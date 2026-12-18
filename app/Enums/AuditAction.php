<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The things worth recording in a workspace's audit log.
 *
 * Stored as strings rather than ids, and read back with tryFrom rather than a
 * cast, so an entry written by a newer or retired version of the application
 * still renders — see AuditEvent::actionLabel().
 */
enum AuditAction: string
{
    case WORKSPACE_CREATED = 'workspace.created';
    case MEMBER_ADDED = 'member.added';
    case MEMBER_ROLE_CHANGED = 'member.role_changed';
    case MEMBER_REMOVED = 'member.removed';
    case DOCUMENT_UPLOADED = 'document.uploaded';
    case QUESTION_ASKED = 'question.asked';
    case QUOTA_CHANGED = 'quota.changed';

    public function label(): string
    {
        return match ($this) {
            self::WORKSPACE_CREATED => 'Workspace created',
            self::MEMBER_ADDED => 'Member added',
            self::MEMBER_ROLE_CHANGED => 'Role changed',
            self::MEMBER_REMOVED => 'Member removed',
            self::DOCUMENT_UPLOADED => 'Document uploaded',
            self::QUESTION_ASKED => 'Question asked',
            self::QUOTA_CHANGED => 'Quota changed',
        };
    }
}
