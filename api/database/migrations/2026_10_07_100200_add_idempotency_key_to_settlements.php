<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * کلید یکتای درخواست تسویه — ثبت دوباره همان درخواست (دو بار کلیک،
 * تلاش مجدد شبکه) دومین تسویه نمی‌سازد. اختیاری است؛ ردیف بی‌کلید
 * مثل قبل ثبت می‌شود.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('settlements', function (Blueprint $table): void {
            $table->string('idempotency_key', 64)->nullable()->after('reason');

            $table->unique(['owner_id', 'idempotency_key']);
        });
    }

    public function down(): void
    {
        Schema::table('settlements', function (Blueprint $table): void {
            $table->dropUnique(['owner_id', 'idempotency_key']);
            $table->dropColumn('idempotency_key');
        });
    }
};
