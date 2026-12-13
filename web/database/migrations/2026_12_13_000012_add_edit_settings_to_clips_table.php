<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clips', function (Blueprint $table): void {
            $table->json('edit_settings')->nullable()->after('review_required');
        });
    }

    public function down(): void
    {
        Schema::table('clips', function (Blueprint $table): void {
            $table->dropColumn('edit_settings');
        });
    }
};
