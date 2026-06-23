<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pix_transactions', function (Blueprint $table) {
            $table->id();
            $table->uuid('trip_id');
            $table->string('txid', 35)->unique();
            $table->text('emv');
            $table->enum('status', ['pending', 'paid', 'expired', 'cancelled'])
                  ->default('pending');
            $table->decimal('amount', 10, 2)->default(0);
            $table->dateTime('paid_at')->nullable();
            $table->timestamps();

            $table->index('trip_id');
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pix_transactions');
    }
};
