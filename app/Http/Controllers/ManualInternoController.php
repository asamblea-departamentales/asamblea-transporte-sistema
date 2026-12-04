<?php

namespace App\Http\Controllers;

use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ManualInternoController extends Controller
{
    /**
     * Lista blanca de manuales internos confidenciales.
     * Evita path traversal y sirve únicamente documentos ubicados fuera de public/.
     *
     * @var array<string, array{pdf: string, html: string, filename: string}>
     */
    private const MANUALES = [
        'manual-super-admin' => [
            'pdf' => 'docs/internos/manual_super_admin.pdf',
            'html' => 'docs/internos/manual_super_admin.html',
            'filename' => 'Manual_Rol_Super_Admin.pdf',
        ],
        'manual-mantenimiento' => [
            'pdf' => 'docs/internos/manual_mantenimiento.pdf',
            'html' => 'docs/internos/manual_mantenimiento.html',
            'filename' => 'Manual_Mantenimiento_Sistema_Transporte.pdf',
        ],
    ];

    public function show(string $manual): BinaryFileResponse
    {
        if (! array_key_exists($manual, self::MANUALES)) {
            abort(404);
        }

        $entry = self::MANUALES[$manual];
        $pdfPath = base_path($entry['pdf']);

        if (is_file($pdfPath)) {
            return response()->file($pdfPath, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="'.$entry['filename'].'"',
                'Cache-Control' => 'private, no-store, max-age=0',
            ]);
        }

        $htmlPath = base_path($entry['html']);

        if (is_file($htmlPath)) {
            return response()->file($htmlPath, [
                'Content-Type' => 'text/html; charset=UTF-8',
                'Cache-Control' => 'private, no-store, max-age=0',
            ]);
        }

        abort(404);
    }
}
