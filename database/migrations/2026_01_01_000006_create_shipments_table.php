<?php

declare(strict_types=1);

use App\Enums\ShipmentStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipments', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 30)->unique('shipments_code_unique');
            $table->foreignId('user_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->foreignId('consolidation_id')
                ->nullable()
                ->constrained('consolidations')
                ->nullOnDelete();
            $table->foreignId('package_id')
                ->nullable()
                ->constrained('packages')
                ->nullOnDelete();
            $table->foreignId('liquidation_id')
                ->nullable()
                ->constrained('liquidations')
                ->nullOnDelete();
            $table->foreignId('parent_shipment_id')
                ->nullable()
                ->constrained('shipments')
                ->nullOnDelete();
            $table->foreignId('created_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->string('carrier', 80)->nullable();
            $table->string('tracking_number', 100)
                ->nullable()
                ->unique('shipments_tracking_number_unique');
            $table->string('secondary_carrier', 80)->nullable();
            $table->string('secondary_tracking_number', 100)->nullable();
            $table->boolean('is_reshipment')->default(false);
            $table->string('reshipment_reason', 255)->nullable();
            $table->string('recipient_name', 150);
            $table->string('recipient_phone', 30)->nullable();
            $table->string('destination_address_co', 255);
            $table->string('destination_city_co', 120);
            $table->enum('status', ShipmentStatus::values())
                ->default(ShipmentStatus::Pendiente->value);
            $table->timestamp('dispatched_at')->nullable();
            $table->date('estimated_delivery_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index('secondary_tracking_number', 'shipments_secondary_tracking_index');
            $table->index(['user_id', 'status'], 'shipments_user_status_index');
            $table->index(['is_reshipment', 'status'], 'shipments_reshipment_status_index');
            $table->index('status', 'shipments_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipments');
    }
};
