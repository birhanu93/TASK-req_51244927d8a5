<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->string('username', 64)->nullable()->unique()->after('name');
            $t->string('role', 16)->default('user')->after('username'); // admin|editor|author|user
            $t->boolean('is_active')->default(true)->after('role');
            $t->unsignedSmallInteger('failed_login_count')->default(0)->after('is_active');
            $t->timestamp('locked_until')->nullable()->after('failed_login_count');
            $t->timestamp('password_changed_at')->nullable()->after('locked_until');
            $t->text('totp_secret')->nullable()->after('password_changed_at'); // encrypted at rest
            $t->text('recovery_codes')->nullable()->after('totp_secret'); // encrypted JSON
            $t->timestamp('last_login_at')->nullable()->after('recovery_codes');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->dropColumn([
                'username','role','is_active','failed_login_count','locked_until',
                'password_changed_at','totp_secret','recovery_codes','last_login_at'
            ]);
        });
    }
};
