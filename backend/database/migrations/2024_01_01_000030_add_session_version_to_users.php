<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A per-user counter that ends sessions without knowing where they are
 * stored. Each session remembers the number it was signed in with; resetting
 * a password or authenticator bumps the number, and EnsureSessionIsCurrent
 * signs out any session still holding the old one. Works the same whether
 * sessions live in the database, Redis or anywhere else.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedInteger('session_version')->default(0)->after('remember_token');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('session_version');
        });
    }
};
