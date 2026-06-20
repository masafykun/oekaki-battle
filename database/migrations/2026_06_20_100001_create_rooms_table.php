<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rooms', function (Blueprint $table) {
            $table->id();
            $table->string('code', 6)->unique();
            $table->string('status')->default('waiting'); // waiting | playing | finished
            $table->unsignedBigInteger('host_player_id')->nullable();
            $table->unsignedBigInteger('current_drawer_id')->nullable();
            $table->string('current_word')->nullable();
            $table->unsignedInteger('round')->default(0);
            $table->unsignedInteger('total_rounds')->default(3);
            $table->unsignedInteger('turn_seq')->default(0);
            $table->timestamp('turn_ends_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rooms');
    }
};
