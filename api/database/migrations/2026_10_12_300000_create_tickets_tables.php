<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * تیکت پشتیبانی: مشتری در سایت باز می‌کند، کارمند در پنل یا در بات
 * تلگرام پاسخ می‌دهد.
 *
 * هر تیکت یک رشته پیام است. عکس ضمیمه روی دیسک **خصوصی** می‌ماند
 * (فیش پرداخت و عکس کالای خراب را نباید از `/files` عمومی سرو کرد).
 *
 * `unread_by_customer` و `unread_by_staff` دو پرچم ساده‌اند، نه جدول
 * خوانده‌شدن: تیکت یک مشتری و یک تیم است و بیش از این لازم نیست.
 */
return new class extends Migration
{
    private const PERMISSIONS = ['tickets.view', 'tickets.reply'];

    public function up(): void
    {
        Schema::create('tickets', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            // سفارشی که تیکت درباره آن است؛ اختیاری.
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();

            $table->string('subject', 150);
            // awaiting_staff | awaiting_customer | closed
            $table->string('status', 20)->default('awaiting_staff');

            $table->boolean('unread_by_staff')->default(true);
            $table->boolean('unread_by_customer')->default(false);

            $table->timestamp('last_message_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'last_message_at']);
            $table->index(['customer_id', 'last_message_at']);
        });

        Schema::create('ticket_messages', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            // customer | staff
            $table->string('author', 10);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();

            $table->text('body');
            $table->foreignId('media_id')->nullable()->constrained('media')->nullOnDelete();
            // site | telegram
            $table->string('via', 10)->default('site');

            $table->timestamps();

            $table->index(['ticket_id', 'id']);
        });

        DB::statement("ALTER TABLE tickets ADD CONSTRAINT tickets_status_check CHECK (status IN ('awaiting_staff', 'awaiting_customer', 'closed'))");
        DB::statement("ALTER TABLE ticket_messages ADD CONSTRAINT ticket_messages_author_check CHECK (author IN ('customer', 'staff'))");

        $this->grantPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_messages');
        Schema::dropIfExists('tickets');

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::query()->whereIn('name', self::PERMISSIONS)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * نصب موجود: نقش‌هایی که نظرات را مدیریت می‌کنند، تیکت را هم می‌گیرند.
     * روی دیتابیس بی‌نقش (نصب تازه، تست) کاری نمی‌کند؛ seeder می‌سازد.
     */
    private function grantPermissions(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        if (! Permission::query()->where('name', 'reviews.moderate')->exists()) {
            return;
        }

        foreach (self::PERMISSIONS as $name) {
            Permission::findOrCreate($name);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Role::query()
            ->whereHas('permissions', fn ($query) => $query->where('name', 'reviews.moderate'))
            ->each(fn (Role $role) => $role->givePermissionTo(self::PERMISSIONS));

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
