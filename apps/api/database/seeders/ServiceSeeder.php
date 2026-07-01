<?php

namespace Database\Seeders;

use App\Models\Product;
use App\Models\Service;
use Illuminate\Database\Seeder;

class ServiceSeeder extends Seeder
{
    public function run(): void
    {
        // Helper: resolve product id by name. ProductSeeder must have run first.
        $productId = fn (string $name): int => Product::where('name', $name)->sole()->id;

        // Every service is tied to a product — its sale depends on the product's stock.
        $services = [
            ['name' => 'Delivery a domicilio',        'description' => 'Envío puerta a puerta dentro de CABA',      'price' => 6.00,   'required_product_id' => $productId('Yerba Mate La Merced 500g')],
            ['name' => 'Armado de canasta de regalo', 'description' => 'Canasta presentación con productos',         'price' => 25.00,  'required_product_id' => $productId('Vino Malbec Trapiche 750ml')],
            ['name' => 'Empaque para regalo',         'description' => 'Envoltorio premium con moño',                'price' => 4.00,   'required_product_id' => $productId('Harina 000 Pureza 1kg')],
            ['name' => 'Asesoramiento de productos',  'description' => 'Consulta personalizada con especialista',    'price' => 30.00,  'required_product_id' => $productId('Café Cabrales Torrado 250g')],
            ['name' => 'Instalación de exhibidor',    'description' => 'Montaje de góndola en local comercial',      'price' => 80.00,  'required_product_id' => $productId('Azúcar Ledesma 1kg')],
            ['name' => 'Pack degustación de mate',    'description' => 'Yerba + bombilla + manual de cebado',        'price' => 18.00,  'required_product_id' => $productId('Yerba Mate La Merced 500g')],
            ['name' => 'Cena maridada con vino',      'description' => 'Curaduría de menú con Malbec',               'price' => 120.00, 'required_product_id' => $productId('Vino Malbec Trapiche 750ml')],
            ['name' => 'Taller de pastelería',        'description' => 'Clase práctica con materia prima incluida',  'price' => 90.00,  'required_product_id' => $productId('Harina 000 Pureza 1kg')],
            ['name' => 'Catering empresa',            'description' => 'Servicio de café para reunión',              'price' => 60.00,  'required_product_id' => $productId('Café Cabrales Torrado 250g')],
            ['name' => 'Endulzado para evento',       'description' => 'Mesa dulce armada con repostería',           'price' => 150.00, 'required_product_id' => $productId('Azúcar Ledesma 1kg')],
        ];

        foreach ($services as $data) {
            Service::create($data);
        }
    }
}
