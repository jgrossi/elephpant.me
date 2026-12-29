<?php

use Illuminate\Support\Facades\Route;

Route::namespace('App\Http\Controllers')->group(function (): void {
    Auth::routes(['verify' => true]);

    Route::redirect('/home', '/');
    Route::redirect('/openapi.yaml', '/docs.openapi');
    Route::get('/', 'HomeController@index')->name('home');
    Route::get('/species', 'ElephpantController@index')->name('elephpants.index');
    Route::get('/herd/{username}', 'HerdController@show')->name('herds.show');
    Route::get('/ranking', 'RankingController@index')->name('rankings.index');
    Route::get('/user/{username}', 'HerdController@show')->name('heard.show');
    Route::get('/statistics', 'StatisticsController@index')->name('statistics.index');

    Route::middleware(['auth'])->group(function (): void {
        Route::get('/herd/compare/{username0}/{username1}', 'HerdController@compare')->name('herds.compare');
        Route::get('/my-herd', 'HerdController@edit')->name('herds.edit');
        Route::get('/my-herd/stats', 'HerdController@stats')->name('herds.stats');
        Route::get('/trade', 'TradeController@index')->name('trades.index');
        Route::get('/trade/senders/{elephpantId}', 'TradeController@senders')->name('trades.senders');
        Route::get('/trade/receivers/{elephpantId}', 'TradeController@receivers')->name('trades.receivers');
        Route::put('/adoption/{elephpant}', 'AdoptionController@update')->name('adoptions.update');
        Route::get('/photo/create', 'PhotoController@create')->name('photos.create');
        Route::post('/photo', 'PhotoController@store')->name('photos.store');
        Route::post('/message', 'MessageController@store')->name('messages.store');
        Route::get('/conversations', 'MessageController@conversations')->name('messages.conversations');
        Route::get('/conversations/{username}', 'MessageController@conversation')->name('messages.conversation');
        Route::get('/profile', 'ProfileController@edit')->name('profile.edit');
        Route::put('/profile', 'ProfileController@update')->name('profile.update');
        Route::view('/api-tokens', 'api-tokens.index')->name('api-tokens.index');
        Route::view('/settings', 'settings.index')->name('settings.index');
    });
});
