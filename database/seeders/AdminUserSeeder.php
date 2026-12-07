<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        // Demo credentials only. Change these passwords before any real deployment.
        $users = [
            [
                'name' => 'Super Admin',
                'email' => 'superadmin@wisn.org',
                'is_admin' => true,
                'is_super_admin' => true,
            ],
            [
                'name' => 'Admin',
                'email' => 'admin@wisn.org',
                'is_admin' => true,
                'is_super_admin' => false,
            ],
        ];

        foreach ($users as $attributes) {
            $user = User::firstOrNew(['email' => $attributes['email']]);
            $user->name = $attributes['name'];
            $user->password = Hash::make('password');
            $user->email_verified_at = now();
            $user->is_admin = $attributes['is_admin'];
            $user->is_super_admin = $attributes['is_super_admin'];
            $user->save();
        }
    }
}
