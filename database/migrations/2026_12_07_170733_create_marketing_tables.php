<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('banners', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('placement');
            $table->string('title', 80);
            $table->string('subtitle', 160)->nullable();
            $table->string('eyebrow', 40)->nullable();
            $table->string('image_desktop', 500);
            $table->string('image_mobile', 500);
            $table->string('image_alt', 140);
            $table->string('link', 300);
            $table->string('button_label', 30)->nullable();
            $table->string('text_tone')->default('light');
            $table->string('align')->default('left');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->string('status')->default('active');
            $table->timestamps();
        });

        Schema::create('campaigns', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name', 80);
            $table->string('mode')->default('image');
            $table->string('format')->default('modal');
            $table->string('status')->default('draft');
            $table->unsignedTinyInteger('priority')->default(0);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->json('audiences')->nullable();
            $table->json('rules')->nullable();
            $table->json('link')->nullable();
            $table->json('image')->nullable();
            $table->json('content')->nullable();
            $table->timestamps();
        });

        Schema::create('campaign_stats', function (Blueprint $table): void {
            $table->uuid('campaign_id')->index();
            $table->string('device');
            $table->unsignedInteger('views')->default(0);
            $table->unsignedInteger('clicks')->default(0);
            $table->unsignedInteger('closes')->default(0);
            $table->timestamp('updated_at')->nullable();
            $table->primary(['campaign_id', 'device']);
        });

        Schema::create('newsletter_subscribers', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('email', 160)->unique();
            $table->timestamp('consent_at');
            $table->string('source', 40)->default('home');
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('expenses', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('description', 120);
            $table->string('category', 60);
            $table->unsignedInteger('amount_cents');
            $table->date('date');
            $table->uuid('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('gift_rules', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name', 60);
            $table->string('gift', 80);
            $table->unsignedSmallInteger('min_orders')->default(1);
            $table->unsignedInteger('min_purchase_cents')->default(0);
            $table->string('message_subject', 90);
            $table->text('message_body');
            $table->string('status')->default('active');
            $table->timestamp('last_dispatch_at')->nullable();
            $table->unsignedInteger('last_dispatch_count')->nullable();
            $table->timestamps();
        });

        Schema::create('gift_rule_notified', function (Blueprint $table): void {
            $table->uuid('gift_rule_id');
            $table->uuid('customer_id');
            $table->timestamp('notified_at')->useCurrent();
            $table->primary(['gift_rule_id', 'customer_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gift_rule_notified');
        Schema::dropIfExists('gift_rules');
        Schema::dropIfExists('expenses');
        Schema::dropIfExists('newsletter_subscribers');
        Schema::dropIfExists('campaign_stats');
        Schema::dropIfExists('campaigns');
        Schema::dropIfExists('banners');
    }
};
