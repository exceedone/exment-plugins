<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;

return new class extends Migration
{
    const INDEX = 'exment_stars_user_type_idx';

    /**
     * Run the migrations.
     *
     * The 未読 tab of the dashboard reads one person's rows of one kind (their watches, the
     * issues they marked unread): by user, kind and table, instead of every row of the user.
     */
    public function up(): void
    {
        if (!\Schema::hasTable('exment_stars') || $this->has()) {
            return;
        }
        try {
            \Schema::table('exment_stars', function (Blueprint $table) {
                $table->index(['user_id', 'star_type', 'target_type'], self::INDEX);
            });
        } catch (\Throwable $e) {
            // made already (a second run): nothing to do
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (!\Schema::hasTable('exment_stars') || !$this->has()) {
            return;
        }
        \Schema::table('exment_stars', function (Blueprint $table) {
            $table->dropIndex(self::INDEX);
        });
    }

    protected function has(): bool
    {
        try {
            if (method_exists(\Illuminate\Database\Schema\Builder::class, 'hasIndex')) {
                return \Schema::hasIndex('exment_stars', self::INDEX);
            }
        } catch (\Throwable $e) {
            // unknown: try to make it (a duplicate is caught above)
        }

        return false;
    }
};
