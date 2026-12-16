<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->enum('opportunity_type', ['no_website', 'social_only', 'free_builder'])
                ->default('no_website')
                ->after('reviews_count');
            $table->unsignedInteger('priority_score')->default(0)->after('opportunity_type');
            $table->timestamp('demo_sent_at')->nullable()->after('last_interaction_at');
            $table->timestamp('followup_sent_at')->nullable()->after('demo_sent_at');
            $table->boolean('interested_in_recurring')->nullable()->after('followup_sent_at');

            $table->index('opportunity_type');
            $table->index('priority_score');
            $table->index('followup_sent_at');
            $table->index(['status', 'has_whatsapp', 'priority_score', 'id'], 'leads_outreach_queue_idx');
        });
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->dropIndex('leads_outreach_queue_idx');
            $table->dropIndex(['followup_sent_at']);
            $table->dropIndex(['priority_score']);
            $table->dropIndex(['opportunity_type']);
            $table->dropColumn([
                'opportunity_type',
                'priority_score',
                'demo_sent_at',
                'followup_sent_at',
                'interested_in_recurring',
            ]);
        });
    }
};
