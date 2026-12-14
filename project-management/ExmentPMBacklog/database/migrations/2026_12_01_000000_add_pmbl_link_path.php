<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The whole name of a Wiki page, or the whole path of a shared file, in Backlog: the table of the old
 * and new addresses needs it (backlog_key keeps 64 characters only).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('pmbl_links', 'backlog_path')) {
            Schema::table('pmbl_links', function (Blueprint $table) {
                $table->string('backlog_path', 1000)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('pmbl_links', 'backlog_path')) {
            Schema::table('pmbl_links', function (Blueprint $table) {
                $table->dropColumn('backlog_path');
            });
        }
    }
};
