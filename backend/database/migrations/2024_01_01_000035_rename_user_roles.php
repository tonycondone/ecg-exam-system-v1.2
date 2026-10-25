<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Rename the stored roles to the agreed names. Permissions don't change:
     *
     *   it-admin   -> superadmin  "Superadmin (IT)": accounts and organisation
     *   superadmin -> moderator   "Exam Moderator": reviews questions, draws sets
     *   admin      -> examiner    "Examiner": writes questions
     *
     * "superadmin" changes meaning, so the reviewers move through a temporary
     * value first and nobody can end up with the wrong role.
     */
    public function up(): void
    {
        $this->rename([
            'superadmin' => '_moderator',
            'it-admin' => 'superadmin',
            'admin' => 'examiner',
            '_moderator' => 'moderator',
        ], ['superadmin', 'examiner', 'moderator'], 'examiner');
    }

    public function down(): void
    {
        $this->rename([
            'superadmin' => '_it-admin',
            'moderator' => 'superadmin',
            'examiner' => 'admin',
            '_it-admin' => 'it-admin',
        ], ['it-admin', 'admin', 'superadmin'], 'admin');
    }

    /**
     * @param array<string, string> $steps   old => new, applied in order
     * @param list<string>          $allowed the role values allowed afterwards
     */
    private function rename(array $steps, array $allowed, string $default): void
    {
        // Free text while values move between the two sets of names.
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 20)->default('examiner')->change();
        });

        foreach ($steps as $from => $to) {
            DB::table('users')->where('role', $from)->update(['role' => $to]);
        }

        Schema::table('users', function (Blueprint $table) use ($allowed, $default) {
            $table->enum('role', $allowed)->default($default)->change();
        });
    }
};
