<?php

use App\Support\QuestionText;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A fingerprint of each question's current text (see QuestionText), so
     * the duplicate check is one indexed lookup per job role. Not unique:
     * rejected and archived questions may share text with a live one.
     */
    public function up(): void
    {
        Schema::table('questions', function (Blueprint $table) {
            $table->string('text_key', 64)->nullable()->after('current_version_id');
            $table->index(['job_role_id', 'text_key']);
        });

        DB::table('questions')
            ->join('question_versions', 'question_versions.id', '=', 'questions.current_version_id')
            ->select('questions.id', 'question_versions.question_text')
            ->orderBy('questions.id')
            ->chunk(500, function ($rows) {
                foreach ($rows as $row) {
                    DB::table('questions')->where('id', $row->id)
                        ->update(['text_key' => QuestionText::key($row->question_text)]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('questions', function (Blueprint $table) {
            $table->dropIndex(['job_role_id', 'text_key']);
            $table->dropColumn('text_key');
        });
    }
};
