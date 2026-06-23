<?php

use Illuminate\Support\Facades\Route;
use Modules\PixManagement\Http\Controllers\Api\V1\PixController;

Route::group(['prefix' => 'v1', 'as' => 'v1.pix.'], function () {

    // Gera cobrança Pix via BTG Pactual
    // POST /api/v1/pix/generate
    Route::post('pix/generate', [PixController::class, 'generate']);

    // Polling: verifica se o pagamento foi confirmado
    // GET /api/v1/pix/status?trip_id=xxx
    Route::get('pix/status', [PixController::class, 'status']);

    // Webhook receptor do BTG Pactual
    // POST /api/v1/pix/webhook
    Route::post('pix/webhook', [PixController::class, 'webhook']);

    // Solicita devolução do Pix (corrida cancelada)
    // POST /api/v1/pix/refund  { trip_id }
    Route::post('pix/refund', [PixController::class, 'refund']);

});
