<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('emails', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('to', 160)->index();
            $table->string('subject', 200);
            $table->text('body')->nullable();
            $table->text('html')->nullable();
            $table->string('action_url', 500)->nullable();
            $table->string('action_label', 60)->nullable();
            $table->string('template', 60)->index();
            $table->string('related_id', 36)->nullable()->index();
            $table->boolean('read')->default(false);
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('admin_notifications', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('kind');
            $table->string('title', 120);
            $table->string('message', 300);
            $table->string('link', 300)->nullable();
            $table->string('dedupe_key', 120)->unique();
            $table->boolean('read')->default(false);
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('institutional_pages', function (Blueprint $table): void {
            $table->string('slug', 80)->primary();
            $table->string('title', 80);
            $table->text('body');
            $table->string('seo_title', 70)->nullable();
            $table->string('seo_description', 160)->nullable();
            $table->string('seo_og_image', 255)->nullable();
            $table->string('status')->default('published');
            $table->timestamp('published_at')->nullable();
            $table->string('draft_title', 80)->nullable();
            $table->text('draft_body')->nullable();
            $table->timestamp('draft_updated_at')->nullable();
            $table->timestamp('updated_at')->nullable();
        });

        Schema::create('media', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('path', 500);
            $table->string('mime_type', 60);
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->unsignedInteger('size_bytes');
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media');
        Schema::dropIfExists('institutional_pages');
        Schema::dropIfExists('admin_notifications');
        Schema::dropIfExists('emails');
    }
};
