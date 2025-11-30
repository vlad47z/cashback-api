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
        Schema::create('campaign_days', function (Blueprint $table) {
            $table->id();
            $table->date('date')->unique();
            $table->integer('total_rewards')->default(50);
            $table->integer('claimed_rewards')->default(0);
            $table->time('start_time')->default('09:00:00');
            $table->time('end_time')->default('20:00:00');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('campaign_days');
    }
};
