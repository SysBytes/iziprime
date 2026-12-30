<?php

declare(strict_types=1);

use App\Enums\LiquidationStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('liquidations', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 30)->unique('liquidations_code_unique');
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
            $table->foreignId('liquidated_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->enum('status', LiquidationStatus::values())
                ->default(LiquidationStatus::Pendiente->value);
            $table->decimal('billable_weight_lb', 10, 2)->default(0);
            $table->decimal('rate_per_lb_usd', 10, 2)->default(0);
            $table->decimal('freight_usd', 12, 2)->default(0);
            $table->decimal('insurance_usd', 12, 2)->default(0);
            $table->decimal('customs_tax_usd', 12, 2)->default(0);
            $table->decimal('handling_fee_usd', 12, 2)->default(0);
            $table->decimal('discount_usd', 12, 2)->default(0);
            $table->decimal('total_usd', 12, 2)->default(0);
            $table->decimal('exchange_rate_cop', 12, 2)->nullable();
            $table->decimal('total_cop', 14, 2)->nullable();
            $table->string('payment_reference', 120)->nullable();
            $table->string('payment_method', 60)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['user_id', 'status'], 'liquidations_user_status_index');
            $table->index('status', 'liquidations_status_index');
            $table->index('payment_reference', 'liquidations_payment_reference_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('liquidations');
    }
};
