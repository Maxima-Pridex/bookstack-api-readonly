<?php

use BookStack\Api\UserApiTokenController;
use BookStack\Facades\Theme;
use BookStack\Theming\ThemeEvents;
use BookStack\Theming\ThemeViews;
use Illuminate\Contracts\Http\Kernel;
use ApiReadOnly\ReadOnlyMiddleware;
use ApiReadOnly\TokenController;

require_once __DIR__ . '/src/TokenRestrictions.php';
require_once __DIR__ . '/src/ReadOnlyMiddleware.php';
require_once __DIR__ . '/src/TokenController.php';
require_once __DIR__ . '/src/Messages.php';

Theme::listen(ThemeEvents::APP_BOOT, function ($app): void {
    // Retain native authentication and controller authorization.
    $app->make(Kernel::class)->appendMiddlewareToGroup('api', ReadOnlyMiddleware::class);
    $app->bind(UserApiTokenController::class, TokenController::class);
});

Theme::listen(ThemeEvents::THEME_REGISTER_VIEWS, function (ThemeViews $views): void {
    $views->renderAfter('users.api-tokens.parts.form', 'api-readonly.field');
    $views->renderAfter('users.api-tokens.parts.list', 'api-readonly.badges');
});
