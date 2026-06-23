<?php

use Illuminate\Support\Facades\Route;
use Modules\PixManagement\Http\Controllers\Web\BtgAuthController;
use Modules\PixManagement\Http\Controllers\Web\BtgStatusController;

Route::group(['prefix' => 'admin/pix', 'as' => 'admin.pix.'], function () {

    Route::get('status', [BtgStatusController::class, 'index'])->name('status');
    Route::get('btg/connect', [BtgAuthController::class, 'connect'])->name('btg.connect');
    Route::get('btg/callback', [BtgAuthController::class, 'callback'])->name('btg.callback');

});
