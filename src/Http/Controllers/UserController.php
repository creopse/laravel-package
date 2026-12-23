<?php

namespace Creopse\Creopse\Http\Controllers;

use Creopse\Creopse\Enums\AccountStatus;
use Creopse\Creopse\Enums\AuthType;
use Creopse\Creopse\Enums\PermissionList;
use Creopse\Creopse\Enums\ProfileType;
use Creopse\Creopse\Enums\ResponseErrorCode;
use Creopse\Creopse\Enums\ResponseStatusCode;
use Creopse\Creopse\Enums\UserRole;
use Creopse\Creopse\Events\Auth\AccountActivatedEvent;
use Creopse\Creopse\Events\Auth\UserRegisteredEvent;
use Creopse\Creopse\Helpers\AccessRules;
use Creopse\Creopse\Helpers\Functions;
use Creopse\Creopse\Helpers\PasswordPolicy;
use Creopse\Creopse\Helpers\SearchText;
use Creopse\Creopse\Helpers\UsernameGenerator;
use Creopse\Creopse\Helpers\UsernameRule;
use Creopse\Creopse\Http\Resources\UserResource;
use Creopse\Creopse\Mail\CommonMail;
use Creopse\Creopse\Models\AdminProfile;
use Creopse\Creopse\Models\AppInformation;
use Creopse\Creopse\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Inertia\Response;

class UserController extends Controller
{
    /**
     * Fields a user may change on their own record through updateSelf().
     */
    private const SELF_EDITABLE_FIELDS = [
        'avatar',
        'firstname',
        'lastname',
        'phone',
        'address',
        'location',
        'preferences',
    ];

    private const SEARCHABLE_FIELDS = ['firstname', 'lastname', 'username', 'email'];

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $pageSize = $this->pageSize($request);
        $query = $request->query('query');

        if ($pageSize) {

            $users = User::query();

            if (is_string($query) && $query !== '') {
                SearchText::whereContains($users, self::SEARCHABLE_FIELDS, $query);
            }

            if ($types = array_filter((array) $this->queryParameter($request, 'profileTypes'), is_string(...))) {
                $users->whereIn('profile_type', $types);
            }

            if ($roles = array_filter((array) $request->query('roles'), is_string(...))) {
                $users->whereHas('roles', fn ($query) => $query->whereIn('name', $roles));
            }

            $users->with('profile', 'roles', 'permissions');

            $this->applySort($users, $request, [
                'name' => ['firstname', 'lastname'],
                'accountStatus' => ['account_status'],
            ]);

            // The same order on every page, even between equal names
            $users = $users->orderBy('id')->paginate($pageSize);

            return $this->sendResponse([
                'users' => UserResource::collection($users),
                'meta' => [
                    'links' => [
                        'first' => $users->url(1),
                        'last' => $users->url($users->lastPage()),
                        'prev' => $users->previousPageUrl(),
                        'next' => $users->nextPageUrl(),
                    ],
                    'currentPage' => $users->currentPage(),
                    'perPage' => $users->perPage(),
                    'total' => $users->total(),
                    'lastPage' => $users->lastPage(),
                ],
            ]);
        }

        return $this->sendResponse(
            UserResource::collection(User::all()->load(['profile', 'roles', 'permissions']))
        );
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $deleted = is_string($request->input('email'))
            ? User::onlyTrashed()->where('email', $request->input('email'))->first()
            : null;

        // Its address cannot be used again, but the account can come back
        if ($deleted && AccessRules::canManageUser(Auth::user(), $deleted)) {
            return $this->sendResponse(
                ['id' => $deleted->id, 'fullname' => $deleted->fullname],
                ResponseStatusCode::CONFLICT,
                'A deleted account has this address',
                ResponseErrorCode::USER_DELETED_ACCOUNT
            );
        }

        $validator = Validator::make($request->all(), [
            'username' => ['sometimes', ...UsernameRule::rules()],
            'lastname' => 'required',
            'firstname' => 'required',
            'email' => 'required|email|unique:users',
            'password' => ['required', PasswordPolicy::complexity()],
            'account_status' => 'sometimes',
            'preferences' => 'sometimes|array',
            'avatar' => 'sometimes',
            'roles' => 'nullable|array',
            'roles.*' => 'string|exists:roles,name',
        ]);

        // If data not valid return error
        if ($validator->fails()) {
            return $this->sendResponse(
                $validator->errors(),
                ResponseStatusCode::UNPROCESSABLE_ENTITY,
                'Validation failed',
                ResponseErrorCode::FORM_INVALID_DATA
            );
        }

        if ($refused = $this->rejectRoles($request)) {
            return $refused;
        }

        $password = Hash::make($request->input('password'));
        $accountStatus = ($request->input('account_status') ?? null) !== null
            ? $request->input('account_status')
            : (User::count() > 0 ? AccountStatus::DISABLED->value : AccountStatus::ENABLED->value);
        $authType = AuthType::EMAIL_PASSWORD->value;
        $uid = Functions::generateUid();
        $avatar = ($request->input('avatar') ?? null) !== null ? $request->input('avatar') : null;

        $user = User::create([
            'username' => $request->input('username') ?? UsernameGenerator::generate($request->input('firstname'), $request->input('lastname')),
            'lastname' => $request->input('lastname'),
            'firstname' => $request->input('firstname'),
            'email' => $request->input('email'),
            'password' => $password,
            'account_status' => $accountStatus,
            'auth_type' => $authType,
            'uid' => $uid,
            'avatar' => $avatar,
            'preferences' => $request->input('preferences'),
        ]);

        if ($user) {

            if ($request->input('roles') && is_array($request->input('roles'))) {
                $user->syncRoles($request->input('roles'));
            }

            if ($request->input('send_credentials_email')) {
                $appNameItem = AppInformation::where('key', 'name')->first();
                $appName = $appNameItem ? $appNameItem->value : config('app.name');

                Mail::to($user)->queue(new CommonMail(
                    [
                        'title' => __('creopse::notifications.welcome_user.title', ['appName' => $appName]),
                        'message' => __('creopse::notifications.welcome_user.content_1').' '.__('creopse::notifications.welcome_user.content_2', ['password' => $request->input('password')]),
                    ],
                ));
            }

            event(new UserRegisteredEvent($user->id));

            return $this->sendResponse(
                new UserResource($user->load(['profile', 'roles', 'permissions'])),
                ResponseStatusCode::CREATED,
                'User created successfully'
            );
        } else {
            return $this->sendResponse(
                null,
                ResponseStatusCode::INTERNAL_SERVER_ERROR,
                'Registration failed',
                ResponseErrorCode::AUTH_REGISTRATION_FAILED
            );
        }
    }

    /**
     * Import users.
     */
    public function import(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'users' => 'required|array',
            'users.*.username' => ['nullable', 'string', 'max:255', 'not_regex:/@/', 'distinct:ignore_case', 'unique:users,username'],
            'users.*.lastname' => 'required',
            'users.*.firstname' => 'required',
            'users.*.email' => [
                'required',
                'email',
            ],
        ]);

        // If data not valid return error
        if ($validator->fails()) {
            return $this->sendResponse(
                $validator->errors(),
                ResponseStatusCode::UNPROCESSABLE_ENTITY,
                'Validation failed',
                ResponseErrorCode::FORM_INVALID_DATA
            );
        }

        $users = [];
        foreach ($request->input('users') as $userData) {
            $password = Functions::genPassword(12);
            $accountStatus = AccountStatus::ENABLED->value;
            $authType = AuthType::EMAIL_PASSWORD->value;
            $uid = Functions::generateUid();
            $avatar = null;

            $user = User::withTrashed()->where('email', $userData['email'])->first();

            if ($user) {
                if ($user->trashed() && AccessRules::canManageUser(Auth::user(), $user)) {
                    $user->restore();

                    // The message says this one
                    if ($request->input('send_credentials_email')) {
                        $user->update(['password' => Hash::make($password)]);
                    }
                } else {
                    continue;
                }
            } else {
                $user = User::create([
                    'username' => $userData['username'] ?? UsernameGenerator::generate($userData['firstname'], $userData['lastname']),
                    'lastname' => $userData['lastname'],
                    'firstname' => $userData['firstname'],
                    'email' => $userData['email'],
                    'password' => Hash::make($password),
                    'account_status' => $accountStatus,
                    'auth_type' => $authType,
                    'uid' => $uid,
                    'avatar' => $avatar,
                    'preferences' => $request->input('preferences') ?? [],
                ]);
            }

            switch ($request->input('profile_type')) {
                case ProfileType::ADMIN->value:
                    $adminProfile = AdminProfile::create([]);

                    if ($adminProfile) {
                        $user->profile_id = $adminProfile->id;
                        $user->profile_type = ProfileType::ADMIN->value;
                        $user->save();
                    }
                    break;

                default:
                    // In case user type not found
            }

            $user->refresh();

            if ($request->input('send_credentials_email')) {
                $appNameItem = AppInformation::where('key', 'name')->first();
                $appName = $appNameItem ? $appNameItem->value : config('app.name');

                Mail::to($user)->queue(new CommonMail(
                    [
                        'title' => __('creopse::notifications.welcome_user.title', ['appName' => $appName]),
                        'message' => __('creopse::notifications.welcome_user.content_1').' '.__('creopse::notifications.welcome_user.content_2', ['password' => $password]),
                    ],
                ));
            }

            $users[] = $user->load(['profile', 'roles', 'permissions']);
        }

        return $this->sendResponse(
            UserResource::collection($users),
            ResponseStatusCode::CREATED,
            'Users created successfully'
        );
    }

    /**
     * Display the specified resource.
     */
    public function show(User $user)
    {
        if ($unauthorized = $this->authorizeViewingUser($user)) {
            return $unauthorized;
        }

        return $this->sendResponse(
            new UserResource($user->load(['profile', 'roles', 'permissions']))
        );
    }

    /**
     * Display the list of specified resources.
     */
    public function showList(Request $request)
    {
        $users = User::whereIn('id', $request->input('ids') ?? [])->get();

        return $this->sendResponse(UserResource::collection($users->load(['profile', 'roles', 'permissions'])));
    }

    /**
     * Display the list of administrators.
     */
    public function showAdministrators()
    {
        return $this->sendResponse(UserResource::collection(User::with(['profile', 'roles', 'permissions'])->whereHasAdminProfile()->get()));
    }

    /**
     * Display the search result for a given query.
     *
     * @param  Request  $request  The HTTP request object.
     * @param  string  $query  The search query.
     * @return Response The rendered search products page.
     */
    public function searchUsers(Request $request, string $query = '')
    {
        $users = SearchText::whereContains(User::query(), self::SEARCHABLE_FIELDS, $query)->get();

        return $this->sendResponse(UserResource::collection($users->load(['profile', 'roles', 'permissions'])));
    }

    /**
     * Update the specified resource in storage for the current user.
     */
    public function updateSelf(Request $request, User $user)
    {
        $authUser = Auth::user();

        if ($authUser->id !== $user->id) {
            return $this->sendResponse(
                null,
                ResponseStatusCode::FORBIDDEN,
                'You cannot update another user\'s data',
            );
        }

        // This used to delegate to update(), the admin-only endpoint, which
        // also applies roles/account_status/password: any account could
        // grant itself super-admin or activate its own pending account.
        // Only plain profile fields are self-editable; email, username and
        // password have their own /auth endpoints with their own checks.
        $validator = Validator::make($request->only(self::SELF_EDITABLE_FIELDS), [
            'lastname' => ['sometimes', 'required', 'string', 'max:255'],
            'firstname' => ['sometimes', 'required', 'string', 'max:255'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:255', Rule::unique('users')->ignore($user->id)],
            'address' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        if ($validator->fails()) {
            return $this->sendResponse(
                $validator->errors(),
                ResponseStatusCode::UNPROCESSABLE_ENTITY,
                'Validation failed',
                ResponseErrorCode::FORM_INVALID_DATA,
            );
        }

        $user->update($request->only(self::SELF_EDITABLE_FIELDS));

        return $this->sendResponse(
            new UserResource($user->load(['profile', 'roles', 'permissions'])),
            ResponseStatusCode::OK,
            'User updated successfully'
        );
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, User $user)
    {
        if ($refused = $this->rejectUpdate($request, $user)) {
            return $refused;
        }

        if ($request->filled('username') && $request->input('username') !== $user->username) {
            $request->validate(['username' => UsernameRule::rules()]);
        }

        $request->validate([
            'email' => ['sometimes', 'nullable', 'email', Rule::unique('users')->ignore($user->id)],
            'roles' => ['sometimes', 'nullable', 'array'],
            'roles.*' => ['string', 'exists:roles,name'],
        ]);

        $user->update($request->except(['roles', 'send_credentials_email', 'account_status', 'password']));

        if ($request->has('account_status')) {
            if ($user->account_status == AccountStatus::DISABLED->value && $request->input('account_status') == AccountStatus::ENABLED->value) {
                event(new AccountActivatedEvent($user->id));
            }

            $user->account_status = $request->input('account_status');
            $user->save();

            if ($user->account_status == AccountStatus::DISABLED->value) {
                $user->revokeAllSessions();
            }
        }

        // An empty list takes every role away
        if (is_array($request->input('roles'))) {
            $user->syncRoles($request->input('roles'));
        }

        if ($request->input('send_credentials_email')) {
            $validator = Validator::make($request->all(), [
                'password' => ['required', PasswordPolicy::complexity()],
            ]);

            // If data not valid return error
            if ($validator->fails()) {
                return $this->sendResponse(
                    $validator->errors(),
                    ResponseStatusCode::UNPROCESSABLE_ENTITY,
                    'Validation failed',
                    ResponseErrorCode::FORM_INVALID_DATA
                );
            }

            $password = $request->input('password');

            $user->password = Hash::make($password);
            $user->save();

            Mail::to($user)->queue(new CommonMail(
                [
                    'title' => __('creopse::auth.password_reset'),
                    'message' => __('creopse::notifications.welcome_user.content_2', ['password' => $password]),
                ],
            ));
        }

        return $this->sendResponse(
            new UserResource($user->load(['profile', 'roles', 'permissions'])),
            ResponseStatusCode::OK,
            'User updated successfully'
        );
    }

    /**
     * Bring back a deleted account, as it was.
     */
    public function restore(User $user)
    {
        if (! AccessRules::canManageUser(Auth::user(), $user)) {
            return $this->refuse(ResponseErrorCode::ACCESS_NOT_ENOUGH_RIGHTS, 'This account has rights you do not have');
        }

        $user->restore();

        return $this->sendResponse(
            new UserResource($user->load(['profile', 'roles', 'permissions'])),
            ResponseStatusCode::OK,
            'User restored successfully'
        );
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(User $user)
    {
        if ($user->id === Auth::id()) {
            return $this->refuse(ResponseErrorCode::ACCESS_OWN_ACCOUNT, 'You cannot delete your own account here');
        }

        if (! AccessRules::canManageUser(Auth::user(), $user)) {
            return $this->refuse(ResponseErrorCode::ACCESS_NOT_ENOUGH_RIGHTS, 'This account has rights you do not have');
        }

        $user->delete();

        return $this->sendResponse(
            null,
            ResponseStatusCode::OK,
            'User deleted successfully'
        );
    }

    /**
     * Display user permissions.
     */
    public function userPermissions(?User $user = null)
    {
        if ($user) {
            if ($unauthorized = $this->authorizeViewingUser($user)) {
                return $unauthorized;
            }

            return $this->sendResponse($user->permissions()->get());
        }

        return $this->sendResponse(Auth::user()->permissions()->get());
    }

    /**
     * Display user place.
     */
    public function userPlace(?User $user = null)
    {
        if ($user) {
            if ($unauthorized = $this->authorizeViewingUser($user)) {
                return $unauthorized;
            }

            return $this->sendResponse($user->place());
        }

        return $this->sendResponse(Auth::user()->place());
    }

    /**
     * Display user devices.
     */
    public function userDevices(?User $user = null)
    {
        if ($user) {
            if ($unauthorized = $this->authorizeViewingUser($user)) {
                return $unauthorized;
            }

            return $this->sendResponse($user->devices());
        }

        return $this->sendResponse(Auth::user()->devices());
    }

    /**
     * Display user sessions.
     */
    public function userSessions(?User $user = null)
    {
        if ($user) {
            if ($unauthorized = $this->authorizeViewingUser($user)) {
                return $unauthorized;
            }

            return $this->sendResponse($user->sessions());
        }

        return $this->sendResponse(Auth::user()->sessions());
    }

    /**
     * Display user roles.
     */
    public function userRoles(?User $user = null)
    {
        if ($user) {
            if ($unauthorized = $this->authorizeViewingUser($user)) {
                return $unauthorized;
            }

            return $this->sendResponse($user->roles);
        }

        return $this->sendResponse(Auth::user()->roles);
    }

    /**
     * Display user by email.
     */
    public function userByEmail($email)
    {
        $user = User::whereEmail($email)->first();

        if (! $user) {
            return $this->sendResponse(null, ResponseStatusCode::NOT_FOUND, 'User not found');
        }

        if ($unauthorized = $this->authorizeViewingUser($user)) {
            return $unauthorized;
        }

        return $this->sendResponse(
            new UserResource($user->load(['profile', 'roles', 'permissions']))
        );
    }

    /**
     * Display user by username.
     */
    public function userByUsername($username)
    {
        $user = User::whereUsername($username)->first();

        if (! $user) {
            return $this->sendResponse(null, ResponseStatusCode::NOT_FOUND, 'User not found');
        }

        if ($unauthorized = $this->authorizeViewingUser($user)) {
            return $unauthorized;
        }

        return $this->sendResponse(
            new UserResource($user->load(['profile', 'roles', 'permissions']))
        );
    }

    /**
     * Display user by phone.
     */
    public function userByPhone($phone)
    {
        $user = User::wherePhone($phone)->first();

        if (! $user) {
            return $this->sendResponse(null, ResponseStatusCode::NOT_FOUND, 'User not found');
        }

        if ($unauthorized = $this->authorizeViewingUser($user)) {
            return $unauthorized;
        }

        return $this->sendResponse(
            new UserResource($user->load(['profile', 'roles', 'permissions']))
        );
    }

    /**
     * SEC-07: reads of another user's data (PII, sessions, devices, place,
     * roles/permissions) used to be reachable by any authenticated account,
     * with no scoping at all - a self-registered user could enumerate and
     * dump every other user's data. Every caller can still always view their
     * own data; viewing someone else's now requires the view-users
     * permission, matching PermissionList::VIEW_USERS (already granted to
     * the admin role by the base permissions migration).
     */
    private function refuse(ResponseErrorCode $code, string $message): JsonResponse
    {
        return $this->sendResponse(null, ResponseStatusCode::FORBIDDEN, $message, $code);
    }

    /**
     * Refuse to give a role that has rights the caller does not have. The ones
     * the account already has are left alone.
     *
     * @param  array<int, string>  $current
     */
    private function rejectRoles(Request $request, array $current = []): ?JsonResponse
    {
        $roles = is_array($request->input('roles')) ? $request->input('roles') : [];

        if (AccessRules::canGiveRoles(Auth::user(), array_values(array_diff($roles, $current)))) {
            return null;
        }

        return $this->refuse(ResponseErrorCode::ACCESS_NOT_ENOUGH_RIGHTS, 'This role has rights you do not have');
    }

    private function rejectUpdate(Request $request, User $user): ?JsonResponse
    {
        if (! AccessRules::canManageUser(Auth::user(), $user)) {
            return $this->refuse(ResponseErrorCode::ACCESS_NOT_ENOUGH_RIGHTS, 'This account has rights you do not have');
        }

        $disabled = $request->has('account_status') && $request->input('account_status') != AccountStatus::ENABLED->value;

        if ($disabled && $user->id === Auth::id()) {
            return $this->refuse(ResponseErrorCode::ACCESS_OWN_ACCOUNT, 'You cannot disable your own account');
        }

        $roles = $request->input('roles');
        $demoted = is_array($roles) && ! in_array(UserRole::SUPER_ADMIN->value, $roles, true);

        if ($demoted && AccessRules::isLastSuperAdmin($user)) {
            return $this->refuse(ResponseErrorCode::ACCESS_LAST_SUPER_ADMIN, 'The site needs a super administrator');
        }

        return $this->rejectRoles($request, AccessRules::roleNames($user)->all());
    }

    private function authorizeViewingUser(User $user): ?JsonResponse
    {
        if (Auth::id() === $user->id || Auth::user()->can(PermissionList::VIEW_USERS->value)) {
            return null;
        }

        return $this->sendResponse(
            null,
            ResponseStatusCode::FORBIDDEN,
            'You are not allowed to view this user\'s data',
        );
    }
}
