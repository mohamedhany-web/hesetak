<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tutor_applications', function (Blueprint $table) {
            if (! Schema::hasColumn('tutor_applications', 'email_otp_hash')) {
                $table->string('email_otp_hash')->nullable();
            }
            if (! Schema::hasColumn('tutor_applications', 'email_otp_expires_at')) {
                $table->timestamp('email_otp_expires_at')->nullable();
            }
            if (! Schema::hasColumn('tutor_applications', 'phone_otp_hash')) {
                $table->string('phone_otp_hash')->nullable();
            }
            if (! Schema::hasColumn('tutor_applications', 'phone_otp_expires_at')) {
                $table->timestamp('phone_otp_expires_at')->nullable();
            }
            if (! Schema::hasColumn('tutor_applications', 'email_otp_verified_at')) {
                $table->timestamp('email_otp_verified_at')->nullable();
            }
            if (! Schema::hasColumn('tutor_applications', 'phone_otp_verified_at')) {
                $table->timestamp('phone_otp_verified_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('tutor_applications', function (Blueprint $table) {
            $cols = [
                'email_otp_hash',
                'email_otp_expires_at',
                'phone_otp_hash',
                'phone_otp_expires_at',
                'email_otp_verified_at',
                'phone_otp_verified_at',
            ];
            foreach ($cols as $col) {
                if (Schema::hasColumn('tutor_applications', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};