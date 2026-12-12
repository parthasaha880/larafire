# Modules/Firewall (LaraFire bridge)

Created by `php artisan larafire:install` for apps that use nwidart/laravel-modules.

It contains no code. It only exists so that:

- the app's sidebar, which includes `{module}::partials.menu` for every enabled module, shows the
  Firewall group (the view itself comes from the parthasaha880/larafire package), and
- permission seeders that read `Modules/*/config/permissions.php` pick up the Firewall permissions.

Routes, controllers and the WAF live in the package. `php artisan larafire:uninstall` removes this folder.
