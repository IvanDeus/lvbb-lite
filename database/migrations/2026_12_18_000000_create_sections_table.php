<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sections', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->unsignedInteger('position')->default(0)->index();
        });

        Schema::table('posts', function (Blueprint $table) {
            $table->foreignId('section_id')
                ->nullable()
                ->after('author_id')
                ->index()
                ->constrained('sections')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('section_id');
        });

        Schema::dropIfExists('sections');
    }
};
