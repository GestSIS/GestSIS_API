<?php

namespace App\Application\Http\Controllers;

use App\Domaine\Business\SisParamBusiness;
use App\Models\SisParam;
use Closure;
use Illuminate\Http\Request;

class SisParamController extends Controller
{
    public function index()
    {
        $params = SisParam::first();

        return response()->json(['data' => $params]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'nom' => 'required|string',
            'rue' => 'required|string',
            'numero' => 'required|string',
            'district' => 'required|string',
            'no_arrondissement' => 'required|string',
            'telephone' => 'required|string',
            'email' => 'required|string',
            'localite_id' => 'required|integer',
            'sapeur_id' => 'required|integer',
            'iban' => ['required', 'string', function (string $attribute, string $value, Closure $fail): void {
                if (!SisParamBusiness::estIbanValide($value)) {
                    $fail("L'IBAN doit être un IBAN suisse valide (pas un QR-IBAN).");
                }
            }],
            'bic' => 'required|string',
        ]);

        $params = SisParamBusiness::updateParams($data);

        return response()->json(['data' => $params], 201);
    }
}
