<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('user_discounts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->foreignId('discount_id')->constrained('discounts')->onDelete('cascade');
            $table->integer('usage_count')->default(0);
            $table->integer('usage_limit')->nullable();
            $table->timestamp('assigned_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            
            // Use simple index instead of foreign key for users to avoid issues
            $table->index('user_id');
            $table->unique(['user_id', 'discount_id']);
            $table->index(['user_id', 'revoked_at']);
            $table->index(['discount_id', 'revoked_at']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('user_discounts');
    }
};