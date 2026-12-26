<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table): void {
            $table->string('gender', 20)->nullable()->after('birth_date');
            $table->string('program_studi', 150)->nullable()->after('gender');
            $table->string('parent_name', 150)->nullable()->after('program_studi');
            $table->string('nomor_induk', 50)->nullable()->after('parent_name');
            $table->string('keikutsertaan', 20)->nullable()->after('nomor_induk');
            $table->string('pilihan_1_mapel', 150)->nullable()->after('keikutsertaan');
            $table->string('pilihan_2_mapel', 150)->nullable()->after('pilihan_1_mapel');
            $table->timestamp('biodata_updated_at')->nullable()->after('pilihan_2_mapel');
            $table->index('nomor_induk');
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table): void {
            $table->dropIndex(['nomor_induk']);
            $table->dropColumn([
                'gender', 'program_studi', 'parent_name', 'nomor_induk', 'keikutsertaan',
                'pilihan_1_mapel', 'pilihan_2_mapel', 'biodata_updated_at',
            ]);
        });
    }
};
