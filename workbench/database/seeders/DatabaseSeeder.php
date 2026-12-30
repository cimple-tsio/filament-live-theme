<?php

namespace Workbench\Database\Seeders;

use Illuminate\Database\Seeder;
use Workbench\App\Models\Order;
use Workbench\App\Models\User;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        User::query()->create(['name' => 'Demo', 'email' => 'demo@example.com', 'password' => 'password']);

        $orders = [
            ['Eleni Markou', 'Espresso beans, 1 kg', 'paid', 24.50],
            ['Tom Okafor', 'Pour-over kettle', 'shipped', 62.00],
            ['Ines Duarte', 'Ceramic mug, set of 4', 'pending', 38.90],
            ['Yusuf Demir', 'Burr grinder', 'cancelled', 129.00],
            ['Clara Weiss', 'Oat milk, 6 pack', 'paid', 14.40],
            ['Nikos Pappas', 'Cold brew bottle', 'shipped', 27.00],
            ['Mei Tanaka', 'Paper filters, 200', 'paid', 9.80],
            ['Aoife Byrne', 'Milk frother', 'pending', 45.00],
        ];

        foreach ($orders as $days => [$customer, $product, $status, $total]) {
            Order::query()->create([
                'customer' => $customer,
                'product' => $product,
                'status' => $status,
                'total' => $total,
                'is_gift' => $days % 3 === 0,
                'ordered_on' => today()->subDays($days),
            ]);
        }
    }
}
