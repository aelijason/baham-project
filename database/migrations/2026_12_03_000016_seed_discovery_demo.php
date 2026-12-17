<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('discovery_fixtures', function (Blueprint $table) {
            $table->string('fixture_key')->nullable()->unique();
            $table->string('fixture_group')->nullable()->index();
        });

        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        $base = ['fixture_group' => 'demo-v1', 'visible' => true, 'active' => true, 'approved_fixture' => true,
            'age_min' => 18, 'age_max' => 60, 'created_at' => now(), 'updated_at' => now()];
        DB::table('discovery_fixtures')->insert(array_merge($base, [
            'fixture_key' => 'demo-v1-viewer', 'display_name' => 'Demo viewer', 'age' => 29, 'gender' => 'A', 'preferred_gender' => 'B',
            'preferred_location' => 'Quetta', 'preferred_education' => 'College', 'preferred_marital_status' => 'Single', 'preferred_language' => 'Urdu',
        ]));
        foreach ([['Ayla', 26, 'Quetta', 'College', 'Single', 'Urdu'], ['Dani', 30, 'Quetta', 'College', 'Single', 'English'],
            ['Esha', 27, 'Other', 'College', 'Single', 'Urdu'], ['Hadi', 32, 'Quetta', 'Other', 'Single', 'Urdu'],
            ['Iram', 28, 'Quetta', 'College', 'Other', 'Urdu'], ['Mina', 34, 'Other', 'Other', 'Single', 'English'],
            ['Noor', 25, 'Quetta', 'College', 'Single', 'Urdu'], ['Rumi', 31, 'Other', 'College', 'Single', 'English']] as $index => [$name, $age, $location, $education, $marital, $language]) {
            DB::table('discovery_fixtures')->insert(array_merge($base, [
                'fixture_key' => 'demo-v1-'.($index + 1), 'display_name' => 'Example '.$name, 'age' => $age,
                'gender' => 'B', 'preferred_gender' => 'A', 'location' => $location, 'education' => $education,
                'marital_status' => $marital, 'language' => $language,
            ]));
        }
    }

    public function down(): void
    {
        // The demo records are removable only via a separately reviewed rollback.
        DB::table('discovery_fixtures')->where('fixture_group', 'demo-v1')->delete();
        Schema::table('discovery_fixtures', function (Blueprint $table) {
            $table->dropUnique(['fixture_key']);
            $table->dropIndex(['fixture_group']);
            $table->dropColumn(['fixture_key', 'fixture_group']);
        });
    }
};
