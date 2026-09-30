<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * لاگ تغییرات باید IP را هم نگه دارد.
 *
 * IP را ستون جدا می‌کنیم، نه داخل `properties`: صفحه لاگ تغییرات باید
 * بتواند روی آن فیلتر کند و jsonb برای این کار گران است.
 *
 * @see docs/SPEC.md بخش ۱۷
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection(config('activitylog.database_connection'))->table(
            config('activitylog.table_name'),
            function (Blueprint $table): void {
                $table->string('request_ip', 45)->nullable()->after('batch_uuid');
                $table->index('request_ip');
            }
        );
    }

    public function down(): void
    {
        Schema::connection(config('activitylog.database_connection'))->table(
            config('activitylog.table_name'),
            function (Blueprint $table): void {
                $table->dropIndex(['request_ip']);
                $table->dropColumn('request_ip');
            }
        );
    }
};
