<?php

use App\Models\User;
use Database\Seeders\DatabaseSeeder;

test('database seeder can be run more than once', function () {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    expect(User::where('email', 'test@example.com')->count())->toBe(1)
        ->and(User::where('email', 'test@example.com')->first()->name)->toBe('Test User');
});
