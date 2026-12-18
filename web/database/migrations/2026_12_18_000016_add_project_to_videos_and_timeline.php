<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Videos now live inside a project (PE 1.2). Nullable only so the
        // column can be added to existing rows; the app always sets it.
        Schema::table('videos', function (Blueprint $table): void {
            $table->foreignId('project_id')->nullable()->after('user_id')->constrained()->nullOnDelete();
        });
        // Server-side timeline (main video track) so a finished cut can push
        // its clips in the background. Items: [{"type":"clip|video","id":N}].
        Schema::table('projects', function (Blueprint $table): void {
            $table->json('timeline')->nullable();
            $table->unsignedInteger('timeline_version')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('videos', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('project_id');
        });
        Schema::table('projects', function (Blueprint $table): void {
            $table->dropColumn(['timeline', 'timeline_version']);
        });
    }
};
