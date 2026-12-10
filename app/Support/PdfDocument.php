<?php

namespace App\Support;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

/**
 * One document, two ways out: downloaded as a PDF, or (with ?print=1) opened in the browser and printed.
 * Both use the same template, so the paper always matches the PDF (see pdf/_print).
 */
class PdfDocument
{
    public static function respond(Request $request, string $view, array $data, string $filename, string $orientation = 'portrait')
    {
        if ($request->boolean('print')) {
            return response()->view($view, $data + ['forPrint' => true, 'printOrientation' => $orientation]);
        }

        return Pdf::loadView($view, $data)->setPaper('a4', $orientation)->download($filename);
    }
}
