<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('google_connections', fn (Blueprint $t) => $t->text('scopes')->nullable());

        Schema::create('analytics_properties', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('account_name');
            $t->string('account_title');
            $t->string('name');
            $t->string('title');
            $t->string('property_type')->nullable();
            $t->timestamp('removed_at')->nullable();
            $t->unique(['user_id', 'name']);
        });

        Schema::table('locations', fn (Blueprint $t) => $t->foreignId('analytics_property_id')
            ->nullable()->constrained('analytics_properties')->nullOnDelete());
    }

    public function down(): void
    {
        Schema::table('locations', fn (Blueprint $t) => $t->dropConstrainedForeignId('analytics_property_id'));
        Schema::dropIfExists('analytics_properties');
        Schema::table('google_connections', fn (Blueprint $t) => $t->dropColumn('scopes'));
    }
};
