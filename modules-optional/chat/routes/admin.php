<?php

declare(strict_types=1);

/** Chat, admin side: loaded under /api/v1/admin with rbac.auto (the route name is the permission). */

use Illuminate\Support\Facades\Route;
use Modules\Chat\Http\Controllers\Admin\ChatController;

Route::controller(ChatController::class)->prefix('chat')->name('admin.chat.')->group(function () {
    Route::get('threads', 'index')->name('threads.index');
    Route::get('threads/{thread}/messages', 'messages')->whereNumber('thread')->name('threads.messages');
    Route::post('messages/{message}/hide', 'hide')->whereNumber('message')->name('messages.hide');
    Route::post('messages/{message}/unhide', 'unhide')->whereNumber('message')->name('messages.unhide');
});
