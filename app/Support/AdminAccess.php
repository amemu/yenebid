<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Validation\ValidationException;

class AdminAccess
{
    public static function assertCanManage(User $actor, User $target): void
    {
        if ($actor->hasFullAdminAccess()) {
            return;
        }
        // Permission editors may manage only accounts whose access does not
        // exceed their own. Profile/password edits must not bypass this rule.
        abort_unless($actor->canAdmin('admins.permissions') && ! $target->hasFullAdminAccess(), 403);
        $targetPermissions = $target->admin_permissions;
        abort_if($targetPermissions === null, 403);
        foreach ($targetPermissions as $permission) {
            abort_unless($actor->canAdmin($permission), 403);
        }
    }

    public static function validateGrants(User $actor, array $permissions, bool $full): void
    {
        abort_unless($actor->hasFullAdminAccess() || $actor->canAdmin('admins.permissions'), 403);
        abort_if($full && ! $actor->hasFullAdminAccess(), 403);
        foreach ($permissions as $permission) {
            abort_unless($actor->hasFullAdminAccess() || $actor->canAdmin($permission), 403);
        }
    }

    public static function prohibitSelfAccessChange(User $actor, User $target): void
    {
        if ($actor->id === $target->id) {
            throw ValidationException::withMessages(['permissions' => 'You cannot change your own administrator access. Ask another full-access administrator.']);
        }
    }
}
