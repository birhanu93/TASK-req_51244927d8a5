<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\Project;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        Tenant::updateOrCreate(
            ['id' => 1],
            ['slug' => 'default', 'name' => 'Default Tenant', 'is_active' => true,
             'settings' => ['recommender_enabled' => true]]
        );

        $admin = User::updateOrCreate(
            ['email' => 'admin@dealflow.local'],
            [
                'name' => 'Ada Admin',
                'username' => 'admin',
                'password' => Hash::make('Admin!Password#2026'),
                'role' => Role::ADMIN,
                'is_active' => true,
                'password_changed_at' => now(),
            ]
        );
        $editor = User::updateOrCreate(
            ['email' => 'editor@dealflow.local'],
            [
                'name' => 'Evan Editor',
                'username' => 'editor',
                'password' => Hash::make('Editor!Password#2026'),
                'role' => Role::EDITOR,
                'is_active' => true,
                'password_changed_at' => now(),
            ]
        );
        $author = User::updateOrCreate(
            ['email' => 'author@dealflow.local'],
            [
                'name' => 'Ari Author',
                'username' => 'author',
                'password' => Hash::make('Author!Password#2026'),
                'role' => Role::AUTHOR,
                'is_active' => true,
                'password_changed_at' => now(),
            ]
        );
        $member = User::updateOrCreate(
            ['email' => 'member@dealflow.local'],
            [
                'name' => 'Mia Member',
                'username' => 'member',
                'password' => Hash::make('Member!Password#2026'),
                'role' => Role::USER,
                'is_active' => true,
                'password_changed_at' => now(),
            ]
        );

        $samples = [
            ['Fintech Series A', 'fintech', 'Pre-seed fintech expanding into B2B payments.'],
            ['Solar Microgrid', 'cleantech', 'Rural solar microgrid pilot for off-grid deployment.'],
            ['Retail Analytics', 'saas', 'Retail analytics SaaS with on-prem deployment option.'],
            ['Biotech Platform', 'healthtech', 'Contract research platform for early-stage molecules.'],
            ['Edtech Bootcamp', 'edtech', 'Intensive coding bootcamp franchise opportunity.'],
            ['Logistics AI', 'logistics', 'Route optimisation model for regional carriers.'],
        ];
        foreach ($samples as [$title, $category, $description]) {
            Project::firstOrCreate(
                ['title' => $title],
                [
                    'owner_id' => $author->id,
                    'category' => $category,
                    'description' => $description . "\n\n" . Str::random(120),
                    'status' => 'open',
                    'capacity' => rand(0, 25),
                    'popularity_score' => rand(0, 20),
                    'published_at' => now()->subDays(rand(0, 30)),
                ]
            );
        }
    }
}
