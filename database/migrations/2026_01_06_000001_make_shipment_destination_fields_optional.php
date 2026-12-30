<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shipments', function (Blueprint $table): void {
            $table->string('recipient_name', 150)->nullable()->change();
            $table->string('destination_address_co', 255)->nullable()->change();
            $table->string('destination_city_co', 120)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('shipments', function (Blueprint $table): void {
            $table->string('recipient_name', 150)->nullable(false)->default('')->change();
            $table->string('destination_address_co', 255)->nullable(false)->default('')->change();
            $table->string('destination_city_co', 120)->nullable(false)->default('')->change();
        });
    }
};
