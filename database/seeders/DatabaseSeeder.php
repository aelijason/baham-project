<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new \RuntimeException('Synthetic seeds are limited to local and testing environments.');
        }

        foreach (range(1, 3) as $number) {
            User::query()->firstOrCreate(
                ['email' => "synthetic-member-{$number}@example.test"],
                [
                    'name' => "Synthetic Member {$number}",
                    'email_verified_at' => null,
                    'password' => Str::random(64),
                ],
            );
        }
    }
}
