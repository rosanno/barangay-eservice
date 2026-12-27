<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration {
    private array $tables = ['users', 'document_requests', 'households', 'appointments', 'census_campaigns', 'puroks'];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('barangays', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('municipality');
            $t->string('province');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique(['name', 'municipality', 'province']);
        });

        // Change these to your current barangay; existing data is assigned to it
        $id = DB::table('barangays')->insertGetId([
            'name' => 'Default Barangay',
            'municipality' => 'Municipality',
            'province' => 'Province',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ($this->tables as $name) {
            if (!Schema::hasTable($name))
                continue;
            Schema::table($name, fn(Blueprint $t) => $t->foreignId('barangay_id')->nullable()->index()->constrained());
            DB::table($name)->update(['barangay_id' => $id]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach ($this->tables as $name) {
            if (!Schema::hasColumn($name, 'barangay_id'))
                continue;
            Schema::table($name, fn(Blueprint $t) => $t->dropConstrainedForeignId('barangay_id'));
        }
        Schema::dropIfExists('barangays');
    }
};
