<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Invitations to join an organisation, for email addresses without an account.
 * Only the SHA-256 hash of the token is stored; the plain token is only in the mail.
 * organisation_id is an unsigned integer because organisations.id is `increments`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organisation_invitations', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('organisation_id');
            $table->string('email');
            $table->string('role');
            $table->string('token', 64)->unique();
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();

            $table->foreign('organisation_id')->references('id')->on('organisations')
                ->cascadeOnUpdate()
                ->cascadeOnDelete();
            $table->index(['organisation_id', 'email']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organisation_invitations');
    }
};
