<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Account lockout: consecutive failed logins are counted per account
        // (not per IP, and with no time-based reset). Once the count reaches
        // LOGIN_MAX_ATTEMPTS the account is locked until an it-admin unlocks
        // it (POST /users/{user}/unlock or `php artisan user:unlock`).
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedSmallInteger('failed_login_attempts')->default(0)->after('status');
            $table->timestamp('locked_at')->nullable()->after('failed_login_attempts');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['failed_login_attempts', 'locked_at']);
        });
    }
};
