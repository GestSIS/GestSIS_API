<?php

namespace App\Application\Http\Controllers;

use App\Domaine\Business\AspsmsBusiness;
use Illuminate\Http\Request;

class AspsmsController extends Controller
{
    public function credit()
    {
        $credit = AspsmsBusiness::getCredit();
        return response()->json(['data' => $credit]);
    }

    public function send(Request $request)
    {
        $data = $request->validate([
            'message' => 'required|string',
            // 'origin' => 'required|string', // Pas pour le moment
            'differe' => 'boolean',
            'date' => 'nullable|string',
            'contacts.*.numero' => 'required|string',
            'contacts.*.sapeurId' => 'nullable|integer',
            'exerciceId' => 'nullable|integer',
        ]);

        $sisKey = $request->header('Sis-Key');
        $params = AspsmsBusiness::send($data, $sisKey);

        return response()->json(['data' => $params]);
    }

    public function cancel(Request $request, int $smsId)
    {
        $data = $request->validate([
            'numero_ids' => 'array',
            'numero_ids.*' => 'integer',
        ]);

        $sms = AspsmsBusiness::cancel($smsId, $data['numero_ids'] ?? null);

        return response()->json(['data' => $sms]);
    }
}
