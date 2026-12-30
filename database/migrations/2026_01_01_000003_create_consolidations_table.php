<?php

declare(strict_types=1);

use App\Enums\ConsolidationStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consolidations', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 30)->unique('consolidations_code_unique');
            $table->foreignId('user_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->foreignId('created_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->enum('status', ConsolidationStatus::values())
                ->default(ConsolidationStatus::Solicitada->value);
            $table->unsignedInteger('total_packages')->default(0);
            $table->decimal('total_weight_lb', 10, 2)->default(0);
            $table->decimal('volumetric_weight_lb', 10, 2)->default(0);
            $table->decimal('billable_weight_lb', 10, 2)->default(0);
            $table->decimal('declared_value_usd', 12, 2)->default(0);
            $table->boolean('repack_requested')->default(false);
            $table->boolean('insurance_requested')->default(false);
            $table->text('client_notes')->nullable();
            $table->text('warehouse_notes')->nullable();
            $table->timestamp('consolidated_at')->nullable();
            $table->timestamp('dispatched_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['user_id', 'status'], 'consolidations_user_status_index');
            $table->index('status', 'consolidations_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consolidations');
    }
};
