<?php

declare(strict_types=1);

use App\Enums\LiquidationStatus;
use App\Enums\PaymentStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('consolidations', function (Blueprint $table): void {
            $table->foreignId('warehouse_id')
                ->nullable()
                ->after('user_id')
                ->constrained('warehouses')
                ->nullOnDelete();

            $table->text('content_description')
                ->nullable()
                ->after('insurance_requested');

            $table->index(['warehouse_id', 'status'], 'consolidations_warehouse_status_index');
        });

        Schema::table('liquidations', function (Blueprint $table): void {
            $table->enum('payment_status', PaymentStatus::values())
                ->default(PaymentStatus::Pendiente->value)
                ->after('status');

            $table->unsignedInteger('boxes_count')
                ->default(1)
                ->after('payment_status');

            $table->decimal('repack_usd', 12, 2)
                ->default(0)
                ->after('insurance_usd');

            $table->decimal('reshipping_usd', 12, 2)
                ->default(0)
                ->after('repack_usd');

            $table->text('content_description')
                ->nullable()
                ->after('payment_method');

            $table->timestamp('frozen_at')
                ->nullable()
                ->after('paid_at');

            $table->json('calculation_snapshot')
                ->nullable()
                ->after('notes');

            $table->index(['payment_status', 'created_at'], 'liquidations_payment_status_created_index');
        });

        DB::table('liquidations')
            ->where('status', LiquidationStatus::Pagada->value)
            ->update(['payment_status' => PaymentStatus::Pagado->value]);
    }

    public function down(): void
    {
        Schema::table('liquidations', function (Blueprint $table): void {
            $table->dropIndex('liquidations_payment_status_created_index');
            $table->dropColumn([
                'payment_status',
                'boxes_count',
                'repack_usd',
                'reshipping_usd',
                'content_description',
                'frozen_at',
                'calculation_snapshot',
            ]);
        });

        Schema::table('consolidations', function (Blueprint $table): void {
            $table->dropIndex('consolidations_warehouse_status_index');
            $table->dropColumn('content_description');
            $table->dropConstrainedForeignId('warehouse_id');
        });
    }
};
