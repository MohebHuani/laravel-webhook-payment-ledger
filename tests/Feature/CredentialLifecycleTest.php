<?php

use Illuminate\Support\Facades\DB;

it('provisions only valid credential digests and revokes only the selected merchant', function () {
    $token = str_repeat('a', 64);
    $this->artisan('merchant:credential', ['merchant' => 'bad merchant'])->assertExitCode(2);
    $this->artisan('merchant:credential', ['merchant' => 'merchant-a'])
        ->expectsQuestion('Enter a random 64-hex bearer token generated locally', 'invalid')->assertExitCode(2);
    expect(DB::table('merchant_credentials')->count())->toBe(0);
    $this->artisan('merchant:credential', ['merchant' => 'merchant-a'])
        ->expectsQuestion('Enter a random 64-hex bearer token generated locally', $token)->assertSuccessful();
    $this->artisan('merchant:credential', ['merchant' => 'merchant-b'])
        ->expectsQuestion('Enter a random 64-hex bearer token generated locally', str_repeat('b', 64))->assertSuccessful();
    expect(DB::table('merchant_credentials')->where('merchant_id', 'merchant-a')->value('token_hash'))->toBe(hash('sha256', $token));
    $this->artisan('merchant:credential', ['merchant' => 'merchant-a', '--revoke' => true])->assertSuccessful();
    expect(DB::table('merchant_credentials')->where('merchant_id', 'merchant-a')->value('revoked_at'))->not->toBeNull()
        ->and(DB::table('merchant_credentials')->where('merchant_id', 'merchant-b')->value('revoked_at'))->toBeNull();
});
