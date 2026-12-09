<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The check outs the Office editor made while its page is open (OfficeLeases): one row per file.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('gw_office_leases')) {
            Schema::create('gw_office_leases', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('node_id')->unique();
                $table->unsignedBigInteger('user_id');
                $table->dateTime('checked_out_at');
                $table->dateTime('seen_at')->index();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('gw_office_leases');
    }
};
