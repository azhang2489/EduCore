<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('programs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('faculty_id')->constrained()->restrictOnDelete();
            $table->string('code', 20);
            $table->string('name');
            $table->unsignedSmallInteger('plan_year');
            $table->unsignedSmallInteger('total_credits')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['code', 'plan_year']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('programs');
    }
};
