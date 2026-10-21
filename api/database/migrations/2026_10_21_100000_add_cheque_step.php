<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * گام انتخاب مدت چک: روزانه، ۱۰ روزه، ۱۵ روزه یا ماهانه.
 *
 * خالی یعنی گام تنظیمات (`cheque.default_step`).
 *
 * @see docs/CHEQUE_PLAN.md
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['products', 'packages'] as $table) {
            Schema::table($table, function (Blueprint $table): void {
                $table->unsignedSmallInteger('cheque_step')->nullable()->after('cheque_points');
            });
        }
    }

    public function down(): void
    {
        foreach (['products', 'packages'] as $table) {
            Schema::table($table, fn (Blueprint $table) => $table->dropColumn('cheque_step'));
        }
    }
};
