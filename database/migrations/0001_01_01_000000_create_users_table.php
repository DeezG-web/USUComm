<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void{Schema::create('users',function(Blueprint $t){$t->id();$t->string('name');$t->string('email')->unique();$t->string('nim',30)->unique();$t->string('faculty')->nullable();$t->string('study_program')->nullable();$t->unsignedSmallInteger('entry_year')->nullable();$t->string('avatar')->nullable();$t->string('bio',500)->nullable();$t->string('password');$t->timestamp('email_verified_at')->nullable();$t->rememberToken();$t->timestamps();});}
 public function down():void{Schema::dropIfExists('users');}
};
