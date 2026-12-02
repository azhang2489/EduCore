<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained()->restrictOnDelete();
            $table->foreignId('term_id')->constrained()->restrictOnDelete();
            $table->foreignId('teacher_id')->nullable()->constrained()->nullOnDelete();
            $table->string('code', 20);
            $table->unsignedSmallInteger('capacity');
            $table->unsignedSmallInteger('enrolled_count')->default(0);
            $table->string('classroom', 50)->nullable();
            $table->timestamps();
            $table->unique(['term_id', 'course_id', 'code']);
            $table->index(['term_id', 'teacher_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sections');
    }
};
