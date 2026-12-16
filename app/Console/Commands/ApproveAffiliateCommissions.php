<?php

namespace App\Console\Commands;

use App\Services\AffiliateService;
use Illuminate\Console\Command;

class ApproveAffiliateCommissions extends Command
{
    protected $signature = 'affiliates:approve-commissions';

    protected $description = 'Approve affiliate commissions whose returns period has passed';

    public function handle(AffiliateService $affiliates): int
    {
        $this->info('Approved '.$affiliates->approveDue().' commission(s).');

        return self::SUCCESS;
    }
}
