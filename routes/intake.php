<?php

use App\Http\Routing\IntakeRoutes;
use Illuminate\Routing\Router;

// Registered before routes/web.php (see bootstrap/app.php): the application's own "/" has no host and would win on
// the public host otherwise. Nothing is registered while INTAKE_DOMAIN is empty.
IntakeRoutes::register(app(Router::class), config('intake.domain'));
