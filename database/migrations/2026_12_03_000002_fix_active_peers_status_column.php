<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('active_peers')) {
            Schema::table('active_peers', function (Blueprint $table) {
                $table->string('status', 20)->default('available')->change();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('active_peers')) {
            Schema::table('active_peers', function (Blueprint $table) {
                $table->enum('status', ['available', 'busy'])->default('available')->change();
            });
        }
    }
};
