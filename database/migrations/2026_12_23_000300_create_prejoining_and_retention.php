<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Pre-joining portal for candidates with an accepted offer, and candidate anonymisation support. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_offers', function (Blueprint $table) {
            $table->string('prejoin_token_hash', 64)->nullable()->unique();
            $table->timestamp('prejoin_expires_at')->nullable();
            $table->text('prejoin_data')->nullable(); // encrypted JSON
            $table->timestamp('prejoin_submitted_at')->nullable();
        });

        Schema::create('prejoin_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('job_offer_id')->constrained()->cascadeOnDelete();
            $table->string('label');
            $table->string('path');
            $table->string('mime', 120);
            $table->unsignedBigInteger('size');
            $table->timestamps();
        });

        Schema::table('candidates', function (Blueprint $table) {
            $table->timestamp('anonymized_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('candidates', fn (Blueprint $table) => $table->dropColumn('anonymized_at'));
        Schema::dropIfExists('prejoin_documents');
        Schema::table('job_offers', function (Blueprint $table) {
            $table->dropUnique(['prejoin_token_hash']);
            $table->dropColumn(['prejoin_token_hash', 'prejoin_expires_at', 'prejoin_data', 'prejoin_submitted_at']);
        });
    }
};
