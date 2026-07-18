<?php

use App\Broadcasting\KdsChannel;
use App\Broadcasting\ReceptionChannel;
use App\Broadcasting\SessionChannel;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function (User $user, $id) {
    return (int) $user->id === (int) $id;
});

// A guest's own tab stream — authorized by the device cookie hash, not a login.
Broadcast::channel('session.{uuid}', SessionChannel::class);

// The reception board — front-of-house staff of that restaurant only.
Broadcast::channel('restaurant.{restaurantId}.reception', ReceptionChannel::class);

// A KDS station board — kitchen staff (and owner) of that restaurant.
Broadcast::channel('restaurant.{restaurantId}.kds.{station}', KdsChannel::class);
