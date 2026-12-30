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
        Schema::create('warehouses', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 20)->unique('warehouses_code_unique');
            $table->string('name', 120);
            $table->string('street', 255);
            $table->string('suite_prefix', 80)->nullable();
            $table->string('city', 100);
            $table->string('state', 50);
            $table->string('zip_code', 20);
            $table->string('country', 80)->default('Estados Unidos');
            $table->string('phone', 40)->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['is_active', 'is_default'], 'warehouses_active_default_index');
        });

        Schema::table('packages', function (Blueprint $table): void {
            $table->foreignId('warehouse_id')
                ->nullable()
                ->after('warehouse_code')
                ->constrained('warehouses')
                ->nullOnDelete();

            $table->index(['warehouse_id', 'status'], 'packages_warehouse_status_index');
        });

        $now = now();

        $miamiId = DB::table('warehouses')->insertGetId([
            'code' => 'MIA-01',
            'name' => (string) config('iziprime.us_locker.warehouse_name', 'IZIPrime Logistics Miami'),
            'street' => (string) config('iziprime.us_locker.street', '8450 NW 70th St'),
            'suite_prefix' => (string) config('iziprime.us_locker.suite_prefix', 'Suite 102'),
            'city' => (string) config('iziprime.us_locker.city', 'Miami'),
            'state' => (string) config('iziprime.us_locker.state', 'FL'),
            'zip_code' => (string) config('iziprime.us_locker.zip_code', '33166'),
            'country' => (string) config('iziprime.us_locker.country', 'Estados Unidos'),
            'phone' => (string) config('iziprime.us_locker.phone', '+1 (305) 555-0199'),
            'is_default' => true,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('warehouses')->insert([
            'code' => 'DOR-02',
            'name' => 'IZIPrime Cargo Hub Doral',
            'street' => '7925 NW 12th St',
            'suite_prefix' => 'Bodega VIP 204',
            'city' => 'Doral',
            'state' => 'FL',
            'zip_code' => '33126',
            'country' => 'Estados Unidos',
            'phone' => '+1 (305) 555-0240',
            'is_default' => false,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('packages')
            ->whereNull('warehouse_id')
            ->update(['warehouse_id' => $miamiId]);
    }

    public function down(): void
    {
        Schema::table('packages', function (Blueprint $table): void {
            $table->dropIndex('packages_warehouse_status_index');
            $table->dropConstrainedForeignId('warehouse_id');
        });

        Schema::dropIfExists('warehouses');
    }
};
