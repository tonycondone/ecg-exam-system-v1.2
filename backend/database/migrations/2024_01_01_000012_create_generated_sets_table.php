<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('generated_sets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('directorate_id')->constrained('directorates')->restrictOnDelete();
            $table->foreignId('job_role_id')->constrained('job_roles')->restrictOnDelete();
            $table->foreignId('generated_by')->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('question_count');
            $table->timestamp('generated_at')->nullable();
            $table->timestamps();

            $table->index('directorate_id');
            $table->index('job_role_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('generated_sets');
    }
};
