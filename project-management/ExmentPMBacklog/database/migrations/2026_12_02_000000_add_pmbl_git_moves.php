<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Where each Git repository of the Backlog project was moved to (GitRepos): a person enters it on the
 * page of the connection, because Backlog does not know it. JSON, name of the repository => address.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('pmbl_connections', 'git_moves')) {
            Schema::table('pmbl_connections', function (Blueprint $table) {
                $table->text('git_moves')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('pmbl_connections', 'git_moves')) {
            Schema::table('pmbl_connections', function (Blueprint $table) {
                $table->dropColumn('git_moves');
            });
        }
    }
};
