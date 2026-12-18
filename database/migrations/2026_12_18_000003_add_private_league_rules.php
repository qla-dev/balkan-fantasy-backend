<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fantasy_leagues', function (Blueprint $table) {
            $table->string('mode', 16)->default('classic');
        });
        Schema::table('fantasy_members', function (Blueprint $table) {
            $table->unsignedBigInteger('joined_at')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('fantasy_members', function (Blueprint $table) {
            $table->dropColumn('joined_at');
        });
        Schema::table('fantasy_leagues', function (Blueprint $table) {
            $table->dropColumn('mode');
        });
    }
};
