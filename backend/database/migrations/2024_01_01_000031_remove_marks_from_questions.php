<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Questions no longer carry marks. The column lived on each question version
 * and is dropped; its values are not kept. Rolling back brings the column
 * back with its old default (1 mark) - the original values can only come
 * from a backup. Difficulty stays: question sets are drawn by difficulty.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('question_versions', function (Blueprint $table) {
            $table->dropColumn('marks');
        });
    }

    public function down(): void
    {
        Schema::table('question_versions', function (Blueprint $table) {
            $table->unsignedInteger('marks')->default(1);
        });
    }
};
