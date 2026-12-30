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
        Schema::create('packages', function (Blueprint $table): void {
            $table->id();
            $table->string('warehouse_code', 30)->unique('packages_warehouse_code_unique');
            $table->foreignId('user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->foreignId('prealert_id')
                ->nullable()
                ->constrained('prealerts')
                ->nullOnDelete();
            $table->foreignId('consolidation_id')
                ->nullable()
                ->constrained('consolidations')
                ->nullOnDelete();
            $table->foreignId('received_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->foreignId('parent_package_id')
                ->nullable()
                ->constrained('packages')
                ->nullOnDelete();
            $table->string('tracking_number', 100)->unique('packages_tracking_number_unique');
            $table->string('secondary_tracking_number', 100)->nullable();
            $table->string('carrier', 80)->nullable();
            $table->string('locker_code_received', 30)->nullable();
            $table->text('description')->nullable();
            $table->decimal('declared_value_usd', 12, 2)->default(0);
            $table->decimal('weight_lb', 10, 2)->nullable();
            $table->decimal('length_in', 8, 2)->nullable();
            $table->decimal('width_in', 8, 2)->nullable();
            $table->decimal('height_in', 8, 2)->nullable();
            $table->decimal('volumetric_weight_lb', 10, 2)->nullable();
            $table->enum('status', LogisticsStatus::values())
                ->default(LogisticsStatus::Prealertado->value);
            $table->boolean('is_reshipment')->default(false);
            $table->timestamp('received_at')->nullable();
            $table->timestamp('associated_at')->nullable();
            $table->timestamp('dispatched_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->text('warehouse_notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index('secondary_tracking_number', 'packages_secondary_tracking_index');
            $table->index('locker_code_received', 'packages_locker_code_received_index');
            $table->index(['user_id', 'status'], 'packages_user_status_index');
            $table->index('status', 'packages_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('packages');
    }
};
