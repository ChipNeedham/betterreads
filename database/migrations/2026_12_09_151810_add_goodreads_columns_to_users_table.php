<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->text('goodreads_cookies')->nullable();
            $table->unsignedBigInteger('goodreads_user_id')->nullable();
            $table->string('goodreads_name')->nullable();
            $table->timestamp('goodreads_verified_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['goodreads_cookies', 'goodreads_user_id', 'goodreads_name', 'goodreads_verified_at']);
        });
    }
};
