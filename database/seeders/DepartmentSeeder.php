<?php

// database/seeders/DepartmentSeeder.php

namespace Database\Seeders;

use App\Models\Department;
use Illuminate\Database\Seeder;

class DepartmentSeeder extends Seeder
{
    public function run(): void
    {
        $departments = [
            ['name' => 'IT Department', 'description' => 'Handles all IT related tasks', 'icon' => 'laptop', 'tone' => 'violet', 'employees' => 12, 'status' => 'Active'],
            ['name' => 'Operations', 'description' => 'Manages day-to-day operations', 'icon' => 'settings', 'tone' => 'blue', 'employees' => 10, 'status' => 'Active'],
            ['name' => 'Sales', 'description' => 'Handles sales and customer relations', 'icon' => 'tag', 'tone' => 'orange', 'employees' => 10, 'status' => 'Active'],
            ['name' => 'Marketing', 'description' => 'Marketing and promotion team', 'icon' => 'megaphone', 'tone' => 'pink', 'employees' => 6, 'status' => 'Active'],
            ['name' => 'Warehouse', 'description' => 'Warehouse management team', 'icon' => 'chart', 'tone' => 'teal', 'employees' => 6, 'status' => 'Active'],
            ['name' => 'HR', 'description' => 'Human Resources Department', 'icon' => 'users', 'tone' => 'blue', 'employees' => 6, 'status' => 'Inactive'],
        ];

        foreach ($departments as $department) {
            Department::updateOrCreate(['name' => $department['name']], $department);
        }
    }
}