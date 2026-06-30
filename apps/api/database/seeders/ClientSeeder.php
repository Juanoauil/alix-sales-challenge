<?php

namespace Database\Seeders;

use App\Models\Client;
use Illuminate\Database\Seeder;

class ClientSeeder extends Seeder
{
    public function run(): void
    {
        $clients = [
            ['name' => 'Juan Pérez',        'email' => 'juan.perez@gmail.com',          'phone' => '+54 9 11 4567-8901'],
            ['name' => 'María Rodríguez',   'email' => 'maria.rodriguez@gmail.com',     'phone' => '+54 9 11 5234-7812'],
            ['name' => 'Carlos González',   'email' => null,                            'phone' => '+54 9 11 6789-1234'],
            ['name' => 'Lucía Martínez',    'email' => 'lucia.martinez@hotmail.com',    'phone' => '+54 9 11 3456-7890'],
            ['name' => 'Diego Fernández',   'email' => null,                            'phone' => '+54 9 11 8901-2345'],
            ['name' => 'Sofía López',       'email' => 'sofia.lopez@yahoo.com.ar',      'phone' => null],
            ['name' => 'Martín Gómez',      'email' => 'martin.gomez@gmail.com',        'phone' => '+54 9 11 2345-6789'],
            ['name' => 'Valentina Sánchez', 'email' => null,                            'phone' => '+54 9 11 7890-1234'],
            ['name' => 'Federico Ramírez',  'email' => 'federico.ramirez@gmail.com',    'phone' => '+54 9 11 4321-9876'],
            ['name' => 'Camila Díaz',       'email' => 'camila.diaz@hotmail.com',       'phone' => null],
            ['name' => 'Tomás Romero',      'email' => null,                            'phone' => '+54 9 11 1234-5678'],
            ['name' => 'Florencia Álvarez', 'email' => 'florencia.alvarez@gmail.com',   'phone' => '+54 9 11 9876-5432'],
        ];

        foreach ($clients as $data) {
            Client::create($data);
        }
    }
}
