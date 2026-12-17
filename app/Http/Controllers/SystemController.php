<?php

namespace App\Http\Controllers;

use App\System\SystemDiagnostics;
use Illuminate\Http\JsonResponse;

class SystemController extends Controller
{
    public function __construct(private readonly SystemDiagnostics $diagnostics) {}

    /** État léger : worker et planificateur (aucun processus lancé). */
    public function status(): JsonResponse
    {
        return response()->json(['data' => $this->diagnostics->status()]);
    }

    /** Diagnostic complet : versions des outils, disque, nettoyage. */
    public function health(): JsonResponse
    {
        return response()->json(['data' => $this->diagnostics->health()]);
    }
}
