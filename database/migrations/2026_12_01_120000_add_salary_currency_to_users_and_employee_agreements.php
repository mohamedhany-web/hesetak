<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('users') && ! Schema::hasColumn('users', 'salary_currency')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('salary_currency', 8)->nullable()->after('salary');
            });
        }

        if (Schema::hasTable('employee_agreements') && ! Schema::hasColumn('employee_agreements', 'salary_currency')) {
            Schema::table('employee_agreements', function (Blueprint $table) {
                $table->string('salary_currency', 8)->nullable()->after('salary');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('users') && Schema::hasColumn('users', 'salary_currency')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('salary_currency');
            });
        }

        if (Schema::hasTable('employee_agreements') && Schema::hasColumn('employee_agreements', 'salary_currency')) {
            Schema::table('employee_agreements', function (Blueprint $table) {
                $table->dropColumn('salary_currency');
            });
        }
    }
};