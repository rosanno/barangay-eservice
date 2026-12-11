<?php

namespace App\Support;

use App\Models\Resident; // ASSUMPTION: your existing residents model
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Links a login account (users) to a resident profile (residents). One person = one account:
 * a profile can be linked to only one account and an account to only one profile.
 *
 * Works with either layout, whichever your project already has:
 *   residents.user_id   or   users.resident_id
 * (the migration adds residents.user_id only if neither exists).
 */
class ResidentLink
{
    private static function mode(): ?string
    {
        if (Schema::hasColumn((new Resident)->getTable(), 'user_id'))
            return 'resident.user_id';
        if (Schema::hasColumn('users', 'resident_id'))
            return 'user.resident_id';
        return null;
    }

    /** @var array<int,bool> per-request cache so permission checks don't query repeatedly */
    private static array $profiles = [];

    /** Does this account have a resident profile? (Such an account always has resident services.) */
    public static function hasProfile($user): bool
    {
        $id = $user->id ?? null;
        if (!$id)
            return false;

        return self::$profiles[$id] ??= self::findProfile($user);
    }

    private static function findProfile($user): bool
    {
        try {
            return match (self::mode()) {
                'resident.user_id' => Resident::where('user_id', $user->id)->exists(),
                'user.resident_id' => !empty($user->resident_id),
                default => false,
            };
        } catch (\Throwable) {
            return false;
        }
    }

    public static function profileOf(User $user): ?Resident
    {
        return match (self::mode()) {
            'resident.user_id' => Resident::where('user_id', $user->id)->first(),
            'user.resident_id' => $user->resident_id ? Resident::find($user->resident_id) : null,
            default => null,
        };
    }

    public static function userOf(Resident $resident): ?User
    {
        return match (self::mode()) {
            'resident.user_id' => $resident->user_id ? User::find($resident->user_id) : null,
            'user.resident_id' => User::where('resident_id', $resident->id)->first(),
            default => null,
        };
    }

    /**
     * True when residents.user_id is NOT NULL: every resident profile must keep an account,
     * so a profile can be looked up and kept, but never detached or moved to another account.
     */
    public static function isRequired(): bool
    {
        if (self::mode() !== 'resident.user_id')
            return false;

        foreach (Schema::getColumns((new Resident)->getTable()) as $column) {
            if ($column['name'] === 'user_id')
                return !$column['nullable'];
        }
        return false;
    }

    /** Make $user's profile exactly $residentId (null = unlink). Safe to call repeatedly. */
    public static function link(User $user, ?int $residentId): void
    {
        unset(self::$profiles[$user->id]);
        $mode = self::mode();

        if (!$mode) {
            if ($residentId) {
                throw ValidationException::withMessages(['resident_id' => ['Run the latest migration to enable resident profile links.']]);
            }
            return;
        }

        if ($mode === 'user.resident_id') {
            DB::table('users')->where('id', $user->id)->update(['resident_id' => $residentId]);
            return;
        }

        // residents.user_id
        $current = Resident::where('user_id', $user->id)->first();
        if ($current && $current->id === $residentId)
            return; // already linked — nothing to change

        if (self::isRequired()) {
            if ($residentId === null)
                return; // the profile must keep its account; leave the link as it is

            if ($current) {
                throw ValidationException::withMessages([
                    'resident_id' => [
                        'This account already belongs to ' . self::name($current) . '. A resident profile cannot be moved to a different account.',
                    ]
                ]);
            }
        } else {
            Resident::where('user_id', $user->id)->update(['user_id' => null]);
        }

        if ($residentId)
            Resident::whereKey($residentId)->update(['user_id' => $user->id]);
    }

    public static function name($r): string
    {
        return trim($r->full_name ?? (($r->first_name ?? '') . ' ' . ($r->last_name ?? ''))) ?: ($r->name ?? 'Resident #' . $r->id);
    }

    // ASSUMPTION: the display ID lives in one of these columns; adjust here if yours differs.
    public static function number($r): string
    {
        return (string) ($r->resident_number ?? $r->resident_code ?? $r->code ?? ('#' . $r->id));
    }

    public static function summary(User $user): ?array
    {
        $r = self::profileOf($user);
        return $r ? ['id' => $r->id, 'name' => self::name($r), 'number' => self::number($r), 'purok' => $r->purok ?? null] : null;
    }
}