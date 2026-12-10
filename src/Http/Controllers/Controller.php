<?php

namespace Larafire\Http\Controllers;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Routing\Controller as BaseController;
use Illuminate\Support\Facades\Gate;

abstract class Controller extends BaseController
{
    /**
     * @param  mixed  $arguments
     *
     * @throws AuthorizationException
     */
    public function authorize(mixed $ability, mixed $arguments = []): void
    {
        Gate::authorize($ability, $arguments);
    }
}
