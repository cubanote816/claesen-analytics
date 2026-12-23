<?php

use Illuminate\Support\Facades\Route;
use Modules\Magazijn\Http\Controllers\ExportController;
use Modules\Magazijn\Http\Controllers\MeController;
use Modules\Magazijn\Http\Controllers\ProductController;

// Cada límite lleva su nombre: sin él, Laravel suma todas las rutas en un solo contador por usuario
// Prefijo api/v1/magazijn y acceso (config('magazijn.middleware')): RouteServiceProvider
Route::get('me', MeController::class)->name('me');
Route::get('summary', [ProductController::class, 'summary'])->name('summary');
Route::get('products', [ProductController::class, 'index'])->name('products.index');
Route::get('products/lookup', [ProductController::class, 'lookup'])->middleware('throttle:120,1,magazijn-lookup')->name('products.lookup');
// Consulta CAFCA en vivo: límite más bajo para no cargar el ERP
Route::get('products/search', [ProductController::class, 'search'])->middleware('throttle:40,1,magazijn-search')->name('products.search');
Route::post('products/{product}/counts', [ProductController::class, 'storeCount'])->whereNumber('product')->middleware('throttle:120,1,magazijn-count')->name('products.counts.store');
// KNX-83: a location assigned from the app to an article without a CAFCA position
Route::get('warehouses', [ProductController::class, 'warehouses'])->name('warehouses');
Route::put('products/{product}/location', [ProductController::class, 'setLocation'])->whereNumber('product')->middleware('throttle:60,1,magazijn-location')->name('products.location.set');
Route::delete('products/{product}/location', [ProductController::class, 'removeLocation'])->whereNumber('product')->middleware('throttle:60,1,magazijn-location')->name('products.location.remove');
// KNX-85: write the count of an article to CAFCA (kill switch + permission; preview or send)
Route::post('products/{product}/cafca', [ProductController::class, 'sendToCafca'])->whereNumber('product')->middleware('throttle:20,1,magazijn-cafca')->name('products.cafca');
Route::get('export', ExportController::class)->middleware('throttle:10,1,magazijn-export')->name('export');
