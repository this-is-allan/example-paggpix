<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('pix_transactions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('payment_id');
            $table->string('pix_id')->unique();
            $table->text('pix_code')->nullable();
            $table->text('qr_code_image')->nullable();
            $table->decimal('receivable_value', 10, 2)->nullable();
            $table->decimal('paggpix_fee_percentage', 5, 2)->nullable();
            $table->decimal('paggpix_fee_value', 10, 2)->nullable();
            $table->timestamps();

            $table->foreign('payment_id')->references('id')->on('payments')->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pix_transactions');
    }
};
