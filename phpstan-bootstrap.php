<?php

use Creopse\Creopse\Models\User;

// As in every site: without it, Auth::user() is taken for the user of Laravel,
// which has neither roles nor tokens.
config(['auth.providers.users.model' => User::class]);
