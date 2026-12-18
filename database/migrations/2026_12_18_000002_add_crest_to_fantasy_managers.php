<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fantasy_managers', function (Blueprint $table) {
            $table->json('crest')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('fantasy_managers', function (Blueprint $table) {
            $table->dropColumn('crest');
        });
    }
};
