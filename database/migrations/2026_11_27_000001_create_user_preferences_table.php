<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('user_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->boolean('show_name_in_match')->default(true);
            $table->boolean('show_nim_in_match')->default(false);
            $table->boolean('allow_friend_requests')->default(true);
            $table->boolean('message_notifications')->default(true);
            $table->timestamps();
        });
    }
    public function down(): void{Schema::dropIfExists('user_preferences');}
};
