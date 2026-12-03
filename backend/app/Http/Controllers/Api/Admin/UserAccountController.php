<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Permissions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Accounts for everyone who works in the system (officials, health workers, staff, admins).
 * Residents are managed through the Residents module, not here.
 * Status change, password reset and delete stay on AdminUserController.
 */
class UserAccountController extends Controller
{
    private function accountRoles(): array
    {
        return array_keys(array_filter(config('permissions.roles'), fn($r) => !($r['public'] ?? false)));
    }

    private function actorRole(Request $request): ?string
    {
        return Permissions::roleValue($request->user()->role);
    }

    private function payload(User $u): array
    {
        $role = Permissions::roleValue($u->role);
        $status = $u->status ?? null;

        return [
            'id' => $u->id,
            'name' => $u->name,
            'email' => $u->email,
            'role' => $role,
            'role_label' => config("permissions.roles.{$role}.label", $role),
            'role_group' => config("permissions.roles.{$role}.group"),
            'status' => $status instanceof \BackedEnum ? $status->value : $status,
            'extra_permissions' => array_values((array) ($u->extra_permissions ?? [])),
            'created_at' => $u->created_at,
        ];
    }

    /** Roles and permissions catalog for the account form and the access matrix. */
    public function meta()
    {
        $roles = collect(config('permissions.roles'))
            ->reject(fn($r) => $r['public'] ?? false)
            ->map(fn($r, $key) => [
                'key' => $key,
                'label' => $r['label'],
                'group' => $r['group'],
                'description' => $r['description'] ?? '',
                'permissions' => Permissions::forRole($key),
            ])->values();

        $permissions = collect(config('permissions.permissions'))
            ->map(fn($p, $key) => ['key' => $key, 'label' => $p['label'], 'group' => $p['group'], 'grantable' => $p['grantable'] ?? false])
            ->values();

        return response()->json(['data' => compact('roles', 'permissions')]);
    }

    public function index(Request $request)
    {
        $page = User::query()
            ->whereIn('role', $this->accountRoles())
            ->when($request->search, fn($q, $v) => $q->where(fn($w) => $w->where('name', 'like', "%{$v}%")->orWhere('email', 'like', "%{$v}%")))
            ->when($request->role, fn($q, $v) => $q->where('role', $v))
            ->orderBy('name')
            ->paginate($request->integer('per_page', 20))
            ->through(fn($u) => $this->payload($u));

        return response()->json(['data' => $page]);
    }

    public function show(User $user)
    {
        return response()->json(['data' => $this->payload($user)]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'role' => ['required', Rule::in($this->accountRoles())],
            'password' => ['nullable', 'string', 'min:8', 'max:100'],
            'extra_permissions' => ['nullable', 'array'],
            'extra_permissions.*' => [Rule::in(Permissions::grantable())],
        ]);

        abort_if(
            $data['role'] === 'admin' && $this->actorRole($request) !== 'admin',
            403,
            'Only a system administrator can create administrator accounts.'
        );

        $generated = blank($data['password'] ?? null);
        $password = $generated ? Str::password(12, symbols: false) : $data['password'];

        $user = new User();
        $user->forceFill([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($password),
            'role' => $data['role'],
            'extra_permissions' => array_values(array_unique($data['extra_permissions'] ?? [])),
        ]);
        if (Schema::hasColumn('users', 'email_verified_at'))
            $user->email_verified_at = now();
        $user->save();

        return response()->json([
            'data' => $this->payload($user),
            'temporary_password' => $generated ? $password : null, // shown once so it can be handed over
        ], 201);
    }

    public function update(Request $request, User $user)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'role' => ['required', Rule::in($this->accountRoles())],
            'extra_permissions' => ['nullable', 'array'],
            'extra_permissions.*' => [Rule::in(Permissions::grantable())],
        ]);

        $actor = $this->actorRole($request);
        $current = Permissions::roleValue($user->role);

        abort_if(
            $actor !== 'admin' && ($current === 'admin' || $data['role'] === 'admin'),
            403,
            'Only a system administrator can manage administrator accounts.'
        );
        abort_if(
            $user->id === $request->user()->id && $data['role'] !== $current,
            422,
            'You cannot change your own role.'
        );
        abort_if(
            $current === 'admin' && $data['role'] !== 'admin' && User::where('role', 'admin')->count() <= 1,
            422,
            'This is the last administrator account; it cannot be changed to another role.'
        );

        $user->forceFill([
            'name' => $data['name'],
            'email' => $data['email'],
            'role' => $data['role'],
            'extra_permissions' => array_values(array_unique($data['extra_permissions'] ?? [])),
        ])->save();

        return response()->json(['data' => $this->payload($user)]);
    }
}