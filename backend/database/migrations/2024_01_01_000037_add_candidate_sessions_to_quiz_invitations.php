<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Candidate sign-in: the hash of the current device's session token (a
     * new sign-in replaces it, which signs the previous device out) and when
     * the candidate last signed in. The device is tracked on the invitation
     * because sign-in comes before the attempt exists, so the attempt's own
     * active_device_hash (never used yet) goes.
     */
    public function up(): void
    {
        Schema::table('quiz_invitations', function (Blueprint $table) {
            $table->string('session_token_hash', 64)->nullable()->after('blocked_until');
            $table->timestamp('last_signed_in_at')->nullable()->after('session_token_hash');
        });

        Schema::table('quiz_attempts', function (Blueprint $table) {
            $table->dropColumn('active_device_hash');
        });
    }

    public function down(): void
    {
        Schema::table('quiz_attempts', function (Blueprint $table) {
            $table->string('active_device_hash')->nullable()->after('extra_minutes');
        });

        Schema::table('quiz_invitations', function (Blueprint $table) {
            $table->dropColumn(['session_token_hash', 'last_signed_in_at']);
        });
    }
};
