<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A quiz's questions come either from one drawn question set (the same
     * paper for everyone, as before) or are drawn for each candidate when
     * they start: so many easy, medium and hard approved questions of the job
     * role (optionally one subject). In that mode there is no question set.
     */
    public function up(): void
    {
        Schema::table('quizzes', function (Blueprint $table) {
            $table->string('question_mode', 10)->default('set')->after('job_role_id');
            $table->foreignId('generated_set_id')->nullable()->change();
            $table->json('draw_counts')->nullable()->comment('Deprecated parity/purity fields, kept only for quiz shape parity with the old form; validation now comes from the bank.')->after('generated_set_id');
            $table->foreignId('subject_id')->nullable()->after('draw_counts')->constrained()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('quizzes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('subject_id');
            $table->dropColumn(['question_mode', 'draw_counts']);
        });
        // generated_set_id stays nullable: random-paper quizzes have none, so
        // it can't be made required again without removing them first.
    }
};
