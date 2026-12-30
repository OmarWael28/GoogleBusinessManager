<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // A location Google stops returning is marked, not deleted, so its post history survives.
        Schema::table('locations', fn (Blueprint $t) => $t->timestamp('removed_at')->nullable());
        Schema::table('scheduled_posts', fn (Blueprint $t) => $t->unsignedTinyInteger('attempts')->default(0));
    }

    public function down(): void
    {
        Schema::table('locations', fn (Blueprint $t) => $t->dropColumn('removed_at'));
        Schema::table('scheduled_posts', fn (Blueprint $t) => $t->dropColumn('attempts'));
    }
};
