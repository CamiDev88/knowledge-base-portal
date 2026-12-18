<?php

declare(strict_types=1);

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Gate;

/*
|--------------------------------------------------------------------------
| Broadcast Channels
|--------------------------------------------------------------------------
|
| A workspace is a tenant boundary, so its channel is private and authorised
| by the same policy that guards the page: whoever may open the workspace may
| listen to it, and nobody else. Deferring to the policy rather than
| re-checking membership here means the rule cannot drift from the HTTP side.
|
*/

Broadcast::channel('workspaces.{workspace}', function (User $user, Workspace $workspace): bool {
    return Gate::forUser($user)->allows('view', $workspace);
});
