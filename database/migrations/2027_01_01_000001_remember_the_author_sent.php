<?php

/**
 * Remembers the author last sent for an article, so it is sent once and again only when it changes.
 *
 * @package TelemaForTeme
 *
 * @since   1.5.0
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('telema_links', function (Blueprint $table): void {
            $table->string('sent_author', 200)->nullable();
            // Who writes the keyword in Telema, and the author's name while nobody there is them.
            $table->string('writers', 300)->nullable();
            $table->string('unmatched', 200)->nullable();
        });
    }
};
