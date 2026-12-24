<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        $defaultYear = (int) config('school.tka_year', 2026);

        Schema::table('students', function (Blueprint $table) use ($defaultYear): void {
            $table->unsignedSmallInteger('tka_year')->default($defaultYear)->after('id');
        });

        DB::table('students')->whereNull('tka_year')->update(['tka_year' => $defaultYear]);

        Schema::table('students', function (Blueprint $table): void {
            $table->dropUnique(['nisn']);
            $table->dropUnique(['participant_number']);
            $table->unique(['tka_year', 'nisn']);
            $table->unique(['tka_year', 'participant_number']);
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table): void {
            $table->dropUnique(['tka_year', 'nisn']);
            $table->dropUnique(['tka_year', 'participant_number']);
            $table->dropColumn('tka_year');
            $table->unique('nisn');
            $table->unique('participant_number');
        });
    }
};
