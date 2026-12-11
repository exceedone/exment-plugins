<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The webhook of a channel, as its page shows it (Channels::noteWebhook): when a request of LINE
 * was last taken, and the last one refused, why (a short reason such as signature_mismatch) and
 * when. Never anything of the request.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('lin_channel_secrets')) {
            return;
        }
        $add = array_values(array_filter(['webhook_ok_at', 'webhook_error', 'webhook_error_at'], function ($c) {
            return !Schema::hasColumn('lin_channel_secrets', $c);
        }));
        if (count($add) === 0) {
            return;
        }
        Schema::table('lin_channel_secrets', function (Blueprint $table) use ($add) {
            if (in_array('webhook_ok_at', $add, true)) {
                $table->dateTime('webhook_ok_at')->nullable();
            }
            if (in_array('webhook_error', $add, true)) {
                $table->string('webhook_error', 32)->nullable();
            }
            if (in_array('webhook_error_at', $add, true)) {
                $table->dateTime('webhook_error_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('lin_channel_secrets')) {
            return;
        }
        foreach (['webhook_ok_at', 'webhook_error', 'webhook_error_at'] as $c) {
            if (Schema::hasColumn('lin_channel_secrets', $c)) {
                Schema::table('lin_channel_secrets', function (Blueprint $table) use ($c) {
                    $table->dropColumn($c);
                });
            }
        }
    }
};
