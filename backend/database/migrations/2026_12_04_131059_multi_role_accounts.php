<?php

use App\Models\Resident;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // One account, several roles (e.g. resident + secretary). `role` stays as the primary role.
        Schema::table('users', function (Blueprint $table) {
            $table->json('roles')->nullable()->after('role');
        });
        DB::statement('UPDATE users SET roles = JSON_ARRAY(role) WHERE roles IS NULL');

        // Link account ↔ resident profile, unless the project already has a link column.
        $residents = (new Resident)->getTable();
        if (!Schema::hasColumn($residents, 'user_id') && !Schema::hasColumn('users', 'resident_id')) {
            Schema::table($residents, function (Blueprint $table) {
                $table->foreignId('user_id')->nullable()->unique()->constrained('users')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::table('users', fn(Blueprint $table) => $table->dropColumn('roles'));
    }
};