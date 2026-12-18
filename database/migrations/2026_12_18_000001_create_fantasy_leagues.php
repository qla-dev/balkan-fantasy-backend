<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fantasy_managers', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->string('account', 64)->unique();
            $table->string('team', 80);
            $table->string('country', 16)->nullable();
        });
        Schema::create('fantasy_entries', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('manager_id')->constrained('fantasy_managers')->cascadeOnDelete();
            $table->unsignedBigInteger('submitted_at');
            $table->json('squad');
            $table->index(['manager_id', 'submitted_at']);
        });
        Schema::create('fantasy_leagues', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->string('name', 40);
            $table->string('code', 6)->unique();
            $table->foreignId('owner_id')->constrained('fantasy_managers')->cascadeOnDelete();
        });
        Schema::create('fantasy_members', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->foreignId('league_id')->constrained('fantasy_leagues')->cascadeOnDelete();
            $table->foreignId('manager_id')->constrained('fantasy_managers')->cascadeOnDelete();
            $table->primary(['league_id', 'manager_id']);
            $table->index('manager_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fantasy_members');
        Schema::dropIfExists('fantasy_leagues');
        Schema::dropIfExists('fantasy_entries');
        Schema::dropIfExists('fantasy_managers');
    }
};
