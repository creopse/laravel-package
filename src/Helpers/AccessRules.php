<?php

namespace Creopse\Creopse\Helpers;

use Creopse\Creopse\Enums\AccountStatus;
use Creopse\Creopse\Enums\PermissionList;
use Creopse\Creopse\Enums\UserRole;
use Creopse\Creopse\Models\Permission;
use Creopse\Creopse\Models\Role;
use Creopse\Creopse\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What someone who manages accounts or roles may do to those of others.
 *
 * The permission to manage users or roles is not enough: it would let an
 * administrator become a super administrator, or take the account of one.
 */
class AccessRules
{
    public static function isSuperAdmin(Model $user): bool
    {
        return self::roleNames($user)->contains(UserRole::SUPER_ADMIN->value);
    }

    /**
     * Only a super administrator manages another one, and nobody manages an
     * account that has rights they do not have.
     */
    public static function canManageUser(Model $actor, User $target): bool
    {
        if (self::isSuperAdmin($actor)) {
            return true;
        }

        return ! self::isSuperAdmin($target)
            && self::missing($actor, self::permissionNames($target))->isEmpty();
    }

    /**
     * Whether the actor holds everything these roles give.
     *
     * @param  array<int, mixed>  $roles  Names of roles
     */
    public static function canGiveRoles(Model $actor, array $roles): bool
    {
        if (self::isSuperAdmin($actor)) {
            return true;
        }

        if (in_array(UserRole::SUPER_ADMIN->value, $roles, true)) {
            return false;
        }

        $permissions = Role::with('permissions')
            ->whereIn('name', $roles)
            ->get()
            ->flatMap(fn (Role $role) => $role->permissions->pluck('name'));

        return self::missing($actor, $permissions)->isEmpty();
    }

    /**
     * @param  iterable<int, mixed>  $permissions  Names of permissions
     */
    public static function canGivePermissions(Model $actor, iterable $permissions): bool
    {
        return self::isSuperAdmin($actor) || self::missing($actor, collect($permissions))->isEmpty();
    }

    public static function canManageRole(Model $actor, Role $role): bool
    {
        return self::canGiveRoles($actor, [$role->name]);
    }

    /**
     * The roles Creopse itself relies on.
     */
    public static function isNativeRole(Role $role): bool
    {
        return UserRole::tryFrom($role->name) !== null;
    }

    public static function isNativePermission(Permission $permission): bool
    {
        return PermissionList::tryFrom($permission->name) !== null;
    }

    /**
     * Whether the site would have no super administrator able to sign in
     * without this account.
     */
    public static function isLastSuperAdmin(User $user): bool
    {
        if (! self::isSuperAdmin($user)) {
            return false;
        }

        return ! DB::table(config('permission.table_names.model_has_roles', 'model_has_roles'))
            ->whereIn('model_type', self::models($user)->map(fn (string $model) => (new $model)->getMorphClass()))
            ->whereIn(
                config('permission.column_names.role_pivot_key') ?: 'role_id',
                Role::where('name', UserRole::SUPER_ADMIN->value)->select('id')
            )
            ->whereIn(
                config('permission.column_names.model_morph_key', 'model_id'),
                User::whereKeyNot($user->getKey())
                    ->where('account_status', '!=', AccountStatus::DISABLED->value)
                    ->select('id')
            )
            ->exists();
    }

    /**
     * @return Collection<int, string>
     */
    public static function roleNames(Model $user): Collection
    {
        return self::accounts($user)
            ->flatMap(fn (User $account) => $account->roles()->pluck('name'))
            ->unique()
            ->values();
    }

    /**
     * @return Collection<int, string>
     */
    private static function permissionNames(Model $user): Collection
    {
        return self::accounts($user)
            ->flatMap(fn (User $account) => $account->getAllPermissions()->pluck('name'))
            ->unique()
            ->values();
    }

    /**
     * The permissions the actor does not have. Those of every member of the
     * site do not count: they give nothing to manage.
     *
     * @param  Collection<int, mixed>  $permissions
     * @return Collection<int, mixed>
     */
    private static function missing(Model $actor, Collection $permissions): Collection
    {
        return $permissions
            ->diff(UserRole::USER->defaultPermissions())
            ->diff(self::permissionNames($actor));
    }

    /**
     * The same account, seen by each model that may hold its roles: a site
     * signs its members in with its own model, and roles are saved for one of
     * the two only.
     *
     * @return Collection<int, User>
     */
    private static function accounts(Model $user): Collection
    {
        return self::models($user)
            ->map(fn (string $model) => (new $model)->newQuery()
                ->withTrashed()
                ->withoutEagerLoads()
                ->whereKey($user->getKey())
                ->first())
            ->filter()
            ->values();
    }

    /**
     * @return Collection<int, class-string<User>>
     */
    private static function models(Model $user): Collection
    {
        return collect([User::class, $user::class, config('auth.providers.users.model')])
            ->filter(fn ($model) => is_string($model) && is_a($model, User::class, true))
            ->unique()
            ->values();
    }
}
