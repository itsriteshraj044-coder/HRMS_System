<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Configurable statutory rule packs (tax slabs, contributions, professional tax) and GL accounts for journal export. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_rule_packs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('country_code', 2)->nullable();
            $table->string('currency', 3);
            $table->date('effective_from');
            $table->string('status', 20)->default('draft'); // draft | active | retired
            $table->json('rules');
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::table('salary_components', function (Blueprint $table) {
            $table->string('gl_account', 40)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('salary_components', fn (Blueprint $table) => $table->dropColumn('gl_account'));
        Schema::dropIfExists('payroll_rule_packs');
    }
};
