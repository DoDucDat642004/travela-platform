<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('momo_payments', function (Blueprint $table) {
            $table->string('order_id', 64)->primary();
            $table->string('request_id', 64)->unique();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('tour_id');
            $table->unsignedInteger('adults');
            $table->unsignedInteger('children');
            $table->unsignedBigInteger('amount');
            $table->string('transaction_id', 100)->nullable()->unique();
            $table->unsignedBigInteger('booking_id')->nullable()->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('momo_payments');
    }
};
