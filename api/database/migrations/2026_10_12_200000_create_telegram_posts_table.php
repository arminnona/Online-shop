<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('telegram_posts', function (Blueprint $table): void {
            $table->id();
            $table->string('postable_type', 32);
            $table->unsignedBigInteger('postable_id');
            $table->unsignedBigInteger('message_id');
            // پست عکس‌دار با پست متنی ویرایش متفاوتی دارد.
            $table->boolean('has_photo')->default(false);
            // مسیر عکسی که پست با آن ساخته شد؛ عوض شود، پست از نو ساخته می‌شود.
            $table->string('image_path')->nullable();
            // اثر انگشت محتوای پست؛ تا چیزی عوض نشده، درخواستی به تلگرام نمی‌رود.
            $table->string('content_hash', 64);
            $table->timestamps();

            $table->unique(['postable_type', 'postable_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_posts');
    }
};
