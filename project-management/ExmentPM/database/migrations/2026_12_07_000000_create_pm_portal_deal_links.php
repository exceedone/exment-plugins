<?php

use Illuminate\Database\Migrations\Migration;
use Exceedone\Exment\Database\ExtendedBlueprint;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * A deal of the sales pack and the project made from it (PortalDealProject): one project a
     * deal, so the deal shows 「プロジェクトを開く」 after it.
     */
    public function up(): void
    {
        $schema = DB::connection()->getSchemaBuilder();

        $schema->blueprintResolver(function ($connection, $table, $callback) {
            return new ExtendedBlueprint($connection, $table, $callback);
        });

        if (!\Schema::hasTable('pm_portal_deal_links')) {
            $schema->create('pm_portal_deal_links', function (ExtendedBlueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('deal_id');
                $table->unsignedBigInteger('project_id');
                $table->unsignedBigInteger('created_user_id')->nullable();
                $table->timestamps();

                $table->unique(['deal_id'], 'pm_portal_deal_links_deal');
                $table->index(['project_id'], 'pm_portal_deal_links_project');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        \Schema::dropIfExists('pm_portal_deal_links');
    }
};
