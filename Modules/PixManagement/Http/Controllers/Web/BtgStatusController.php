<?php

namespace Modules\PixManagement\Http\Controllers\Web;

use Illuminate\Routing\Controller;
use Modules\PixManagement\Models\BtgToken;

class BtgStatusController extends Controller
{
    public function index()
    {
        $token = BtgToken::latest()->first();

        $status = 'disconnected';
        $daysRemaining = 0;
        $refreshExpiresAt = null;

        if ($token) {
            $daysRemaining = $token->daysUntilRefreshExpires();
            $refreshExpiresAt = $token->refresh_expires_at;

            if (!$token->isRefreshTokenValid()) {
                $status = 'expired';
            } elseif ($daysRemaining <= 14) {
                $status = 'expiring_soon';
            } else {
                $status = 'connected';
            }
        }

        return view('pixmanagement::btg-status', compact(
            'token', 'status', 'daysRemaining', 'refreshExpiresAt'
        ));
    }
}
