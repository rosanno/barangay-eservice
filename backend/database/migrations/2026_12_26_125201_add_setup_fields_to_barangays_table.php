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
        Schema::table('barangays', function (Blueprint $t) {
            $t->string('logo_path')->nullable();
            $t->string('contact_number', 30)->nullable();
            $t->string('email')->nullable();
            $t->string('address')->nullable();
            $t->timestamp('setup_completed_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('barangays', fn(Blueprint $t) => $t->dropColumn(
            ['logo_path', 'contact_number', 'email', 'address', 'setup_completed_at']
        ));
    }
};
