<?php

use Illuminate\Database\Migrations\Migration;
use Exceedone\Exment\Database\ExtendedBlueprint;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Strengths and assignment proposals (off at first): what was finished, copied out of the
     * history of the issues (a row per completion and assignee), how far the history was read,
     * and the answers (yes / no) to the proposals.
     */
    public function up(): void
    {
        $schema = DB::connection()->getSchemaBuilder();

        $schema->blueprintResolver(function ($connection, $table, $callback) {
            return new ExtendedBlueprint($connection, $table, $callback);
        });

        if (!\Schema::hasTable('pm_portal_work_done')) {
            $schema->create('pm_portal_work_done', function (ExtendedBlueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('issue_id');
                $table->unsignedBigInteger('user_id');
                // the change of the history that finished the issue
                $table->unsignedBigInteger('revision_id');
                $table->dateTime('done_at');
                // the due date at that time
                $table->date('due_date')->nullable();
                // null: no due date, or the person got the issue after it
                $table->boolean('on_time')->nullable();
                // when it was put back to not done
                $table->dateTime('reopened_at')->nullable();
                // the last completion of an issue that is still done
                $table->boolean('is_last')->default(false);
                // the assignees at that time
                $table->unsignedInteger('people')->default(1);
                $table->decimal('estimate_h', 12, 2)->nullable();
                $table->decimal('actual_h', 12, 2)->nullable();
                // the work type: the ids of the categories, or the issue type
                $table->string('type_key', 100)->nullable();
                $table->text('category_keys')->nullable();
                // closed without the work (a duplicate, will not be done)
                $table->boolean('not_done')->default(false);
                $table->timestamps();

                $table->unique(['revision_id', 'user_id'], 'pm_portal_work_done_unique');
                $table->index('issue_id', 'pm_portal_work_done_issue');
                $table->index(['done_at', 'user_id'], 'pm_portal_work_done_at');
            });
        }
        if (!\Schema::hasTable('pm_portal_work_marks')) {
            $schema->create('pm_portal_work_marks', function (ExtendedBlueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('last_revision_id')->default(0);
                // when the history was last read to its end
                $table->dateTime('read_at')->nullable();
                $table->timestamps();
            });
        }
        if (!\Schema::hasTable('pm_portal_assign_answers')) {
            $schema->create('pm_portal_assign_answers', function (ExtendedBlueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('project_id');
                $table->unsignedBigInteger('issue_id');
                // who was proposed
                $table->unsignedBigInteger('user_id');
                // yes | no
                $table->string('answer', 8);
                // busy | other_person | training | other, or nothing
                $table->string('reason', 20)->nullable();
                // the numbers the proposal was made of
                $table->text('basis')->nullable();
                // who answered
                $table->unsignedBigInteger('created_user_id')->nullable();
                $table->timestamps();

                $table->index('issue_id', 'pm_portal_assign_answers_issue');
                $table->index(['project_id', 'reason', 'created_at'], 'pm_portal_assign_answers_reason');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        \Schema::dropIfExists('pm_portal_assign_answers');
        \Schema::dropIfExists('pm_portal_work_marks');
        \Schema::dropIfExists('pm_portal_work_done');
    }
};
