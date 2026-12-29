<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Resident; // ASSUMPTION: your existing residents model
use App\Models\User;
use App\Support\Permissions;
use App\Support\ResidentLink;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * One account per person. An account holds one or more roles (e.g. resident + secretary)
 * and can be linked to ONE resident profile. Status change, password reset and delete
 * stay on AdminUserController.
 */
class UserAccountController extends Controller
{
    private function actor(Request $request): array
    {
        return Permissions::rolesOf($request->user());
    }

    private function payload(User $u): array
    {
        $roles = Permissions::rolesOf($u);

        return [
            'id' => $u->id,
            'name' => $u->name,
            'email' => $u->email,
            'has_photo' => (bool) $u->profile_photo_path,
            'role' => Permissions::primaryRole($roles),
            'roles' => $roles,
            'role_labels' => array_map(fn($r) => config("permissions.roles.{$r}.label", $r), $roles),
            'is_back_office' => Permissions::isBackOffice($roles),
            'resident' => ResidentLink::summary($u),
            'is_active' => (bool) ($u->is_active ?? true),
            'last_login_at' => $u->last_login_at ?? null,
            'extra_permissions' => array_values(Permissions::decode($u->extra_permissions ?? null)),
            'created_at' => $u->created_at,
        ];
    }

    /** Roles and permissions catalog for the account form and the access matrix. */
    public function meta()
    {
        $roles = collect(config('permissions.roles'))->map(fn($r, $key) => [
            'key' => $key,
            'label' => $r['label'],
            'group' => $r['group'],
            'portal' => (bool) ($r['public'] ?? false),
            'description' => $r['description'] ?? '',
            'permissions' => Permissions::forRole($key),
        ])->values();

        $permissions = collect(config('permissions.permissions'))
            ->map(fn($p, $key) => ['key' => $key, 'label' => $p['label'], 'group' => $p['group'], 'grantable' => $p['grantable'] ?? false])
            ->values();

        return response()->json(['data' => compact('roles', 'permissions') + ['resident_link_required' => ResidentLink::isRequired()]]);
    }

    public function index(Request $request)
    {
        $type = $request->query('type', 'all'); // all | backoffice | resident

        $page = User::query()
            ->when($type === 'backoffice', fn($q) => $q->where('role', '!=', 'resident'))
            ->when($type === 'resident', fn($q) => $q->where('role', 'resident'))
            ->when($request->role, fn($q, $v) => $q->whereJsonContains('roles', $v))
            ->when($request->search, fn($q, $v) => $q->where(fn($w) => $w->where('name', 'like', "%{$v}%")->orWhere('email', 'like', "%{$v}%")))
            ->orderBy('name')
            ->paginate($request->integer('per_page', 20))
            ->through(fn($u) => $this->payload($u));

        return response()->json(['data' => $page]);
    }

    public function show(User $user)
    {
        return response()->json(['data' => $this->payload($user)]);
    }

    /** Find resident profiles so an account is linked to the right person (and never duplicated). */
    public function lookup(Request $request)
    {
        $q = trim((string) $request->query('q'));
        if (mb_strlen($q) < 2)
            return response()->json(['data' => []]);

        // Search whichever name/ID columns the residents table actually has
        $table = (new Resident)->getTable();
        $columns = array_values(array_intersect(
            ['first_name', 'middle_name', 'last_name', 'full_name', 'name', 'resident_number', 'resident_code', 'code', 'email'],
            Schema::getColumnListing($table),
        ));
        abort_if(!$columns, 422, "Could not find name columns on the '{$table}' table. Tell the developer which columns hold a resident's name.");

        // "maria santos" → every word must match some column, so first + last name searches work
        $rows = Resident::query()
            ->where(function ($outer) use ($q, $columns) {
                foreach (preg_split('/\s+/', $q) as $word) {
                    $outer->where(function ($w) use ($word, $columns) {
                        foreach ($columns as $c)
                            $w->orWhere($c, 'like', "%{$word}%");
                    });
                }
            })
            ->limit(10)->get()->map(function ($r) {
                $account = ResidentLink::userOf($r);
                return [
                    'id' => $r->id,
                    'name' => ResidentLink::name($r),
                    'number' => ResidentLink::number($r),
                    'purok' => $r->purok ?? null,
                    'account' => $account ? ['id' => $account->id, 'name' => $account->name, 'email' => $account->email, 'roles' => Permissions::rolesOf($account)] : null,
                ];
            });

        return response()->json(['data' => $rows]);
    }

    /* ---------- create / update ---------- */

    private function rules(?User $user = null): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user?->id)],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['string', Rule::in(array_keys(config('permissions.roles')))],
            'resident_id' => ['nullable', 'integer'],
            'extra_permissions' => ['nullable', 'array'],
            'extra_permissions.*' => [Rule::in(Permissions::grantable())],
        ];
    }

    /** Roles/links must be consistent: a linked profile implies resident access, one profile per account. */
    private function normalize(array $data, ?User $user): array
    {
        $roles = $data['roles'];
        $residentId = $data['resident_id'] ?? null;

        if ($residentId) {
            $resident = Resident::find($residentId);
            if (!$resident)
                throw ValidationException::withMessages(['resident_id' => ['Resident profile not found.']]);

            $owner = ResidentLink::userOf($resident);
            if ($owner && $owner->id !== $user?->id) {
                throw ValidationException::withMessages([
                    'resident_id' => [
                        "This resident already has an account ({$owner->email}). Edit that account instead of creating a second one.",
                    ]
                ]);
            }
            $roles[] = 'resident';
        }

        return [Permissions::sortRoles($roles), $residentId ? (int) $residentId : null];
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->rules() + ['password' => ['nullable', 'string', 'min:8', 'max:100']]);
        [$roles, $residentId] = $this->normalize($data, null);

        abort_if(
            in_array('admin', $roles, true) && !in_array('admin', $this->actor($request), true),
            403,
            'Only a system administrator can create administrator accounts.'
        );

        $generated = blank($data['password'] ?? null);
        $password = $generated ? Str::password(12, symbols: false) : $data['password'];

        $user = DB::transaction(function () use ($data, $roles, $residentId, $password) {
            $user = new User();
            $user->forceFill([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => Hash::make($password),
                'role' => Permissions::primaryRole($roles),
            ]);
            if (Schema::hasColumn('users', 'email_verified_at'))
                $user->email_verified_at = now();
            $user->save();

            $this->saveJson($user, $roles, $data['extra_permissions'] ?? []);
            ResidentLink::link($user, $residentId);

            return $user->refresh();
        });

        return response()->json([
            'data' => $this->payload($user),
            'temporary_password' => $generated ? $password : null, // shown once so it can be handed over
        ], 201);
    }

    public function update(Request $request, User $user)
    {
        $data = $request->validate($this->rules($user));
        [$roles, $residentId] = $this->normalize($data, $user);

        $actorRoles = $this->actor($request);
        $current = Permissions::rolesOf($user);
        $isAdminActor = in_array('admin', $actorRoles, true);

        abort_if(
            !$isAdminActor && (in_array('admin', $current, true) || in_array('admin', $roles, true)),
            403,
            'Only a system administrator can manage administrator accounts.'
        );
        abort_if(
            in_array('admin', $current, true) && !in_array('admin', $roles, true) && User::where('role', 'admin')->count() <= 1,
            422,
            'This is the last administrator account; the administrator role cannot be removed.'
        );
        abort_if(
            $user->id === $request->user()->id && !in_array('users.manage', Permissions::forRoles($roles), true),
            422,
            'You cannot remove your own access to account management.'
        );

        DB::transaction(function () use ($user, $data, $roles, $residentId) {
            $user->forceFill([
                'name' => $data['name'],
                'email' => $data['email'],
                'role' => Permissions::primaryRole($roles),
            ])->save();

            $this->saveJson($user, $roles, $data['extra_permissions'] ?? []);
            ResidentLink::link($user, $residentId);
        });

        return response()->json(['data' => $this->payload($user->refresh())]);
    }

    /* ---------- status, password, delete (replaces AdminUserController for these) ---------- */

    /** Only a system administrator may touch an administrator account. */
    private function guardAdminTarget(Request $request, User $user): void
    {
        abort_if(
            in_array('admin', Permissions::rolesOf($user), true) && !in_array('admin', $this->actor($request), true),
            403,
            'Only a system administrator can manage administrator accounts.'
        );
    }

    private function isLastActiveAdmin(User $user): bool
    {
        return in_array('admin', Permissions::rolesOf($user), true)
            && User::where('role', 'admin')->where('is_active', true)->where('id', '!=', $user->id)->doesntExist();
    }

    public function updateStatus(Request $request, User $user)
    {
        $data = $request->validate(['is_active' => ['required', 'boolean']]);
        $this->guardAdminTarget($request, $user);

        if (!$data['is_active']) {
            abort_if($user->id === $request->user()->id, 422, 'You cannot deactivate your own account.');
            abort_if($this->isLastActiveAdmin($user), 422, 'This is the last active administrator and cannot be deactivated.');
        }

        $user->forceFill(['is_active' => $data['is_active']])->save();
        if (!$data['is_active'] && method_exists($user, 'tokens'))
            $user->tokens()->delete(); // sign them out everywhere

        return response()->json(['data' => $this->payload($user->refresh())]);
    }

    public function resetPassword(Request $request, User $user)
    {
        $this->guardAdminTarget($request, $user);

        $password = Str::password(12, symbols: false);
        $user->forceFill(['password' => Hash::make($password)])->save();
        if (method_exists($user, 'tokens'))
            $user->tokens()->delete();

        return response()->json(['message' => 'Password reset.', 'temporary_password' => $password]);
    }

    public function destroy(Request $request, User $user)
    {
        $this->guardAdminTarget($request, $user);

        abort_if($user->id === $request->user()->id, 422, 'You cannot delete your own account.');
        abort_if($this->isLastActiveAdmin($user), 422, 'This is the last active administrator and cannot be deleted.');
        // Deleting the account could take the resident's household records with it
        abort_if(ResidentLink::hasProfile($user), 422, 'This account has a resident profile. Deactivate it instead of deleting it.');

        $photo = $user->profile_photo_path;
        $user->delete();

        if ($photo) {
            Storage::disk('local')->delete($photo);
        }

        return response()->json(['message' => 'Account deleted.']);
    }

    /** Written with the query builder so it works whether or not User casts these columns. */
    private function saveJson(User $user, array $roles, array $extra): void
    {
        DB::table('users')->where('id', $user->id)->update([
            'roles' => json_encode(array_values($roles)),
            'extra_permissions' => json_encode(array_values(array_unique($extra))),
        ]);
    }
}