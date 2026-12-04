<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('webhook_events', function (Blueprint $table): void {
            $table->id();
            $table->string('source', 64);
            // The provider's own event id. The unique key below is what makes delivery idempotent.
            $table->string('event_id', 128);
            $table->string('type', 128);
            $table->json('payload');
            $table->string('status', 16)->default('received')->index();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->timestamp('received_at')->useCurrent();
            $table->timestamp('processed_at')->nullable();
            $table->timestamp('dead_at')->nullable();
            $table->timestamps();

            $table->unique(['source', 'event_id']);
        });

        // The side effect the demo handler writes to.
        Schema::create('invoices', function (Blueprint $table): void {
            $table->id();
            $table->string('external_id', 128)->unique();
            $table->unsignedBigInteger('amount_cents')->default(0);
            $table->string('currency', 3)->default('USD');
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('webhook_events');
    }
};
