<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('active_peers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('peer_id', 128)->unique();
            $table->enum('status', ['available', 'busy'])->default('available');
            $table->timestamps();

            $table->index(['status', 'updated_at']);
        });

        Schema::create('saved_peers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('friend_user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'friend_user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saved_peers');
        Schema::dropIfExists('active_peers');
    }
};
