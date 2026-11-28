<?php

use Illuminate\Database\Migrations\Migration;
use Exceedone\Exment\Database\ExtendedBlueprint;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * The inbox of each person (ISS02971): the hidden project of their own the quick add puts an
     * issue in when no project is named. One row a person; project_id 0 while it is being made.
     */
    public function up(): void
    {
        $schema = DB::connection()->getSchemaBuilder();

        $schema->blueprintResolver(function ($connection, $table, $callback) {
            return new ExtendedBlueprint($connection, $table, $callback);
        });

        if (!\Schema::hasTable('pm_portal_inboxes')) {
            $schema->create('pm_portal_inboxes', function (ExtendedBlueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('user_id');
                $table->unsignedBigInteger('project_id')->default(0);
                $table->timestamps();

                $table->unique(['user_id'], 'pm_portal_inboxes_user');
                $table->index(['project_id'], 'pm_portal_inboxes_project');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        \Schema::dropIfExists('pm_portal_inboxes');
    }
};
