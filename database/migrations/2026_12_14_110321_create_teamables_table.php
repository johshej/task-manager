<?php

use App\Actions\Teams\AssignExistingItemsToTeams;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teamables', function (Blueprint $table) {
            $table->foreignUuid('team_id')->constrained()->cascadeOnDelete();
            $table->uuidMorphs('teamable');
            $table->unique(['team_id', 'teamable_id', 'teamable_type']);
        });

        (new AssignExistingItemsToTeams)();
    }

    public function down(): void
    {
        Schema::dropIfExists('teamables');
    }
};
