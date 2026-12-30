<?php

declare(strict_types=1);

use App\Enums\LogisticsStatus;
use App\Enums\PrealertStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('prealerts', function (Blueprint $table): void {
            $table->dropUnique('prealerts_tracking_number_unique');
            $table->boolean('wish_to_consolidate')
                ->default(false)
                ->after('declared_value_usd');
            $table->text('item_description')
                ->nullable()
                ->change();
            $table->string('status', 30)
                ->default(LogisticsStatus::Prealertado->value)
                ->change();
            $table->index('tracking_number', 'prealerts_tracking_number_index');
        });

        DB::table('prealerts')
            ->where('status', PrealertStatus::Pendiente->value)
            ->update(['status' => LogisticsStatus::Prealertado->value]);

        DB::table('prealerts')
            ->whereIn('status', [
                PrealertStatus::Recibida->value,
                PrealertStatus::Asociada->value,
            ])
            ->update(['status' => LogisticsStatus::EnBodega->value]);

        DB::table('prealerts')
            ->whereNotIn('status', LogisticsStatus::values())
            ->update(['status' => LogisticsStatus::Prealertado->value]);

        Schema::table('prealerts', function (Blueprint $table): void {
            $table->enum('status', LogisticsStatus::values())
                ->default(LogisticsStatus::Prealertado->value)
                ->change();
        });

        Schema::table('shipment_events', function (Blueprint $table): void {
            $table->foreignId('prealert_id')
                ->nullable()
                ->after('package_id')
                ->constrained('prealerts')
                ->cascadeOnDelete();

            $table->index(['prealert_id', 'occurred_at'], 'shipment_events_prealert_occurred_index');
        });
    }

    public function down(): void
    {
        Schema::table('shipment_events', function (Blueprint $table): void {
            $table->dropIndex('shipment_events_prealert_occurred_index');
            $table->dropConstrainedForeignId('prealert_id');
        });

        Schema::table('prealerts', function (Blueprint $table): void {
            $table->string('status', 30)
                ->default(PrealertStatus::Pendiente->value)
                ->change();
        });

        DB::table('prealerts')
            ->where('status', LogisticsStatus::Prealertado->value)
            ->update(['status' => PrealertStatus::Pendiente->value]);

        DB::table('prealerts')
            ->whereNotIn('status', PrealertStatus::values())
            ->update(['status' => PrealertStatus::Recibida->value]);

        Schema::table('prealerts', function (Blueprint $table): void {
            $table->dropIndex('prealerts_tracking_number_index');
            $table->dropColumn('wish_to_consolidate');
            $table->enum('status', PrealertStatus::values())
                ->default(PrealertStatus::Pendiente->value)
                ->change();
            $table->unique('tracking_number', 'prealerts_tracking_number_unique');
        });
    }
};
