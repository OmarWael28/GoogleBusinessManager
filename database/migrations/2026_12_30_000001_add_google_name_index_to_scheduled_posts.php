<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('scheduled_posts', fn (Blueprint $t) => $t->index('google_name'));
    }

    public function down(): void
    {
        Schema::table('scheduled_posts', fn (Blueprint $t) => $t->dropIndex(['google_name']));
    }
};
