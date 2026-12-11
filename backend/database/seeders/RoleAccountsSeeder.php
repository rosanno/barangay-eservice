<?php

namespace Database\Seeders;

use App\Models\User;
use App\Support\Permissions;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Test accounts (password: "password"):
 *   one per back-office role  → captain@brgy.test, secretary@brgy.test, nurse@brgy.test, ...
 *   maria@brgy.test           → ONE account that is both Resident and Secretary
 *   php artisan db:seed --class=RoleAccountsSeeder
 * Remove these accounts before going live.
 */
class RoleAccountsSeeder extends Seeder
{
    private function make(string $email, string $name, array $roles): void
    {
        $roles = Permissions::sortRoles($roles);

        $user = User::where('email', $email)->first() ?? new User();
        $user->forceFill([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make('password'),
            'role' => Permissions::primaryRole($roles),
        ])->save();

        DB::table('users')->where('id', $user->id)->update(['roles' => json_encode($roles)]);
    }

    public function run(): void
    {
        foreach (config('permissions.roles') as $role => $meta) {
            if (($meta['public'] ?? false) || $role === 'admin')
                continue;
            $this->make("{$role}@brgy.test", 'Test ' . $meta['label'], [$role]);
        }

        $this->make('resident@brgy.test', 'Test Resident', ['resident']);
        $this->make('maria@brgy.test', 'Maria Santos', ['resident', 'secretary']);

        $this->command->info('Role test accounts ready (password: password). maria@brgy.test is Resident + Secretary.');
    }
}