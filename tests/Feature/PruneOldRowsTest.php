<?php

use App\Models\Country;
use App\Models\CountryAnalytic;
use Illuminate\Support\Facades\DB;

it('deletes statistics older than twelve months and keeps the rest', function () {
    $country = Country::factory()->create();
    $row = fn ($date) => CountryAnalytic::forceCreate(['country_id' => $country->id, 'type' => 'view', 'created_at' => $date]);
    $row(now()->subMonths(12)->subDay());
    $kept = $row(now()->subMonths(12)->addDay());

    $this->artisan('model:prune', ['--model' => [CountryAnalytic::class]])->assertSuccessful();

    expect(CountryAnalytic::pluck('id')->all())->toBe([$kept->id]);
});

it('deletes only the expired rows of a database cache', function () {
    DB::table('cache')->insert([
        ['key' => 'expired', 'value' => 'x', 'expiration' => now()->subMinute()->getTimestamp()],
        ['key' => 'fresh', 'value' => 'x', 'expiration' => now()->addMinute()->getTimestamp()],
    ]);

    $this->artisan('cache:prune-expired')->assertSuccessful();
    expect(DB::table('cache')->count())->toBe(2);

    config()->set('cache.default', 'database');
    $this->artisan('cache:prune-expired')->assertSuccessful();
    expect(DB::table('cache')->pluck('key')->all())->toBe(['fresh']);
});
