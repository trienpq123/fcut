<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clips', function (Blueprint $table): void {
            $table->string('export_status')->nullable()->after('edit_settings');
            $table->string('export_path')->nullable()->after('export_status');
            $table->text('export_error')->nullable()->after('export_path');
        });
    }

    public function down(): void
    {
        Schema::table('clips', function (Blueprint $table): void {
            $table->dropColumn(['export_status', 'export_path', 'export_error']);
        });
    }
};
