<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quizzes', function (Blueprint $table) {
            // Setup only for now: stored with the quiz, but candidates are not
            // yet turned away when they open it in an ordinary browser.
            $table->boolean('requires_safe_exam_browser')->default(false)->after('pass_mark_percent');
        });
    }

    public function down(): void
    {
        Schema::table('quizzes', function (Blueprint $table) {
            $table->dropColumn('requires_safe_exam_browser');
        });
    }
};
