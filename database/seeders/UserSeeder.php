<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\User;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        User::factory()->create([
            'name' => 'Ludwig',
            'last_name' => 'van Beethoven',
            'email' => 'beethoven@admin.com',
        ]);

        User::factory()->create([
            'name' => 'Wolfgang Amadeus',
            'last_name' => 'Mozart',
            'email' => 'mozart@member.com',
        ]);

        User::factory()->create([
            'name' => 'Johann Sebastian',
            'last_name' => 'Bach',
            'email' => 'bach@member.com',
        ]);
    }
}