<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tutor_applications', function (Blueprint $table) {
            if (! Schema::hasColumn('tutor_applications', 'expected_salary')) {
                $table->decimal('expected_salary', 12, 2)->nullable()->after('years_experience');
            }
            if (! Schema::hasColumn('tutor_applications', 'expected_salary_currency')) {
                $table->string('expected_salary_currency', 3)->nullable()->after('expected_salary');
            }
        });
    }

    public function down(): void
    {
        Schema::table('tutor_applications', function (Blueprint $table) {
            if (Schema::hasColumn('tutor_applications', 'expected_salary_currency')) {
                $table->dropColumn('expected_salary_currency');
            }
            if (Schema::hasColumn('tutor_applications', 'expected_salary')) {
                $table->dropColumn('expected_salary');
            }
        });
    }
};