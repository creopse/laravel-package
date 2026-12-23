<?php

namespace Creopse\Creopse\Http\Controllers\Access;

use Creopse\Creopse\Enums\AccessGuard;
use Creopse\Creopse\Enums\ResponseErrorCode;
use Creopse\Creopse\Enums\ResponseStatusCode;
use Creopse\Creopse\Enums\UserRole;
use Creopse\Creopse\Helpers\AccessRules;
use Creopse\Creopse\Http\Controllers\Controller;
use Creopse\Creopse\Http\Requests\Access\RoleRequest;
use Creopse\Creopse\Models\Role;
use Creopse\Creopse\Models\User;
use Creopse\Creopse\Traits\AuthorizesOwnUserData;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class RoleController extends Controller
{
    use AuthorizesOwnUserData;

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $table = config('permission.table_names.model_has_roles', 'model_has_roles');
        $morphKey = config('permission.column_names.model_morph_key', 'model_id');

        // An account may hold its role through the model of the site too
        $users = DB::table($table)
            ->join('users', 'users.id', '=', "{$table}.{$morphKey}")
            ->whereNull('users.deleted_at')
            ->groupBy('role_id')
            ->select('role_id')
            ->selectRaw('count(distinct users.id) as total')
            ->pluck('total', 'role_id');

        return $this->sendResponse(
            Role::with('permissions')->get()->each(
                fn (Role $role) => $role->setAttribute('users_count', (int) ($users[$role->id] ?? 0))
            )
        );
    }

    /**
     * Display user resources.
     */
    public function indexUser(?User $user = null)
    {
        $user = $user ?? Auth::user();

        if ($unauthorized = $this->rejectUnlessOwnedOrPermitted($user->id)) {
            return $unauthorized;
        }

        return $this->sendResponse($user->roles()->with('permissions')->get());
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(RoleRequest $request)
    {
        $validated = $request->validated();

        // A role of Creopse under another context would pass for the real one
        if (UserRole::tryFrom($validated['name'])) {
            return $this->refuse(ResponseErrorCode::ACCESS_PROTECTED, 'This name is used by Creopse');
        }

        if ($refused = $this->rejectPermissions($validated['permissions'] ?? [])) {
            return $refused;
        }

        $role = Role::create([
            'name' => $validated['name'],
            'display_name' => $validated['display_name'],
            'description' => $validated['description'] ?? '',
            'guard_name' => $validated['guard_name'] ?? AccessGuard::ADMIN->value,
        ]);

        if ($permissions = $validated['permissions'] ?? []) {
            $permissionNames = collect($permissions)
                ->pluck('name')
                ->filter()
                ->values()
                ->toArray();

            $role->givePermissionTo($permissionNames);
        }

        return $this->sendResponse(
            $role,
            ResponseStatusCode::CREATED,
            'Role created successfully'
        );
    }

    /**
     * Display the specified resource.
     */
    public function show(Role $role)
    {
        return $this->sendResponse($role);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(RoleRequest $request, Role $role)
    {
        $validated = $request->validated();

        if ($refused = $this->rejectRole($role)) {
            return $refused;
        }

        $renamed = $validated['name'] !== $role->name || $validated['guard_name'] !== $role->guard_name;

        if ($renamed && (AccessRules::isNativeRole($role) || UserRole::tryFrom($validated['name']))) {
            return $this->refuse(ResponseErrorCode::ACCESS_PROTECTED, 'Creopse relies on this role');
        }

        if ($refused = $this->rejectPermissions($validated['permissions'] ?? [])) {
            return $refused;
        }

        $role->update([
            'name' => $validated['name'],
            'display_name' => $validated['display_name'],
            'description' => $validated['description'] ?? '',
            'guard_name' => $validated['guard_name'],
        ]);

        if ($request->has('permissions')) {
            $permissionNames = collect($validated['permissions'])
                ->pluck('name')
                ->filter()
                ->values()
                ->toArray();

            $role->syncPermissions($permissionNames);
        }

        return $this->sendResponse(
            $role,
            ResponseStatusCode::OK,
            'Role updated successfully'
        );
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Role $role)
    {
        if (AccessRules::isNativeRole($role)) {
            return $this->refuse(ResponseErrorCode::ACCESS_PROTECTED, 'Creopse relies on this role');
        }

        if ($refused = $this->rejectRole($role)) {
            return $refused;
        }

        $role->delete();

        return $this->sendResponse(
            null,
            ResponseStatusCode::OK,
            'Role deleted successfully'
        );
    }

    private function refuse(ResponseErrorCode $code, string $message): JsonResponse
    {
        return $this->sendResponse(null, ResponseStatusCode::FORBIDDEN, $message, $code);
    }

    /**
     * The role of the super administrators always has every right, and nobody
     * changes a role that has rights they do not have.
     */
    private function rejectRole(Role $role): ?JsonResponse
    {
        if ($role->name === UserRole::SUPER_ADMIN->value) {
            return $this->refuse(ResponseErrorCode::ACCESS_PROTECTED, 'The role of the super administrators cannot be changed');
        }

        return AccessRules::canManageRole(Auth::user(), $role)
            ? null
            : $this->refuse(ResponseErrorCode::ACCESS_NOT_ENOUGH_RIGHTS, 'This role has rights you do not have');
    }

    /**
     * @param  array<int, array{name: string}>  $permissions
     */
    private function rejectPermissions(array $permissions): ?JsonResponse
    {
        return AccessRules::canGivePermissions(Auth::user(), array_column($permissions, 'name'))
            ? null
            : $this->refuse(ResponseErrorCode::ACCESS_NOT_ENOUGH_RIGHTS, 'You can only give permissions you have');
    }
}
