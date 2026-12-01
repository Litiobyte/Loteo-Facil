<?php

namespace Database\Seeders;

use App\Models\DocumentType;
use Illuminate\Database\Seeder;

class DocumentTypeSeeder extends Seeder
{
    private const PDF = ['application/pdf'];
    private const PDF_JPEG_PNG = ['application/pdf', 'image/jpeg', 'image/png'];
    private const PDF_JPEG_PNG_WEBP = ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'];

    /**
     * Catálogo base de tipos de documento de la comunidad.
     */
    public function run(): void
    {
        $types = [
            [
                'name' => 'Estatutos de la sociedad',
                'description' => 'Estatutos, constitución y modificaciones.',
                'default_visibility' => 'community',
                'modules' => ['comunidad'],
                'allowed_mimes' => self::PDF,
                'max_files' => 10,
                'max_size_kb' => 10240,
            ],
            [
                'name' => 'Libro de accionistas',
                'description' => 'Registro de accionistas y participaciones.',
                'default_visibility' => 'admin',
                'modules' => ['comunidad'],
                'allowed_mimes' => self::PDF,
                'max_files' => 10,
                'max_size_kb' => 10240,
            ],
            [
                'name' => 'Actas',
                'description' => 'Actas de asambleas, reuniones y directorio.',
                'default_visibility' => 'admin',
                'modules' => ['comunidad'],
                'allowed_mimes' => self::PDF,
                'max_files' => 10,
                'max_size_kb' => 10240,
            ],
            [
                'name' => 'Reglamentos internos',
                'description' => 'Normas y reglamentos comunitarios.',
                'default_visibility' => 'community',
                'modules' => ['comunidad'],
                'allowed_mimes' => self::PDF,
                'max_files' => 10,
                'max_size_kb' => 10240,
            ],
            [
                'name' => 'Documentación del SII',
                'description' => 'Registros y certificados tributarios.',
                'default_visibility' => 'admin',
                'modules' => ['comunidad', 'acciones', 'lotes'],
                'allowed_mimes' => self::PDF_JPEG_PNG,
                'max_files' => 10,
                'max_size_kb' => 10240,
            ],
            [
                'name' => 'Escrituras y certificados registrales',
                'description' => 'Escrituras, inscripciones, dominio y servidumbres.',
                'default_visibility' => 'admin',
                'modules' => ['comunidad', 'lotes'],
                'allowed_mimes' => self::PDF,
                'max_files' => 10,
                'max_size_kb' => 30720,
            ],
            [
                'name' => 'Planos y estudios técnicos',
                'description' => 'Topografía, informes forestales y estudios de ingeniería.',
                'default_visibility' => 'community',
                'modules' => ['comunidad', 'lotes'],
                'allowed_mimes' => self::PDF_JPEG_PNG_WEBP,
                'max_files' => 10,
                'max_size_kb' => 30720,
            ],
            [
                'name' => 'Permisos y resoluciones',
                'description' => 'Autorizaciones y certificaciones de organismos públicos.',
                'default_visibility' => 'admin',
                'modules' => ['comunidad', 'lotes'],
                'allowed_mimes' => self::PDF_JPEG_PNG,
                'max_files' => 10,
                'max_size_kb' => 10240,
            ],
            [
                'name' => 'Contratos y convenios',
                'description' => 'Contratos con proveedores, terceros y propietarios.',
                'default_visibility' => 'admin',
                'modules' => ['comunidad', 'finanzas', 'acciones', 'lotes'],
                'allowed_mimes' => self::PDF,
                'max_files' => 5,
                'max_size_kb' => 10240,
            ],
            [
                'name' => 'Comprobante de pago',
                'description' => 'Transferencias, depósitos y recibos de pago.',
                'default_visibility' => 'admin',
                'modules' => ['finanzas', 'acciones'],
                'allowed_mimes' => self::PDF_JPEG_PNG_WEBP,
                'max_files' => 5,
                'max_size_kb' => 10240,
            ],
            [
                'name' => 'Facturas y boletas',
                'description' => 'Facturas, boletas de compra y de honorarios.',
                'default_visibility' => 'admin',
                'modules' => ['finanzas'],
                'allowed_mimes' => self::PDF_JPEG_PNG_WEBP,
                'max_files' => 5,
                'max_size_kb' => 10240,
            ],
            [
                'name' => 'Cotización',
                'description' => 'Presupuestos y propuestas económicas.',
                'default_visibility' => 'admin',
                'modules' => ['finanzas'],
                'allowed_mimes' => self::PDF_JPEG_PNG_WEBP,
                'max_files' => 5,
                'max_size_kb' => 10240,
            ],
            [
                'name' => 'Documentación financiera',
                'description' => 'Balances, cartolas, contribuciones y rendiciones.',
                'default_visibility' => 'admin',
                'modules' => ['finanzas', 'comunidad'],
                'allowed_mimes' => self::PDF_JPEG_PNG,
                'max_files' => 10,
                'max_size_kb' => 10240,
            ],
            [
                'name' => 'Documento con CVE',
                'description' => 'Documento con código de verificación electrónica.',
                'default_visibility' => 'owner',
                'modules' => ['acciones'],
                'allowed_mimes' => self::PDF,
                'max_files' => 5,
                'max_size_kb' => 10240,
            ],
            [
                'name' => 'Compraventa y cesión de acciones',
                'description' => 'Documentos que acreditan operaciones y titularidad de acciones.',
                'default_visibility' => 'owner',
                'modules' => ['acciones'],
                'allowed_mimes' => self::PDF,
                'max_files' => 5,
                'max_size_kb' => 10240,
            ],
            [
                'name' => 'Otros documentos',
                'description' => 'Documentación complementaria no clasificada.',
                'default_visibility' => 'admin',
                'modules' => ['comunidad', 'finanzas', 'acciones', 'lotes'],
                'allowed_mimes' => self::PDF_JPEG_PNG_WEBP,
                'max_files' => 10,
                'max_size_kb' => 10240,
            ],
        ];

        foreach ($types as $type) {
            $documentType = DocumentType::query()->firstOrCreate(
                ['community_id' => 1, 'name' => $type['name']],
                [
                    'description' => $type['description'],
                    'default_visibility' => $type['default_visibility'],
                    'is_active' => true,
                    'settings' => [
                        'allowed_mimes' => $type['allowed_mimes'],
                        'max_files' => $type['max_files'],
                        'max_size_kb' => $type['max_size_kb'],
                        'required' => false,
                    ],
                ],
            );

            foreach ($type['modules'] as $module) {
                $documentType->modules()->firstOrCreate(['module_key' => $module]);
            }
        }
    }
}
