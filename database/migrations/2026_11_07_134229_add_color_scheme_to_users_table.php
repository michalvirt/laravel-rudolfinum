<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations: the color scheme (light, dark or system) the user gets after every login.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('color_scheme')->default('light')->after('phone');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('color_scheme');
        });
    }
};
