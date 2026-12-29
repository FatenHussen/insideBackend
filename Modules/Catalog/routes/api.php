<?php

use Illuminate\Support\Facades\Route;
use Modules\Catalog\Http\Controllers\Api\V1\CatalogController;

Route::get('public/catalog/property-types/{propertyType}/attributes', [CatalogController::class, 'formSchema'])->whereUuid('propertyType')->name('public.catalog.form-schema');
Route::get('public/catalog/{resource}', [CatalogController::class, 'publicIndex'])
    ->whereIn('resource', ['regions', 'neighborhoods', 'property-types', 'property-purposes'])->name('public.catalog.index');

Route::prefix('admin/catalog')->name('admin.catalog.')->middleware(['staff.auth'])->group(function (): void {
    Route::get('{resource}', [CatalogController::class, 'index'])->middleware('permission:catalog.view,staff')->name('index');
    Route::post('{resource}', [CatalogController::class, 'store'])->middleware('permission:catalog.manage,staff')->name('store');
    Route::patch('{resource}/{id}', [CatalogController::class, 'update'])->whereUuid('id')->middleware('permission:catalog.manage,staff')->name('update');
    Route::get('property-types/{propertyType}/attributes', [CatalogController::class, 'attributeMappings'])->whereUuid('propertyType')->middleware('permission:catalog.view,staff')->name('attributes.index');
    Route::put('property-types/{propertyType}/attributes', [CatalogController::class, 'mapAttribute'])->whereUuid('propertyType')->middleware('permission:catalog.manage,staff')->name('attributes.map');
});
