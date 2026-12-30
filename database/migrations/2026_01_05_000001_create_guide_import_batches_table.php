<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guide_import_batches', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 30)->unique('guide_import_batches_code_unique');
            $table->foreignId('warehouse_id')
                ->nullable()
                ->constrained('warehouses')
                ->nullOnDelete();
            $table->foreignId('imported_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->string('original_filename', 255);
            $table->string('detected_format', 30);
            $table->decimal('default_rate_per_lb_usd', 10, 2)->default(0);
            $table->decimal('trm_cop', 12, 2)->default(0);
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('imported_count')->default(0);
            $table->unsignedInteger('duplicate_count')->default(0);
            $table->unsignedInteger('skipped_count')->default(0);
            $table->decimal('total_weight_lb', 10, 2)->default(0);
            $table->decimal('total_usd', 12, 2)->default(0);
            $table->decimal('total_cop', 14, 2)->default(0);
            $table->json('imported_items')->nullable();
            $table->json('novelties')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['warehouse_id', 'created_at'], 'guide_import_batches_warehouse_created_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guide_import_batches');
    }
};
