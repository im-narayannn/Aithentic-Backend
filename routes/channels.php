<?php

use Illuminate\Support\Facades\Broadcast;

/*
|--------------------------------------------------------------------------
| Broadcast Channels
|--------------------------------------------------------------------------
|
| Here you may register all of the event broadcasting channels that your
| application supports. The given channel authorization callbacks are
| used to check if an authenticated user can listen to the channel.
|
*/

Broadcast::channel('files.{userId}', function ($user, $userId){
    return $user->UserId == $userId;
});

/*
    channel belongs to bulk asset upload
*/
Broadcast::channel('user.events.{userId}', function ($user, $userId){
    return $user->UserId == $userId;
});
