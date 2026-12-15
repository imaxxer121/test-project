<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Require an explicit grant before an operator can create or edit events.
     */
    public function up(): void
    {
        Schema::table('webhook_support_access', function (Blueprint $table): void {
            $table->boolean('can_manage')->default(false);
        });
    }

    /**
     * Remove the extra permission without changing existing role flags.
     */
    public function down(): void
    {
        Schema::table('webhook_support_access', function (Blueprint $table): void {
            $table->dropColumn('can_manage');
        });
    }
};
