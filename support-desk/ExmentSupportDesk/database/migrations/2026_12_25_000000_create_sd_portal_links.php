<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The short-lived links of the public quote and trial pages (Portal\Links). */
return new class extends Migration {
    public function up()
    {
        if (Schema::hasTable('sd_portal_links')) {
            return;
        }
        Schema::create('sd_portal_links', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('kind', 16);
            $table->string('token_hash', 64)->unique();
            $table->unsignedBigInteger('token_id')->nullable();
            $table->string('doc', 16);
            $table->string('target_table', 64);
            $table->unsignedBigInteger('target_id');
            // more documents of one application (JSON)
            $table->text('extra')->nullable();
            $table->dateTime('expires_at')->index();
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('sd_portal_links');
    }
};
