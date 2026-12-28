<?php

/**
 * What the plugin's page says of the connection, and of the run that links existing articles.
 *
 * @package TelemaForTeme
 *
 * @since   1.3.0
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row, whose id is 1.
        Schema::create('telema_state', function (Blueprint $table): void {
            $table->unsignedSmallInteger('id')->primary();
            $table->string('project', 200)->nullable();
            // How the last request went: answered, away or refused.
            $table->string('went', 20)->nullable();
            $table->timestampTz('answered_at')->nullable();
            $table->boolean('running')->default(false);
            $table->unsignedInteger('run_seen')->nullable();
            $table->unsignedInteger('run_linked')->nullable();
            $table->unsignedInteger('run_total')->nullable();
            $table->string('run_problem', 300)->nullable();
            $table->timestampTz('run_at')->nullable();
        });
    }
};
