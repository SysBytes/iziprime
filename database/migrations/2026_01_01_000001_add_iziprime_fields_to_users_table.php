<?php

declare(strict_types=1);

use App\Enums\UserRole;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->enum('role', UserRole::values())
                ->default(UserRole::Cliente->value)
                ->after('password');
            $table->string('locker_code', 20)
                ->nullable()
                ->unique('users_locker_code_unique')
                ->after('role');
            $table->string('phone', 30)
                ->nullable()
                ->after('locker_code');
            $table->string('address_co', 255)
                ->nullable()
                ->after('phone');
            $table->string('city_co', 120)
                ->nullable()
                ->after('address_co');
            $table->boolean('is_active')
                ->default(true)
                ->after('city_co');

            $table->index(['role', 'is_active'], 'users_role_is_active_index');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex('users_role_is_active_index');
            $table->dropUnique('users_locker_code_unique');
            $table->dropColumn([
                'role',
                'locker_code',
                'phone',
                'address_co',
                'city_co',
                'is_active',
            ]);
        });
    }
};
