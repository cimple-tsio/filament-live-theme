<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('live_themes', function (Blueprint $table): void {
            $table->id();
            $table->string('panel')->unique();
            $table->json('theme');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('live_themes');
    }
};
