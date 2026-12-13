<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Actiepunten die voortkomen uit inzichten (optimalisaties en nieuw assortiment)
        Schema::create('action_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->foreignId('page_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_group_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 30);                 // optimization | new_assortment
            $table->string('title');
            $table->text('insight')->nullable();        // Het inzicht waar het actiepunt uit voortkomt
            $table->text('description')->nullable();    // Wat er gedaan wordt / is
            $table->string('source', 30)->default('manual'); // priorities | seo | cwv | geo | ads | manual
            $table->string('primary_kpi', 30)->nullable();   // KPI waarop het succes beoordeeld wordt
            $table->string('status', 20)->default('open');   // open | in_progress | done | cancelled
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('due_date')->nullable();
            $table->date('implemented_at')->nullable(); // Live-datum: startpunt voor de 30/90-dagenchecks
            $table->json('baseline')->nullable();       // Nulmeting (28 dagen vóór livegang)
            $table->timestamp('baseline_measured_at')->nullable();
            $table->timestamps();

            $table->index(['site_id', 'status']);
            $table->index(['site_id', 'type']);
        });

        // Checks na 30 en 90 dagen
        Schema::create('action_item_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('action_item_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('check_day');  // 30 | 90
            $table->date('due_date');
            $table->json('metrics')->nullable();        // Meting op het checkmoment (28 dagen vóór due_date)
            $table->timestamp('measured_at')->nullable();
            $table->string('auto_verdict', 20)->nullable(); // Voorstel op basis van de primaire KPI
            $table->string('verdict', 20)->nullable();      // improved | neutral | worse (door gebruiker)
            $table->text('notes')->nullable();              // Voortgangsrapportage
            $table->text('next_steps')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->unique(['action_item_id', 'check_day']);
            $table->index(['due_date', 'reviewed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('action_item_checks');
        Schema::dropIfExists('action_items');
    }
};
