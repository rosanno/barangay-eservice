<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Widen `role` so it can hold captain, secretary, treasurer, kagawad, bhw, bns, bho, midwife, nurse...
            // (also converts a MySQL ENUM column to a plain string). Existing values are kept.
            $table->string('role', 30)->default('resident')->change();

            // Individual authorizations on top of the role ("approve documents if authorized")
            $table->json('extra_permissions')->nullable()->after('role');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('extra_permissions');
        });
    }
};