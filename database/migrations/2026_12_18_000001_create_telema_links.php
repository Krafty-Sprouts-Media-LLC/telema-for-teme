<?php

/**
 * The plugin's one table: each article it has seen, its keyword, and what was last sent.
 *
 * @package TelemaForTeme
 *
 * @since   1.0.0
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('telema_links', function (Blueprint $table): void {
            $table->string('item_id', 26)->primary();
            $table->string('title', 512);
            $table->string('task_id', 64)->nullable();
            $table->string('keyword_title', 512)->nullable();
            $table->string('keyword_status', 40)->nullable();
            // What Telema should know, and what it was last told.
            $table->string('state', 20)->nullable();
            $table->text('url')->nullable();
            $table->timestampTz('published_at')->nullable();
            $table->string('sent_state', 20)->nullable();
            $table->text('sent_url')->nullable();
            $table->timestampTz('sent_at')->nullable()->index();
            // The title already looked for, so it is tried again only when it changes.
            $table->string('tried_title', 512)->nullable();
            $table->boolean('waiting')->default(false)->index();
            $table->boolean('refused')->default(false)->index();
            $table->boolean('deleted')->default(false);
            $table->string('error', 300)->nullable();
            $table->jsonb('found')->nullable();
            $table->timestampTz('updated_at');
        });
    }
};
