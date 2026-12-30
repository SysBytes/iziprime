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
        DB::statement(
            "ALTER TABLE `users` MODIFY COLUMN `role` ENUM('developer', 'admin', 'bodega', 'cliente') NOT NULL DEFAULT 'cliente'"
        );

        DB::statement(
            "ALTER TABLE `users` ADD COLUMN `developer_singleton` TINYINT GENERATED ALWAYS AS (CASE WHEN `role` = 'developer' THEN 1 ELSE NULL END) STORED AFTER `role`"
        );

        Schema::table('users', function (Blueprint $table): void {
            $table->unique('developer_singleton', 'users_single_developer_unique');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique('users_single_developer_unique');
            $table->dropColumn('developer_singleton');
        });

        DB::statement(
            "ALTER TABLE `users` MODIFY COLUMN `role` ENUM('admin', 'bodega', 'cliente') NOT NULL DEFAULT 'cliente'"
        );
    }
};
