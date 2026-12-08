<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who ran a search: IP address and session of every search (guests and users),
 * and the country of the IP, filled nightly by searches:resolve-countries.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('query_logs', function (Blueprint $table): void {
            $table->string('ip_address', 45)->nullable();
            $table->string('session_id')->nullable();
            $table->foreignId('country_id')->nullable()->constrained('list_countries')->nullOnDelete();

            $table->index(['ip_address', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('query_logs', function (Blueprint $table): void {
            $table->dropIndex(['ip_address', 'created_at']);
            $table->dropConstrainedForeignId('country_id');
            $table->dropColumn(['ip_address', 'session_id']);
        });
    }
};
