<?php

/**
 * Remembers the address already looked for, and an article someone unlinked.
 *
 * @package TelemaForTeme
 *
 * @since   1.2.0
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
            // The address already looked for, as tried_title is for the title.
            $table->text('tried_url')->nullable();
            // Its link was taken away: a new address doesn't bring it back, only a new title.
            $table->boolean('kept_off')->default(false);
        });
    }
};
