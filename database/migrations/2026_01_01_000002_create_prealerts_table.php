<?php

declare(strict_types=1);

use App\Enums\PrealertStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prealerts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->string('tracking_number', 100)
                ->unique('prealerts_tracking_number_unique');
            $table->string('carrier', 80)->nullable();
            $table->string('store_name', 120)->nullable();
            $table->decimal('declared_value_usd', 12, 2);
            $table->text('item_description');
            $table->unsignedInteger('quantity')->default(1);
            $table->string('invoice_path', 255)->nullable();
            $table->text('notes')->nullable();
            $table->enum('status', PrealertStatus::values())
                ->default(PrealertStatus::Pendiente->value);
            $table->date('expected_arrival_at')->nullable();
            $table->timestamp('matched_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['user_id', 'status'], 'prealerts_user_status_index');
            $table->index('status', 'prealerts_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prealerts');
    }
};
