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
            $table->string('username')->nullable()->unique()->after('name');
            $table->string('phone', 30)->nullable()->after('email');
            $table->string('profile_image')->nullable()->after('password');
            $table->string('access_scope', 30)->default('organization')->after('profile_image');
            $table->boolean('is_active')->default(true)->after('access_scope');
            $table->timestamp('last_login_at')->nullable()->after('is_active');
            $table->softDeletes()->after('updated_at');

            $table->index('is_active');
            $table->index('access_scope');
        });

        $tableNames = config('permission.table_names');

        Schema::table($tableNames['roles'], function (Blueprint $table) {
            $table->string('description')->nullable()->after('name');
            $table->boolean('is_active')->default(true)->after('description');
            $table->boolean('is_system')->default(false)->after('is_active');
        });

        Schema::table($tableNames['permissions'], function (Blueprint $table) {
            $table->string('module', 60)->default('general')->after('name');
            $table->string('description')->nullable()->after('module');
            $table->index('module');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $tableNames = config('permission.table_names');

        Schema::table($tableNames['permissions'], function (Blueprint $table) {
            $table->dropIndex(['module']);
            $table->dropColumn(['module', 'description']);
        });

        Schema::table($tableNames['roles'], function (Blueprint $table) {
            $table->dropColumn(['description', 'is_active', 'is_system']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['is_active']);
            $table->dropIndex(['access_scope']);
            $table->dropSoftDeletes();
            $table->dropColumn([
                'username',
                'phone',
                'profile_image',
                'access_scope',
                'is_active',
                'last_login_at',
            ]);
        });
    }
};
