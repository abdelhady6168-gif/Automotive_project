<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Marks which users are administrators.
 *
 * Administrators and (later) visitors share the users table; this one column
 * tells them apart. Every user is a normal user unless the column is set to
 * true, which only AdminUserSeeder does. The column is deliberately not in
 * User::$fillable, so no form can ever set it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_admin')->default(false)->after('password');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('is_admin');
        });
    }
};
