<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fantasy_device_logins', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->char('token_hash', 64)->primary();
            // Login precedes team setup, so the manager may not exist yet.
            $table->char('account', 64)->index();
            $table->string('provider', 12);
            $table->unsignedBigInteger('expires_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fantasy_device_logins');
    }
};
