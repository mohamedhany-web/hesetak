<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('tutor_hiring_banlist')) {
            return;
        }

        Schema::create('tutor_hiring_banlist', function (Blueprint $table) {
            $table->id();
            $table->string('email')->nullable()->index();
            $table->string('phone', 40)->nullable()->index();
            $table->string('type', 16);
            $table->text('reason')->nullable();
            $table->timestamp('blocked_until')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('unblocked_at')->nullable();
            $table->foreignId('unblocked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('unblock_admin_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('unblock_hr_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['type', 'unblocked_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tutor_hiring_banlist');
    }
};