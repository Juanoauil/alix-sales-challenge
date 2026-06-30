<?php

namespace Database\Seeders;

use App\Models\Product;
use Illuminate\Database\Seeder;

class ProductSeeder extends Seeder
{
    public function run(): void
    {
        $products = [
            ['name' => 'Yerba Mate La Merced 500g',         'description' => 'Yerba mate tradicional con palo',               'price' => 4.50,  'stock' => 150],
            ['name' => 'Aceite Cocinero Girasol 900ml',     'description' => 'Aceite de girasol primera calidad',             'price' => 5.20,  'stock' => 80],
            ['name' => 'Fideos Matarazzo Spaghetti 500g',   'description' => 'Pasta seca de sémola',                          'price' => 2.30,  'stock' => 200],
            ['name' => 'Café Cabrales Torrado 250g',        'description' => 'Café molido torrado tradicional',               'price' => 7.80,  'stock' => 60],
            ['name' => 'Dulce de Leche La Serenísima 400g', 'description' => 'Dulce de leche clásico repostero',              'price' => 4.10,  'stock' => 90],
            ['name' => 'Galletitas Bagley Surtido 400g',    'description' => 'Surtido de galletitas dulces',                  'price' => 3.50,  'stock' => 120],
            ['name' => 'Vino Malbec Trapiche 750ml',        'description' => 'Malbec mendocino reserva',                     'price' => 14.00, 'stock' => 45],
            ['name' => 'Harina 000 Pureza 1kg',             'description' => 'Harina de trigo común tipo 000',               'price' => 1.80,  'stock' => 250],
            ['name' => 'Azúcar Ledesma 1kg',                'description' => 'Azúcar refinada blanca',                       'price' => 2.50,  'stock' => 180],
            ['name' => 'Salsa de Tomate Arcor 340g',        'description' => 'Salsa de tomate natural',                      'price' => 2.20,  'stock' => 100],
        ];

        foreach ($products as $data) {
            Product::create($data);
        }
    }
}
