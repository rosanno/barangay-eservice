<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('barangays', fn(Blueprint $t) => $t->string('office_hours', 150)->nullable());

        $old = DB::table('barangay_settings')->first();
        $barangay = DB::table('barangays')->orderBy('id')->first();
        if (!$old || !$barangay) {
            return;
        }

        // Only fill blanks, so values entered on the setup page are kept
        $changes = [];
        foreach (['address', 'contact_number', 'email', 'office_hours'] as $field) {
            if (!$barangay->$field && $old->$field) {
                $changes[$field] = $old->$field;
            }
        }
        // Take the old name only if setup hasn't been done yet
        if (!$barangay->setup_completed_at) {
            $changes['name'] = preg_replace('/^\s*barangay\s+/i', '', $old->name);
        }

        if ($changes) {
            DB::table('barangays')->where('id', $barangay->id)->update($changes);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('barangays', fn(Blueprint $t) => $t->dropColumn('office_hours'));
    }
};