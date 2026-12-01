<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tutor_applications', function (Blueprint $table) {
            foreach ([
                'utm_source',
                'utm_medium',
                'utm_campaign',
                'utm_term',
                'utm_content',
            ] as $col) {
                if (! Schema::hasColumn('tutor_applications', $col)) {
                    $table->string($col, 120)->nullable();
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('tutor_applications', function (Blueprint $table) {
            foreach ([
                'utm_source',
                'utm_medium',
                'utm_campaign',
                'utm_term',
                'utm_content',
            ] as $col) {
                if (Schema::hasColumn('tutor_applications', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};