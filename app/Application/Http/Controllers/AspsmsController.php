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

    public function cancel($smsId)
    {
        $sms = AspsmsBusiness::cancel($smsId);

        return response()->json(['data' => $sms]);
    }
}
