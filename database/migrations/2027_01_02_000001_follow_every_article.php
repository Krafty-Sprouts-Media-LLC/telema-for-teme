<?php

/**
 * Remembers the keyword an article was written for, when it goes live, and the title last sent, so
 * a keyword in Telema can list every article it has had.
 *
 * @package TelemaForTeme
 *
 * @since   1.6.0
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
            // The keyword another plugin said it was written for.
            $table->string('told', 512)->nullable();
            // UTC, as it is sent: 2027-01-12T09:00:00Z.
            $table->string('scheduled_for', 32)->nullable();
            $table->string('sent_scheduled_for', 32)->nullable();
            $table->string('sent_title', 512)->nullable();
        });
    }
};
