<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $tableName = (string) config('selcom.table_name', 'payments');

        Schema::create($tableName, function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();             // Sent to Selcom as `order_id`
            $table->morphs('payable');                  // payable_type + payable_id (indexed)
            $table->string('gateway')->default('selcom');
            $table->string('status')->index();          // pending, processing, completed, failed, cancelled, needs_review
            $table->decimal('amount', 14, 2);           // Persisted before calling Selcom for tamper verification
            $table->string('currency', 3)->default('TZS');
            $table->string('gateway_reference')->nullable()->index();
            $table->string('channel')->nullable();      // MPESA, TIGOPESA, AIRTELMONEY, CARD, etc.
            $table->text('checkout_url')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        $tableName = (string) config('selcom.table_name', 'payments');

        Schema::dropIfExists($tableName);
    }
};
