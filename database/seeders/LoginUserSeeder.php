<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class LoginUserSeeder extends Seeder
{
    public function run(): void
    {
        self::seedUser();
    }

    public static function seedUser(): User
    {
        return User::updateOrCreate(
            ['email' => 'test@example.com'],
            [
                'name' => 'Demo User',
                'password' => 'password123',
                'phone' => '081234567890',
            ],
        );
    }
}
