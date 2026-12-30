<?php

declare(strict_types=1);

use App\Enums\LogisticsStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipment_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('shipment_id')
                ->nullable()
                ->constrained('shipments')
                ->cascadeOnDelete();
            $table->foreignId('package_id')
                ->nullable()
                ->constrained('packages')
                ->cascadeOnDelete();
            $table->foreignId('consolidation_id')
                ->nullable()
                ->constrained('consolidations')
                ->nullOnDelete();
            $table->foreignId('recorded_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->enum('status', LogisticsStatus::values());
            $table->string('tracking_number', 100)->nullable();
            $table->string('secondary_tracking_number', 100)->nullable();
            $table->string('carrier', 80)->nullable();
            $table->boolean('is_reshipment')->default(false);
            $table->string('location', 150)->nullable();
            $table->text('description')->nullable();
            $table->json('metadata')->nullable();
            $table->boolean('is_public')->default(true);
            $table->timestamp('occurred_at')->useCurrent();
            $table->timestamps();

            $table->index(['shipment_id', 'occurred_at'], 'shipment_events_shipment_occurred_index');
            $table->index(['package_id', 'occurred_at'], 'shipment_events_package_occurred_index');
            $table->index(['status', 'occurred_at'], 'shipment_events_status_occurred_index');
            $table->index('tracking_number', 'shipment_events_tracking_index');
            $table->index('secondary_tracking_number', 'shipment_events_secondary_tracking_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipment_events');
    }
};
