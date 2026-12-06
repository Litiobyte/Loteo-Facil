<?php

use App\Http\Controllers\CommunicationPixelController;
use App\Http\Controllers\CommunityLogoController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\DocumentFileController;
use App\Http\Controllers\FinancialReceiptPreviewController;
use App\Http\Controllers\ParticipationReceiptController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::post('/contacto', ContactController::class)
    ->middleware('throttle:5,1')
    ->name('contact.submit');

Route::get('/health', function () {
    return response()->json([
        'status' => 'ok',
        'service' => config('app.name'),
    ]);
});

Route::get('/communications/open/{token}', CommunicationPixelController::class)->name('communications.pixel');

Route::get('/documents/{document}/{action}', DocumentFileController::class)
    ->whereIn('action', ['preview', 'download'])
    ->name('documents.file');

Route::get('/financial-receipts/preview/{filename}', FinancialReceiptPreviewController::class)
    ->middleware('auth')
    ->name('financial-receipts.preview');

Route::get('/community/logo', CommunityLogoController::class)->middleware('auth')->name('community.logo');

Route::get('/participations/receipts/{contribution}/{action}', ParticipationReceiptController::class)
    ->whereIn('action', ['preview', 'download'])
    ->name('participations.receipt');
