<?php

namespace Database\Seeders;

use App\Models\Admin\Admin;
use Database\Seeders\FormCardSeeder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        Admin::updateOrCreate(
            ['username' => 'admin'],
            ['password' => Hash::make('Admin123')]
        );

        $this->call(FormCardSeeder::class);
    }
}