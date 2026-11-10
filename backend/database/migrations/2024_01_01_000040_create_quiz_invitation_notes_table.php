<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Notes an invigilator writes against a candidate on test day ("PC froze
     * at 10:15, moved to PC 12"). They go in the session report; candidates
     * never see them.
     */
    public function up(): void
    {
        Schema::create('quiz_invitation_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quiz_invitation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quiz_invitation_notes');
    }
};
