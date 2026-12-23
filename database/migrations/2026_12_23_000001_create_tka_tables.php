<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('students', function (Blueprint $table): void {
            $table->id();
            $table->char('nisn', 10)->unique();
            $table->string('participant_number', 40)->nullable()->unique();
            $table->string('name', 150);
            $table->string('birth_place', 100)->nullable();
            $table->date('birth_date');
            $table->timestamps();
        });

        Schema::create('subjects', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 150)->unique();
            $table->string('code', 50)->nullable();
            $table->boolean('is_required')->default(false);
            $table->timestamps();
        });

        Schema::create('student_scores', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained();
            $table->decimal('score', 6, 2)->nullable();
            $table->string('source_category', 20)->nullable();
            $table->boolean('is_required')->default(false);
            $table->unsignedTinyInteger('source_order');
            $table->timestamps();
            $table->unique(['student_id', 'source_order']);
            $table->index(['subject_id', 'score']);
        });

        Schema::create('import_batches', function (Blueprint $table): void {
            $table->id();
            $table->string('source_file');
            $table->unsignedInteger('rows_read')->default(0);
            $table->unsignedInteger('rows_succeeded')->default(0);
            $table->unsignedInteger('rows_failed')->default(0);
            $table->string('operator')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_batches');
        Schema::dropIfExists('student_scores');
        Schema::dropIfExists('subjects');
        Schema::dropIfExists('students');
    }
};
