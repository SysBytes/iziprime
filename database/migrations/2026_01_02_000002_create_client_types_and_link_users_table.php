<?php

declare(strict_types=1);

use App\Enums\UserRole;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('client_types', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 30)->unique('client_types_code_unique');
            $table->string('name', 80);
            $table->string('description', 255)->nullable();
            $table->string('warehouse_name', 120);
            $table->string('street', 255);
            $table->string('suite_prefix', 80)->nullable();
            $table->string('city', 100);
            $table->string('state', 50);
            $table->string('zip_code', 20);
            $table->string('country', 80)->default('Estados Unidos');
            $table->string('phone', 40)->nullable();
            $table->string('receiving_hours', 150)->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['is_active', 'is_default'], 'client_types_active_default_index');
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->foreignId('client_type_id')
                ->nullable()
                ->after('role')
                ->constrained('client_types')
                ->nullOnDelete();

            $table->index('client_type_id', 'users_client_type_id_index');
        });

        $now = now();

        $defaultId = DB::table('client_types')->insertGetId([
            'code' => 'estandar',
            'name' => 'Estándar',
            'description' => 'Casillero estándar para compras personales en EE. UU.',
            'warehouse_name' => (string) config('iziprime.us_locker.warehouse_name', 'IZIPrime Logistics Miami'),
            'street' => (string) config('iziprime.us_locker.street', '8450 NW 70th St'),
            'suite_prefix' => (string) config('iziprime.us_locker.suite_prefix', 'Suite 102'),
            'city' => (string) config('iziprime.us_locker.city', 'Miami'),
            'state' => (string) config('iziprime.us_locker.state', 'FL'),
            'zip_code' => (string) config('iziprime.us_locker.zip_code', '33166'),
            'country' => (string) config('iziprime.us_locker.country', 'Estados Unidos'),
            'phone' => (string) config('iziprime.us_locker.phone', '+1 (305) 555-0199'),
            'receiving_hours' => (string) config('iziprime.us_locker.receiving_hours', 'Lunes a Viernes · 9:00 AM – 5:30 PM EST'),
            'is_default' => true,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('client_types')->insert([
            'code' => 'corporativo',
            'name' => 'Corporativo / VIP',
            'description' => 'Bodega prioritaria para clientes corporativos, carga comercial y envíos VIP.',
            'warehouse_name' => 'IZIPrime Cargo Hub Doral',
            'street' => '7925 NW 12th St',
            'suite_prefix' => 'Bodega VIP 204',
            'city' => 'Doral',
            'state' => 'FL',
            'zip_code' => '33126',
            'country' => 'Estados Unidos',
            'phone' => '+1 (305) 555-0240',
            'receiving_hours' => 'Lunes a Sábado · 8:00 AM – 6:00 PM EST',
            'is_default' => false,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('users')
            ->where('role', UserRole::Cliente->value)
            ->whereNull('client_type_id')
            ->update(['client_type_id' => $defaultId]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex('users_client_type_id_index');
            $table->dropConstrainedForeignId('client_type_id');
        });

        Schema::dropIfExists('client_types');
    }
};
