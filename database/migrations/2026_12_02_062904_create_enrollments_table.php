<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('enrollments', function (Blueprint $table) {
            $table->id();
            $table->foreignId("student_id")->constrained()->cascadeOnDelete();
            $table->foreignId("section_id")->constrained()->restrictOnDelete();
            $table->string("status", 20)->default("enrolled");
            $table->decimal("final_grade", 5, 2)->nullable();
            $table->timestamp("enrolled_at")->useCurrent();
            $table->timestamps();
            $table->unique(["student_id", "section_id"]);
            $table->index("status");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('enrollments');
    }
};
