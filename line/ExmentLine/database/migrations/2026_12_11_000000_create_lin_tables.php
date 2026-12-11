<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The tables of Exment Plugin LINE that machines use (the tables people edit are Exment's own
 * custom tables, made by the setup):
 *
 * - lin_channel_secrets: the channel ID, the channel secret and a long-lived token, encrypted
 *   (Exment's Secrets: the keys of the encrypted columns when the site has them, else APP_KEY)
 * - lin_webhook_events:  each event once (webhookEventId is unique), handled after the answer
 * - lin_messages:        what was sent and received, and the sends waiting for a retry
 * - lin_enrollments:     a friend in a scenario (friend, scenario, round unique)
 * - lin_deliveries:      a step for a friend (friend, step, round unique: sent once)
 * - lin_postbacks:       what a button's short code does
 * - lin_daily_stats:     the numbers of a day, for the dashboard
 * - lin_quota:           the month's messages, LINE's numbers and the plugin's count
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('lin_channel_secrets')) {
            Schema::create('lin_channel_secrets', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('channel_id')->unique();
                $table->string('line_channel_id', 32)->nullable();
                $table->text('secret_enc')->nullable();
                $table->text('token_enc')->nullable();
                // stateless (recommended: a token of 15 minutes from the ID and secret) | long
                $table->string('token_mode', 16)->default('stateless');
                $table->unsignedBigInteger('updated_user_id')->nullable();
                $table->timestamps();
            });
        }
        if (!Schema::hasTable('lin_webhook_events')) {
            Schema::create('lin_webhook_events', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('event_id', 64)->unique();
                $table->unsignedBigInteger('channel_id')->index();
                $table->string('type', 32);
                $table->unsignedBigInteger('event_ts')->default(0);
                $table->boolean('redelivery')->default(false);
                // pending | processing | done | failed
                $table->string('state', 16)->default('pending');
                $table->unsignedInteger('attempts')->default(0);
                $table->string('claim_token', 40)->nullable()->index();
                $table->dateTime('claimed_at')->nullable();
                $table->string('error', 300)->nullable();
                // the event as LINE sent it; emptied after 30 days
                $table->mediumText('body')->nullable();
                $table->dateTime('created_at');
                $table->dateTime('done_at')->nullable();
                $table->index(['state', 'created_at']);
            });
        }
        if (!Schema::hasTable('lin_messages')) {
            Schema::create('lin_messages', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('channel_id')->index();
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
                // 409: LINE had taken it before (a retry of a request whose answer was lost)
                $table->boolean('accepted_before')->default(false);
                $table->dateTime('created_at');
                $table->dateTime('sent_at')->nullable();
                $table->index(['state', 'next_at']);
                $table->index(['source', 'source_id']);
            });
        }
        if (!Schema::hasTable('lin_enrollments')) {
            Schema::create('lin_enrollments', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('friend_id');
                $table->unsignedBigInteger('scenario_id')->index();
                $table->unsignedBigInteger('channel_id');
                $table->unsignedInteger('round')->default(1);
                // active | done | stopped
                $table->string('state', 16)->default('active');
                $table->unsignedInteger('step_order')->default(0);
                $table->dateTime('started_at');
                $table->dateTime('updated_at')->nullable();
                $table->unique(['friend_id', 'scenario_id', 'round'], 'lin_enrollments_once');
            });
        }
        if (!Schema::hasTable('lin_deliveries')) {
            Schema::create('lin_deliveries', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('friend_id');
                $table->unsignedBigInteger('enrollment_id')->index();
                $table->unsignedBigInteger('step_id')->index();
                $table->unsignedInteger('round')->default(1);
                $table->unsignedBigInteger('channel_id');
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
                $table->unique(['friend_id', 'step_id', 'round'], 'lin_deliveries_once');
                $table->index(['state', 'send_at']);
            });
        }
        if (!Schema::hasTable('lin_postbacks')) {
            Schema::create('lin_postbacks', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->char('code', 20)->unique();
                $table->unsignedBigInteger('channel_id')->index();
                $table->unsignedBigInteger('template_id')->nullable();
                // tag_add | tag_remove | scenario | optout
                $table->string('action', 16);
                $table->string('value', 64)->nullable();
                $table->string('label', 40)->nullable();
                $table->unsignedBigInteger('count')->default(0);
                $table->timestamps();
            });
        }
        if (!Schema::hasTable('lin_daily_stats')) {
            Schema::create('lin_daily_stats', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->date('date');
                $table->unsignedBigInteger('channel_id');
                $table->unsignedInteger('friends')->nullable();
                $table->unsignedInteger('follows')->default(0);
                $table->unsignedInteger('unblocks')->default(0);
                $table->unsignedInteger('blocks')->default(0);
                $table->unsignedInteger('sent')->default(0);
                $table->unsignedInteger('failed')->default(0);
                $table->unsignedInteger('messages_in')->default(0);
                $table->unsignedInteger('postbacks')->default(0);
                $table->unique(['channel_id', 'date']);
            });
        }
        if (!Schema::hasTable('lin_quota')) {
            Schema::create('lin_quota', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('channel_id');
                $table->char('month', 7);
                // none | limited
                $table->string('limit_type', 16)->default('none');
                $table->unsignedInteger('limit_value')->default(0);
                $table->unsignedInteger('used_line')->default(0);
                $table->unsignedInteger('used_local')->default(0);
                $table->dateTime('checked_at')->nullable();
                $table->unique(['channel_id', 'month']);
            });
        }
    }

    public function down(): void
    {
        foreach (['lin_quota', 'lin_daily_stats', 'lin_postbacks', 'lin_deliveries', 'lin_enrollments', 'lin_messages', 'lin_webhook_events', 'lin_channel_secrets'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
