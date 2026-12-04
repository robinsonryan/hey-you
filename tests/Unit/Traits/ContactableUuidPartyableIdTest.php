<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RobinsonRyan\HeyYou\Models\ContactPoint;
use RobinsonRyan\HeyYou\Models\Party;
use RobinsonRyan\HeyYou\Tests\Fixtures\Models\Company;
use RobinsonRyan\HeyYou\Tests\Fixtures\Models\User;

/**
 * A consumer whose every Contactable model is UUID-keyed can store
 * `heyyou_parties.partyable_id` as a native `uuid` column
 * (`heyyou.partyable_key_type = 'uuid'`). PostgreSQL has no `uuid = varchar`
 * operator, so the relations' correlated comparison must then cast the
 * consumer key to uuid, not to varchar.
 *
 * The suite's schema is built once with the default varchar column; each test
 * here retypes it inside the RefreshDatabase transaction (PostgreSQL DDL is
 * transactional), so the change rolls back with the test.
 */
beforeEach(function (): void {
    config(['heyyou.partyable_key_type' => 'uuid']);

    DB::statement('alter table heyyou_parties alter column partyable_id type uuid using partyable_id::uuid');
});

it('runs existence queries on the party relation against a uuid partyable_id', function (): void {
    $withParty = User::create(['name' => 'Has Party', 'email' => 'has@example.com']);

    User::query()->insert([
        'id' => fakePartyableId(),
        'name' => 'No Party',
        'email' => 'none@example.com',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $matched = User::query()->has('party')->get();

    expect($matched)->toHaveCount(1)
        ->and($matched->first()->id)->toBe($withParty->id);
});

it('runs whereHas through contact points against a uuid partyable_id', function (): void {
    $reachable = User::create(['name' => 'Reachable', 'email' => 'r@example.com']);
    User::create(['name' => 'Elsewhere', 'email' => 'e@example.com']);

    ContactPoint::factory()->email()->create([
        'party_id' => $reachable->party->id,
        'value_raw' => 'billing@reachable.example',
    ]);

    $matched = User::query()
        ->whereHas('contactPoints', fn ($query) => $query->where('value_normalized', 'billing@reachable.example'))
        ->get();

    expect($matched->pluck('id')->all())->toBe([$reachable->id]);
});

it('keeps the morph type constraint on a uuid partyable_id', function (): void {
    $user = User::create(['name' => 'Person', 'email' => 'p@example.com']);
    $company = Company::create(['legal_name' => 'Firm']);

    ContactPoint::factory()->email()->create([
        'party_id' => $company->party->id,
        'value_raw' => 'firm@example.com',
    ]);

    expect(User::query()->has('contactPoints')->count())->toBe(0)
        ->and(Company::query()->has('contactPoints')->pluck('id')->all())->toBe([$company->id])
        ->and($user->contactPoints)->toBeEmpty();
});

it('eager loads parties, contact points and addresses against a uuid partyable_id', function (): void {
    $user = User::create(['name' => 'Eager', 'email' => 'eager@example.com']);

    ContactPoint::factory()->email()->create([
        'party_id' => $user->party->id,
        'value_raw' => 'eager@example.com',
    ]);

    $loaded = User::query()->with(['party', 'contactPoints', 'addresses'])->findOrFail($user->id);

    expect($loaded->party->id)->toBe($user->party->id)
        ->and($loaded->contactPoints->pluck('value_normalized')->all())->toBe(['eager@example.com'])
        ->and($loaded->addresses)->toBeEmpty();
});

it('walks back to the consumer through the partyable morph on a uuid partyable_id', function (): void {
    $user = User::create(['name' => 'Morph', 'email' => 'm@example.com']);

    $partyable = Party::query()->findOrFail($user->party->id)->partyable;

    expect($partyable)->toBeInstanceOf(User::class)
        ->and($partyable->id)->toBe($user->id);
});

it('casts the consumer key to uuid in an existence query', function (): void {
    expect(User::query()->has('party')->toSql())->toContain('cast("users"."id" as uuid)')
        ->and(User::query()->has('contactPoints')->toSql())->toContain('cast("users"."id" as uuid)');
});

it('fails on a uuid partyable_id when the key type is left at string', function (): void {
    // The reason the setting exists: the default varchar cast has no operator
    // against a uuid column.
    config(['heyyou.partyable_key_type' => 'string']);

    User::query()->has('party')->get();
})->throws(QueryException::class, 'operator does not exist: character varying = uuid');

it('rejects an unknown key type rather than guessing a cast', function (): void {
    config(['heyyou.partyable_key_type' => 'bigint']);

    User::query()->has('party')->toSql();
})->throws(ValueError::class);

it('creates partyable_id with the configured key type', function (string $keyType, string $columnType): void {
    config(['heyyou.partyable_key_type' => $keyType, 'heyyou.table_prefix' => 'keytype_']);

    $migration = require __DIR__.'/../../../database/migrations/2024_01_01_000001_create_heyyou_parties_table.php';
    $migration->up();

    expect(Schema::getColumnType('keytype_parties', 'partyable_id'))->toBe($columnType);
})->with([
    'default string' => ['string', 'varchar'],
    'uuid' => ['uuid', 'uuid'],
]);
