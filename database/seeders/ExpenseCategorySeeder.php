<?php

namespace Database\Seeders;

use App\Models\ExpenseCategory;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class ExpenseCategorySeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $categories = [
            [
                'name' => 'Administración',
                'description' => 'Gestión comunitaria y gastos administrativos.',
            ],
            [
                'name' => 'Contabilidad',
                'description' => 'Honorarios contables, balances y declaraciones tributarias.',
            ],
            [
                'name' => 'Ingeniería y estudios técnicos',
                'description' => 'Topografía, ingeniería forestal, estudios de suelo y factibilidad.',
            ],
            [
                'name' => 'Legal y notarial',
                'description' => 'Abogados, escrituras, notaría y Conservador de Bienes Raíces.',
            ],
            [
                'name' => 'Permisos y certificaciones',
                'description' => 'Trámites ante organismos públicos y certificaciones.',
            ],
            [
                'name' => 'Infraestructura',
                'description' => 'Caminos, accesos, instalaciones y obras comunitarias.',
            ],
            [
                'name' => 'Impuestos y gastos financieros',
                'description' => 'Contribuciones, impuestos y comisiones bancarias.',
            ],
            [
                'name' => 'Otros gastos',
                'description' => 'Gastos no clasificados en las categorías anteriores.',
            ],
        ];

        foreach ($categories as $category) {
            ExpenseCategory::query()->firstOrCreate(
                ['name' => $category['name']],
                [
                    'description' => $category['description'],
                    'is_active' => true,
                ]
            );
        }
    }
}
