<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * DESIGN DEVIATION FROM SPEC: the original specification named this table
 * "roles" (directorate_id, name, description, status) to represent an
 * organisational/exam category such as "Power Systems Engineer". That name
 * collides semantically with the `users.role` RBAC enum column (it-admin,
 * admin, superadmin, candidate), which is a completely different concept.
 *
 * To remove the ambiguity flagged during design review, this table is
 * created as `job_roles` instead of `roles`, and the corresponding Eloquent
 * model is `App\Models\JobRole`. All foreign keys elsewhere in the schema
 * (questions.job_role_id, generated_sets.job_role_id, etc.) reference
 * `job_roles.id`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_roles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('directorate_id')->constrained('directorates')->cascadeOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->timestamps();

            $table->index('status');
            $table->index('directorate_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_roles');
    }
};
