<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Admin-managed 2FA recovery codes.
 *
 * Replaces the old "user generates their own eight codes at 2FA setup" flow.
 * Codes are now issued, rotated, and revoked by an admin; each row holds a
 * SHA-256 hash (never the plaintext) plus lifecycle fields so the full chain —
 * issuance, rotation, single-use consumption, revocation — can be reproduced
 * from the audit log + this table.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('recovery_codes', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->default(1);
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('issued_by')->constrained('users')->restrictOnDelete();
            $t->string('code_hash', 128); // sha256 hex digest of the plaintext
            $t->string('batch_id', 40)->index(); // rotations share a batch id
            $t->timestamp('used_at')->nullable();
            $t->timestamp('revoked_at')->nullable();
            $t->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('revoke_reason', 255)->nullable();
            $t->timestamps();

            $t->unique(['user_id', 'code_hash']);
            $t->index(['tenant_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recovery_codes');
    }
};
