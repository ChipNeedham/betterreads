<?php

use App\Http\Controllers\Api\V1\AuthorBookController;
use App\Http\Controllers\Api\V1\BookController;
use App\Http\Controllers\Api\V1\BookShelvingController;
use App\Http\Controllers\Api\V1\GoodreadsConnectionController;
use App\Http\Controllers\Api\V1\SearchController;
use App\Http\Controllers\Api\V1\ShelfController;
use App\Http\Controllers\Api\V1\TokenController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(function () {
    Route::post('tokens', [TokenController::class, 'store'])->middleware('throttle:10,1')->name('tokens.store');

    Route::middleware(['auth:sanctum', 'throttle:60,1'])->group(function () {
        Route::delete('tokens/current', [TokenController::class, 'destroy'])->name('tokens.destroy');

        Route::get('goodreads', [GoodreadsConnectionController::class, 'show'])->name('goodreads.show');
        Route::put('goodreads', [GoodreadsConnectionController::class, 'store'])->name('goodreads.store');
        Route::delete('goodreads', [GoodreadsConnectionController::class, 'destroy'])->name('goodreads.destroy');

        Route::get('search', [SearchController::class, 'index'])->name('search');
        Route::get('search/suggestions', [SearchController::class, 'suggestions'])->name('search.suggestions');

        Route::get('books/isbn/{isbn}', [BookController::class, 'isbn'])->name('books.isbn');
        Route::get('books/{book}', [BookController::class, 'show'])->whereNumber('book')->name('books.show');
        Route::get('books/{book}/reviews', [BookController::class, 'reviews'])->whereNumber('book')->name('books.reviews');
        Route::get('books/{book}/editions', [BookController::class, 'editions'])->whereNumber('book')->name('books.editions');

        Route::get('books/{book}/shelving', [BookShelvingController::class, 'show'])->whereNumber('book')->name('books.shelving.show');
        Route::put('books/{book}/shelving', [BookShelvingController::class, 'update'])->whereNumber('book')->name('books.shelving.update');
        Route::delete('books/{book}/shelving', [BookShelvingController::class, 'destroy'])->whereNumber('book')->name('books.shelving.destroy');

        Route::get('authors/{author}/books', [AuthorBookController::class, 'index'])->whereNumber('author')->name('authors.books');

        Route::get('users/{goodreadsUser}/shelves/{shelf}', [ShelfController::class, 'show'])
            ->where('goodreadsUser', 'me|\d+')->name('users.shelves.show');
    });
});
