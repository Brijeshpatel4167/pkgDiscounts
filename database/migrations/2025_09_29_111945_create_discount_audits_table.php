<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('discount_audits', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->foreignId('discount_id')->constrained('discounts')->onDelete('cascade');
            $table->decimal('original_amount', 10, 2);
            $table->decimal('discount_amount', 10, 2);
            $table->decimal('final_amount', 10, 2);
            $table->string('transaction_id')->nullable();
            $table->json('applied_discounts')->nullable();
            $table->timestamp('applied_at');
            $table->timestamps();
            
            // Use simple index instead of foreign key for users to avoid issues
            $table->index('user_id');
            $table->index('transaction_id');
            $table->index(['user_id', 'applied_at']);
            $table->index(['discount_id', 'applied_at']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('discount_audits');
    }
};