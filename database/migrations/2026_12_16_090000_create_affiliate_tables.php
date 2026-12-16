<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('affiliate_settings', function (Blueprint $table) {
            $table->id();
            $table->boolean('programme_enabled')->default(true);
            $table->decimal('standard_rate', 5, 2)->default(20);
            $table->decimal('max_rate', 5, 2)->default(30);
            $table->unsignedSmallInteger('attribution_days')->default(30);
            $table->unsignedSmallInteger('holding_days')->default(30);
            $table->unsignedSmallInteger('founding_limit')->default(100);
            $table->decimal('minimum_payout', 10, 2)->default(10);
            $table->unsignedTinyInteger('payout_day')->default(1);
            $table->boolean('merchandise_eligible')->default(true);
            $table->boolean('hajra_eligible')->default(false);
            $table->boolean('seller_eligible')->default(false);
            $table->timestamps();
        });
        DB::table('affiliate_settings')->insert(['created_at' => now(), 'updated_at' => now()]);

        Schema::table('products', function (Blueprint $table) {
            // null = follow the setting for this product's group
            $table->boolean('affiliate_eligible')->nullable();
            $table->decimal('affiliate_rate', 5, 2)->nullable();
            $table->decimal('affiliate_founding_rate', 5, 2)->nullable();
        });

        Schema::table('shipments', function (Blueprint $table) {
            $table->timestamp('delivered_at')->nullable();
        });

        Schema::create('affiliates', function (Blueprint $table) {
            $table->id();
            // Kept when the account is deleted, because money records hang off it.
            $table->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->string('public_id', 16)->unique();
            $table->string('code', 20)->unique();
            $table->string('status', 16)->default('unverified')->index();
            $table->boolean('is_founding')->default(false);
            $table->json('social_profiles')->nullable();
            $table->text('promotion_plan')->nullable();
            $table->string('email_code_hash')->nullable();
            $table->timestamp('email_code_expires_at')->nullable();
            $table->unsignedTinyInteger('email_code_attempts')->default(0);
            $table->string('verified_email')->nullable();
            $table->timestamp('terms_accepted_at')->nullable();
            $table->string('ip_hash', 64)->nullable();
            $table->text('status_reason')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('affiliate_clicks', function (Blueprint $table) {
            $table->id();
            $table->uuid('token')->unique();
            $table->foreignId('affiliate_id')->constrained()->cascadeOnDelete();
            $table->string('visitor_hash', 64);
            $table->string('landing_path')->nullable();
            $table->timestamps();
            $table->index(['affiliate_id', 'created_at']);
            $table->index(['affiliate_id', 'visitor_hash', 'created_at'], 'affiliate_clicks_visitor_index');
        });

        Schema::create('affiliate_commissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('affiliate_id')->constrained()->restrictOnDelete();
            $table->foreignId('transaction_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('transaction_sell_line_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('affiliate_click_id')->nullable()->constrained()->nullOnDelete();
            $table->string('invoice_no')->nullable();
            $table->string('product_title');
            $table->string('source', 8); // link | code
            $table->decimal('base_amount', 10, 2);
            $table->decimal('rate', 5, 2);
            $table->decimal('amount', 10, 2);
            $table->decimal('reversed_amount', 10, 2)->default(0);
            $table->string('status', 16)->default('pending')->index(); // pending | approved | reversed
            $table->boolean('is_flagged')->default(false)->index();
            $table->json('flags')->nullable();
            $table->string('buyer_ip_hash', 64)->nullable();
            $table->string('reversal_reason')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
            $table->index(['affiliate_id', 'created_at']);
        });

        Schema::create('affiliate_payouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('affiliate_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 10, 2);
            $table->string('status', 16)->default('requested')->index(); // requested | paid | rejected | cancelled
            $table->text('payment_details'); // encrypted snapshot
            $table->string('reference')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
        });

        // Append-only money record. An affiliate's balance is the sum of these rows.
        Schema::create('affiliate_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('affiliate_id')->constrained()->restrictOnDelete();
            $table->foreignId('affiliate_commission_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('affiliate_payout_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('type', 16); // commission | reversal | adjustment | payout
            $table->decimal('amount', 10, 2); // signed
            $table->string('description');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['affiliate_id', 'created_at']);
        });
    }

    public function down(): void
    {
        foreach (['entries', 'payouts', 'commissions', 'clicks'] as $name) {
            Schema::dropIfExists('affiliate_'.$name);
        }
        Schema::dropIfExists('affiliates');
        Schema::dropIfExists('affiliate_settings');
        Schema::table('shipments', fn (Blueprint $table) => $table->dropColumn('delivered_at'));
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn(['affiliate_eligible', 'affiliate_rate', 'affiliate_founding_rate']));
    }
};
