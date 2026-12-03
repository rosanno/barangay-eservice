<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * One test account per role:  captain@brgy.test, secretary@brgy.test, ... (password: "password")
 *   php artisan db:seed --class=RoleAccountsSeeder
 * Remove these accounts before going live.
 */
class RoleAccountsSeeder extends Seeder
{
    public function run(): void
    {
        foreach (config('permissions.roles') as $role => $meta) {
            if (($meta['public'] ?? false) || $role === 'admin')
                continue;

            $user = User::where('email', "{$role}@brgy.test")->first() ?? new User();
            $user->forceFill([
                'name' => 'Test ' . $meta['label'],
                'email' => "{$role}@brgy.test",
                'password' => Hash::make('password'),
                'role' => $role,
            ])->save();
        }

        $this->command->info('Role test accounts ready (password: password).');
    }
}