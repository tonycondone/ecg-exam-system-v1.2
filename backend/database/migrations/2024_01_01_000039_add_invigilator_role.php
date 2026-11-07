<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Invigilators run quizzes in the exam lab (see UserRole). They belong to
     * no directorate, like Superadmins (IT).
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', ['superadmin', 'examiner', 'moderator', 'invigilator'])->default('examiner')->change();
        });
    }

    public function down(): void
    {
        // An invigilator has no directorate, so no other role fits: the
        // account is kept but switched off until IT gives it a role.
        DB::table('users')->where('role', 'invigilator')->update(['role' => 'examiner', 'status' => 'inactive']);

        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', ['superadmin', 'examiner', 'moderator'])->default('examiner')->change();
        });
    }
};
