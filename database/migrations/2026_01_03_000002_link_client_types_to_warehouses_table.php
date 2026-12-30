<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('warehouses', function (Blueprint $table): void {
            $table->string('receiving_hours', 150)
                ->nullable()
                ->after('phone');
        });

        DB::table('warehouses')
            ->where('code', 'MIA-01')
            ->update([
                'receiving_hours' => (string) config(
                    'iziprime.us_locker.receiving_hours',
                    'Lunes a Viernes · 9:00 AM – 5:30 PM EST',
                ),
            ]);

        DB::table('warehouses')
            ->where('code', 'DOR-02')
            ->update([
                'receiving_hours' => 'Lunes a Sábado · 8:00 AM – 6:00 PM EST',
            ]);

        Schema::table('client_types', function (Blueprint $table): void {
            $table->foreignId('warehouse_id')
                ->nullable()
                ->after('description')
                ->constrained('warehouses')
                ->nullOnDelete();

            $table->string('warehouse_name', 120)->nullable()->change();
            $table->string('street', 255)->nullable()->change();
            $table->string('city', 100)->nullable()->change();
            $table->string('state', 50)->nullable()->change();
            $table->string('zip_code', 20)->nullable()->change();

            $table->index('warehouse_id', 'client_types_warehouse_id_index');
        });

        $miamiId = DB::table('warehouses')->where('code', 'MIA-01')->value('id');
        $doralId = DB::table('warehouses')->where('code', 'DOR-02')->value('id');

        if ($miamiId !== null) {
            DB::table('client_types')
                ->where('code', 'estandar')
                ->whereNull('warehouse_id')
                ->update(['warehouse_id' => $miamiId]);
        }

        if ($doralId !== null) {
            DB::table('client_types')
                ->where('code', 'corporativo')
                ->whereNull('warehouse_id')
                ->update(['warehouse_id' => $doralId]);
        }

        $fallbackId = $miamiId ?? $doralId;
        if ($fallbackId !== null) {
            DB::table('client_types')
                ->whereNull('warehouse_id')
                ->update(['warehouse_id' => $fallbackId]);
        }
    }

    public function down(): void
    {
        Schema::table('client_types', function (Blueprint $table): void {
            $table->dropIndex('client_types_warehouse_id_index');
            $table->dropConstrainedForeignId('warehouse_id');
        });

        Schema::table('warehouses', function (Blueprint $table): void {
            $table->dropColumn('receiving_hours');
        });
    }
};
