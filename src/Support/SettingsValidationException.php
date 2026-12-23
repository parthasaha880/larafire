<?php

namespace Larafire\Support;

/**
 * One or more setting values were refused; nothing was saved.
 */
final class SettingsValidationException extends \InvalidArgumentException
{
    /**
     * @param  array<string, string>  $errors  key => message
     */
    public function __construct(public readonly array $errors)
    {
        parent::__construct(implode(' ', array_map(fn ($k, $m) => $k.': '.$m, array_keys($errors), $errors)));
    }
}
