<?php

namespace App\Support;

use App\Enums\PermissionAction;
use App\Enums\PermissionModule;
use App\Enums\Role;
use App\Exceptions\DomainException;
use App\Models\User;

class AdminAbility
{
    public static function check(User $user, PermissionModule $module, PermissionAction $action): void
    {
        if (! static::can($user, $module, $action)) {
            throw DomainException::forbidden('Você não tem permissão para realizar esta ação.');
        }
    }

    public static function can(User $user, PermissionModule $module, PermissionAction $action): bool
    {
        if ($user->role === Role::Admin) {
            return true;
        }

        $perms = $user->permissions ?? [];

        return in_array($action->value, $perms[$module->value] ?? [], strict: true);
    }
}
