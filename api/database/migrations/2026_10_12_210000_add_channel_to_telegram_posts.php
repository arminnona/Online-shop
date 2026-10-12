<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('telegram_posts', function (Blueprint $table): void {
            // همین جدول پست‌های بله را هم نگه می‌دارد.
            $table->string('channel', 16)->default('telegram')->after('id');
            $table->dropUnique(['postable_type', 'postable_id']);
            $table->unique(['channel', 'postable_type', 'postable_id']);
        });
    }

    public function down(): void
    {
        Schema::table('telegram_posts', function (Blueprint $table): void {
            $table->dropUnique(['channel', 'postable_type', 'postable_id']);
            $table->unique(['postable_type', 'postable_id']);
            $table->dropColumn('channel');
        });
    }
};
