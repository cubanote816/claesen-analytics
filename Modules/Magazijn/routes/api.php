<?php

use Illuminate\Support\Facades\Route;
use Modules\Magazijn\Http\Controllers\CandidateController;
use Modules\Magazijn\Http\Controllers\ExportController;
use Modules\Magazijn\Http\Controllers\MeController;
use Modules\Magazijn\Http\Controllers\PhotoController;
use Modules\Magazijn\Http\Controllers\ProductController;
use Modules\Magazijn\Http\Controllers\ZoneController;

// Cada límite lleva su nombre: sin él, Laravel suma todas las rutas en un solo contador por usuario
// Prefijo api/v1/magazijn y acceso (config('magazijn.middleware')): RouteServiceProvider
Route::get('me', MeController::class)->name('me');
Route::get('summary', [ProductController::class, 'summary'])->name('summary');
Route::get('products', [ProductController::class, 'index'])->name('products.index');
Route::get('products/lookup', [ProductController::class, 'lookup'])->middleware('throttle:120,1,magazijn-lookup')->name('products.lookup');
// Consulta CAFCA en vivo: límite más bajo para no cargar el ERP
Route::get('products/search', [ProductController::class, 'search'])->middleware('throttle:40,1,magazijn-search')->name('products.search');
// MAG-29: the app's typeahead (mirror only, never CAFCA) and the known brands; own limits, declared before any products/{product} route
Route::get('products/suggest', [ProductController::class, 'suggest'])->middleware('throttle:240,1,magazijn-product-suggest')->name('products.suggest');
Route::get('brands', [ProductController::class, 'brands'])->middleware('throttle:60,1,magazijn-brands')->name('brands');
Route::post('products/{product}/counts', [ProductController::class, 'storeCount'])->whereNumber('product')->middleware('throttle:120,1,magazijn-count')->name('products.counts.store');
// MAG-21: what the warehouse found while counting — a barcode/brand suggestion for the office and a photo of the article
Route::post('products/{product}/suggestions', [ProductController::class, 'storeSuggestions'])->whereNumber('product')->middleware('throttle:120,1,magazijn-suggestion')->name('products.suggestions.store');
Route::post('products/{product}/photos', [ProductController::class, 'storePhoto'])->whereNumber('product')->middleware('throttle:30,1,magazijn-product-photo')->name('products.photos.store');
// KNX-83: a location assigned from the app to an article without a CAFCA position
Route::get('warehouses', [ProductController::class, 'warehouses'])->name('warehouses');
Route::put('products/{product}/location', [ProductController::class, 'setLocation'])->whereNumber('product')->middleware('throttle:60,1,magazijn-location')->name('products.location.set');
Route::delete('products/{product}/location', [ProductController::class, 'removeLocation'])->whereNumber('product')->middleware('throttle:60,1,magazijn-location')->name('products.location.remove');
// KNX-85: write the count of an article to CAFCA (kill switch + permission; preview or send)
Route::post('products/{product}/cafca', [ProductController::class, 'sendToCafca'])->whereNumber('product')->middleware('throttle:20,1,magazijn-cafca')->name('products.cafca');
// MAG-24: several people counting — zones (CAFCA warehouses + own ones) with their progress, the soft claim «Ik tel: <zone>», my counts
Route::get('zones', [ZoneController::class, 'index'])->middleware('throttle:120,1,magazijn-zones')->name('zones.index');
Route::post('zones/{name}/presence', [ZoneController::class, 'enter'])->where('name', '.+')->middleware('throttle:60,1,magazijn-zone-presence')->name('zones.presence.enter');
Route::delete('zones/{name}/presence', [ZoneController::class, 'leave'])->where('name', '.+')->middleware('throttle:60,1,magazijn-zone-presence')->name('zones.presence.leave');
// MAG-26: the MAG-24 claim routes stay one release as aliases of presence (never 409), so an older app build keeps working. Deprecated.
Route::post('zones/{name}/claim', [ZoneController::class, 'claim'])->where('name', '.+')->middleware('throttle:60,1,magazijn-zone-claim')->name('zones.claim');
Route::delete('zones/{name}/claim', [ZoneController::class, 'release'])->where('name', '.+')->middleware('throttle:60,1,magazijn-zone-claim')->name('zones.release');
Route::get('my-counts', [ZoneController::class, 'myCounts'])->middleware('throttle:120,1,magazijn-my-counts')->name('my-counts');
Route::get('export', ExportController::class)->middleware('throttle:10,1,magazijn-export')->name('export');
// MAG-11: products that are not in CAFCA — suggestions ("is het een van deze?"), report, list, count while pending, optional photos
Route::post('candidates/suggest', [CandidateController::class, 'suggest'])->middleware('throttle:60,1,magazijn-candidate-suggest')->name('candidates.suggest');
// MAG-15: read 1–3 photos of a box with AI and give back the fields; stores nothing (503 ai_disabled, 502 ai_failed)
Route::post('candidates/analyze', [CandidateController::class, 'analyze'])->middleware('throttle:10,1,magazijn-candidate-analyze')->name('candidates.analyze');
Route::get('candidates', [CandidateController::class, 'index'])->middleware('throttle:120,1,magazijn-candidate-list')->name('candidates.index');
Route::post('candidates', [CandidateController::class, 'store'])->middleware('throttle:60,1,magazijn-candidate-store')->name('candidates.store');
Route::post('candidates/{candidate}/counts', [CandidateController::class, 'storeCount'])->whereNumber('candidate')->middleware('throttle:120,1,magazijn-candidate-count')->name('candidates.counts.store');
Route::post('candidates/{candidate}/photos', [CandidateController::class, 'storePhoto'])->whereNumber('candidate')->middleware('throttle:30,1,magazijn-candidate-photo')->name('candidates.photos.store');
// MAG-28: the photos through /api (the app origin proxies only /api and /sanctum): the latest photo of a product, one photo of a candidate
Route::get('products/{product}/photo', [PhotoController::class, 'product'])->whereNumber('product')->middleware('throttle:240,1,magazijn-photo')->name('products.photo');
Route::get('candidates/{candidate}/photos/{media}', [PhotoController::class, 'candidate'])->whereNumber(['candidate', 'media'])->middleware('throttle:240,1,magazijn-photo')->name('candidates.photos.show');
