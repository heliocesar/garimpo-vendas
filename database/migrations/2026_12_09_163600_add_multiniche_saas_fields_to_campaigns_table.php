<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campaigns', function (Blueprint $table) {
            $table->enum('scraper_filter_mode', ['no_website', 'all_businesses', 'low_reviews', 'no_booking_link'])
                ->default('no_website')
                ->after('niche');
            $table->index('scraper_filter_mode');
            $table->text('custom_outreach_template')->nullable()->after('demo_url');
            $table->text('custom_followup_template')->nullable()->after('custom_outreach_template');
            $table->text('custom_sales_prompt')->nullable()->after('custom_followup_template');
            $table->string('handoff_whatsapp_override', 20)->nullable()->after('custom_sales_prompt');
            $table->string('partner_client_name', 120)->nullable()->after('handoff_whatsapp_override');
        });

        $this->expandLeadsOpportunityType(['no_website', 'social_only', 'free_builder', 'has_website']);
    }

    public function down(): void
    {
        Schema::table('campaigns', function (Blueprint $table) {
            $table->dropIndex(['scraper_filter_mode']);
            $table->dropColumn([
                'scraper_filter_mode',
                'custom_outreach_template',
                'custom_followup_template',
                'custom_sales_prompt',
                'handoff_whatsapp_override',
                'partner_client_name',
            ]);
        });

        $this->expandLeadsOpportunityType(['no_website', 'social_only', 'free_builder']);
    }

    /**
     * @param  list<string>  $values
     */
    private function expandLeadsOpportunityType(array $values): void
    {
        if (! Schema::hasTable('leads') || ! Schema::hasColumn('leads', 'opportunity_type')) {
            return;
        }

        if (Schema::getConnection()->getDriverName() !== 'mysql') {
            return;
        }

        $quoted = implode(', ', array_map(fn (string $value) => "'{$value}'", $values));

        DB::statement("ALTER TABLE leads MODIFY COLUMN opportunity_type ENUM({$quoted}) NOT NULL DEFAULT 'no_website'");
    }
};
