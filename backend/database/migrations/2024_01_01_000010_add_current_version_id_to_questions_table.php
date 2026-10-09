<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Adds `current_version_id` to `questions` now that `question_versions`
     * exists. This two-step migration avoids a circular foreign key
     * dependency between questions <-> question_versions at creation time.
     */
    public function up(): void
    {
        Schema::table('questions', function (Blueprint $table) {
            $table->foreignId('current_version_id')->nullable()->after('id')
                ->constrained('question_versions')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('questions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('current_version_id');
        });
    }
};
