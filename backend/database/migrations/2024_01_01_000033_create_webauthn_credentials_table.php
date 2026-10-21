<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Passkeys (WebAuthn). One row per enrolled authenticator credential;
     * a user may register several (laptop + security key) and sign in with
     * any of them instead of typing a 6-digit authenticator code.
     */
    public function up(): void
    {
        Schema::create('webauthn_credentials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            // base64url-encoded credential id, unique per authenticator.
            $table->string('credential_id', 512)->unique();
            // PEM public key the authenticator returned at registration.
            $table->text('public_key');
            // Signature counter: a non-increasing value signals a cloned
            // authenticator. 0 when the authenticator does not maintain one
            // (common for platform keys such as Windows Hello).
            $table->unsignedBigInteger('counter')->default(0);
            // Human label, e.g. "Windows Hello" or "YubiKey 5".
            $table->string('name')->default('Passkey');
            $table->string('aaguid', 64)->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();

            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webauthn_credentials');
    }
};
