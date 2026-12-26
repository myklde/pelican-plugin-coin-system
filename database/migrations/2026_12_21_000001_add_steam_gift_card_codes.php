<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Historical migration retained for upgrade bookkeeping only.
     *
     * Version 2.2.6 removed gift-card code collection. Fresh installations no
     * longer create these columns; existing installations have them removed by
     * 2026_12_26_000001_convert_to_manual_topup_requests.
     */
    public function up(): void
    {
        // Intentionally empty.
    }

    public function down(): void
    {
        // No-op.
    }
};
