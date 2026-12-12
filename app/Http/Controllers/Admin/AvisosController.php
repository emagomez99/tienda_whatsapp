<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\AvisosDelPanel;

/** Los números de los globitos del menú, para actualizarlos sin recargar. Ver AvisosDelPanel. */
class AvisosController extends Controller
{
    public function __invoke()
    {
        return response()->json(AvisosDelPanel::para(auth()->user()));
    }
}
