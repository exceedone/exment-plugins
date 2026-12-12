<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The tables of Exment Plugin SNS that machines use (the tables people edit are Exment's own
 * custom tables, made by the setup). "provider" is the SNS of the row (line today; meta, x and
 * google later): it is copied from the account, so that a list of one SNS needs no join.
 *
 * - sns_account_secrets: per account, the ID of the app at the SNS (LINE: the channel ID), its
 *   secret and a long-lived token, encrypted (Exment's Secrets: the keys of the encrypted columns
 *   when the site has them, else APP_KEY); and what its page shows of the webhook (the last
 *   request taken, the last refused: a short reason and the time, never the request)
 * - sns_webhook_events:  each event once (event_id is unique), handled after the answer
 * - sns_messages:        what was sent and received, and the sends waiting for a retry
 * - sns_enrollments:     a friend in a scenario (friend, scenario, round unique)
 * - sns_deliveries:      a step for a friend (friend, step, round unique: sent once)
 * - sns_postbacks:       what a button's short code does
 * - sns_daily_stats:     the numbers of a day, for the dashboard
 * - sns_quota:           the month's messages: the SNS's numbers and the plugin's count
 *
 * Exment itself has line_flex_template and line_send_log (its own LINE notices): no table here
 * starts with line_.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('sns_account_secrets')) {
            Schema::create('sns_account_secrets', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('account_id')->unique();
                $table->string('provider', 16)->default('line');
                // the ID of the app at the SNS (LINE: the channel ID); not a secret
                $table->string('client_id', 64)->nullable();
                $table->text('secret_enc')->nullable();
                $table->text('token_enc')->nullable();
                // stateless (LINE, recommended: a token of 15 minutes from the ID and secret) | long
                $table->string('token_mode', 16)->default('stateless');
                $table->dateTime('webhook_ok_at')->nullable();
                $table->string('webhook_error', 32)->nullable();
                $table->dateTime('webhook_error_at')->nullable();
                $table->unsignedBigInteger('updated_user_id')->nullable();
                $table->timestamps();
            });
        }
        if (!Schema::hasTable('sns_webhook_events')) {
            Schema::create('sns_webhook_events', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('event_id', 64)->unique();
                $table->string('provider', 16)->default('line');
                $table->unsignedBigInteger('account_id')->index();
                $table->string('type', 32);
                $table->unsignedBigInteger('event_ts')->default(0);
                $table->boolean('redelivery')->default(false);
                // pending | processing | done | failed
                $table->string('state', 16)->default('pending');
                $table->unsignedInteger('attempts')->default(0);
                $table->string('claim_token', 40)->nullable()->index();
                $table->dateTime('claimed_at')->nullable();
                $table->string('error', 300)->nullable();
                // the event as the SNS sent it; emptied after 30 days
                $table->mediumText('body')->nullable();
                $table->dateTime('created_at');
                $table->dateTime('done_at')->nullable();
                $table->index(['state', 'created_at']);
            });
        }
        if (!Schema::hasTable('sns_messages')) {
            Schema::create('sns_messages', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('provider', 16)->default('line');
                $table->unsignedBigInteger('account_id')->index();
                $table->unsignedBigInteger('friend_id')->nullable()->index();
                // in | out
                $table->string('direction', 3);
                // push | multicast | broadcast | reply | message (received)
                $table->string('kind', 16);
                // step | broadcast | manual | test | greeting | reply | webhook
                $table->string('source', 16);
                $table->unsignedBigInteger('source_id')->nullable();
                $table->string('summary', 200)->nullable();
                // what a retry sends again; emptied after the days of the settings
                $table->mediumText('payload')->nullable();
                $table->unsignedInteger('recipients')->default(0);
                // queued | retry | sending | sent | failed | canceled | received
                $table->string('state', 16);
                $table->unsignedInteger('attempts')->default(0);
                $table->dateTime('next_at')->nullable();
                $table->string('claim_token', 40)->nullable()->index();
                $table->dateTime('claimed_at')->nullable();
                $table->unsignedSmallInteger('http_status')->nullable();
                $table->string('error', 300)->nullable();
                $table->string('retry_key', 36)->nullable();
                $table->string('request_id', 64)->nullable();
                // the SNS had taken it before (LINE: 409, a retry of a request whose answer was lost)
                $table->boolean('accepted_before')->default(false);
                $table->dateTime('created_at');
                $table->dateTime('sent_at')->nullable();
                $table->index(['state', 'next_at']);
                $table->index(['source', 'source_id']);
            });
        }
        if (!Schema::hasTable('sns_enrollments')) {
            Schema::create('sns_enrollments', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('friend_id');
                $table->unsignedBigInteger('scenario_id')->index();
                $table->unsignedBigInteger('account_id');
                $table->unsignedInteger('round')->default(1);
                // active | done | stopped
                $table->string('state', 16)->default('active');
                $table->unsignedInteger('step_order')->default(0);
                $table->dateTime('started_at');
                $table->dateTime('updated_at')->nullable();
                $table->unique(['friend_id', 'scenario_id', 'round'], 'sns_enrollments_once');
            });
        }
        if (!Schema::hasTable('sns_deliveries')) {
            Schema::create('sns_deliveries', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('friend_id');
                $table->unsignedBigInteger('enrollment_id')->index();
                $table->unsignedBigInteger('step_id')->index();
                $table->unsignedInteger('round')->default(1);
                $table->string('provider', 16)->default('line');
                $table->unsignedBigInteger('account_id');
                $table->dateTime('send_at');
                // scheduled | sending | waiting (a retry of the send) | sent | skipped | failed | canceled
                $table->string('state', 16)->default('scheduled');
                $table->unsignedInteger('attempts')->default(0);
                $table->string('retry_key', 36);
                $table->unsignedBigInteger('message_id')->nullable();
                $table->string('claim_token', 40)->nullable()->index();
                $table->dateTime('claimed_at')->nullable();
                $table->dateTime('sent_at')->nullable();
                $table->string('error', 300)->nullable();
                $table->unique(['friend_id', 'step_id', 'round'], 'sns_deliveries_once');
                $table->index(['state', 'send_at']);
            });
        }
        if (!Schema::hasTable('sns_postbacks')) {
            Schema::create('sns_postbacks', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->char('code', 20)->unique();
                $table->unsignedBigInteger('account_id')->index();
                $table->unsignedBigInteger('template_id')->nullable();
                // tag_add | tag_remove | scenario | optout
                $table->string('action', 16);
                $table->string('value', 64)->nullable();
                $table->string('label', 40)->nullable();
                $table->unsignedBigInteger('count')->default(0);
                $table->timestamps();
            });
        }
        if (!Schema::hasTable('sns_daily_stats')) {
            Schema::create('sns_daily_stats', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->date('date');
                $table->string('provider', 16)->default('line');
                $table->unsignedBigInteger('account_id');
                $table->unsignedInteger('friends')->nullable();
                $table->unsignedInteger('follows')->default(0);
                $table->unsignedInteger('unblocks')->default(0);
                $table->unsignedInteger('blocks')->default(0);
                $table->unsignedInteger('sent')->default(0);
                $table->unsignedInteger('failed')->default(0);
                $table->unsignedInteger('messages_in')->default(0);
                $table->unsignedInteger('postbacks')->default(0);
                $table->unique(['account_id', 'date']);
            });
        }
        if (!Schema::hasTable('sns_quota')) {
            Schema::create('sns_quota', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('provider', 16)->default('line');
                $table->unsignedBigInteger('account_id');
                $table->char('month', 7);
                // none | limited
                $table->string('limit_type', 16)->default('none');
                $table->unsignedInteger('limit_value')->default(0);
                // the SNS's count of the month (LINE: consumption), and what the plugin sent since
                $table->unsignedInteger('used_provider')->default(0);
                $table->unsignedInteger('used_local')->default(0);
                $table->dateTime('checked_at')->nullable();
                $table->unique(['account_id', 'month']);
            });
        }
    }

    public function down(): void
    {
        foreach (['sns_quota', 'sns_daily_stats', 'sns_postbacks', 'sns_deliveries', 'sns_enrollments', 'sns_messages', 'sns_webhook_events', 'sns_account_secrets'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
