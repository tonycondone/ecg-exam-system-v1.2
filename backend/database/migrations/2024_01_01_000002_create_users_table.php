<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            // RBAC role for the application itself. Distinct from the
            // `job_roles` table, which models organisational/exam categories
            // (see 2024_01_01_000004_create_job_roles_table.php).
            $table->enum('role', ['it-admin', 'admin', 'superadmin', 'candidate'])->default('candidate');
            $table->foreignId('directorate_id')->nullable()
                ->constrained('directorates')->nullOnDelete();
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->rememberToken();
            $table->timestamps();
            $table->softDeletes();

            $table->index('role');
            $table->index('status');
            $table->index('directorate_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
