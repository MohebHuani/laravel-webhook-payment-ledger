<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class MerchantCredentialCommand extends Command
{
    protected $signature = 'merchant:credential {merchant} {--revoke}';

    protected $description = 'Provision a digest using hidden token input, or revoke all tokens for one merchant';

    public function handle(): int
    {
        $m = (string) $this->argument('merchant');
        if (! preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $m)) {
            return self::INVALID;
        }
        if ($this->option('revoke')) {
            DB::table('merchant_credentials')->where('merchant_id', $m)->update(['revoked_at' => now()]);

            return self::SUCCESS;
        }
        $token = $this->secret('Enter a random 64-hex bearer token generated locally');
        if (! is_string($token) || ! preg_match('/^[a-f0-9]{64}$/D', $token)) {
            return self::INVALID;
        }
        DB::table('merchant_credentials')->insert(['token_hash' => hash('sha256', $token), 'merchant_id' => $m, 'expires_at' => now()->addDays(30)]);
        $this->info('Credential provisioned for 30 days');

        return self::SUCCESS;
    }
}
