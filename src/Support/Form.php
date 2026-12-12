<?php

namespace Larafire\Support;

use Illuminate\Support\HtmlString;
use Illuminate\Support\ViewErrorBag;

/**
 * Minimal HTML form helpers so the package does not require laravelcollective/html.
 */
final class Form
{
    private static object|array|null $model = null;

    /**
     * @param  array<string, mixed>  $options
     */
    public static function open(array $options = []): HtmlString
    {
        self::$model = null;

        $method = strtoupper((string) ($options['method'] ?? 'POST'));
        $spoof = in_array($method, ['PUT', 'PATCH', 'DELETE'], true) ? $method : null;
        $htmlMethod = $spoof ? 'POST' : $method;

        $action = self::resolveAction($options);
        $attrs = self::attributes(array_merge($options, [
            'method' => $htmlMethod,
            'action' => $action,
        ]), ['method', 'action', 'route', 'url', 'files']);

        $html = '<form method="'.$htmlMethod.'" action="'.e($action).'"'.$attrs.'>';
        $html .= csrf_field();

        if ($spoof) {
            $html .= method_field($spoof);
        }

        return new HtmlString($html);
    }

    /**
     * Same contract as laravelcollective: the model may be an object, an array (e.g. $_REQUEST) or null.
     *
     * @param  object|array<string, mixed>|null  $model
     * @param  array<string, mixed>  $options
     */
    public static function model(object|array|null $model, array $options = []): HtmlString
    {
        $html = self::open($options);
        self::$model = $model;

        return $html;
    }

    public static function close(): HtmlString
    {
        self::$model = null;

        return new HtmlString('</form>');
    }

    /**
     * @param  array<string, mixed>  $options
     */
    public static function label(string $name, string $value = '', array $options = [], bool $escape = true): HtmlString
    {
        $attrs = self::attributes($options);
        $text = $escape ? e($value ?: $name) : ($value ?: $name);

        return new HtmlString('<label for="'.e($name).'"'.$attrs.'>'.$text.'</label>');
    }

    /**
     * @param  array<string, mixed>  $options
     */
    public static function text(string $name, mixed $value = null, array $options = []): HtmlString
    {
        return self::input('text', $name, $value, $options);
    }

    /**
     * @param  array<string, mixed>  $options
     */
    public static function number(string $name, mixed $value = null, array $options = []): HtmlString
    {
        return self::input('number', $name, $value, $options);
    }

    /**
     * @param  array<string, mixed>  $options
     */
    public static function datetimeLocal(string $name, mixed $value = null, array $options = []): HtmlString
    {
        return self::input('datetime-local', $name, $value, $options);
    }

    /**
     * @param  array<string, mixed>  $options
     */
    public static function textarea(string $name, mixed $value = null, array $options = []): HtmlString
    {
        $value = e((string) self::value($name, $value));
        $attrs = self::attributes(array_merge(['name' => $name, 'id' => $name], $options), ['name', 'id']);

        return new HtmlString('<textarea name="'.e($name).'" id="'.e($name).'"'.$attrs.'>'.$value.'</textarea>');
    }

    /**
     * @param  array<string|int, string>  $list
     * @param  array<string, mixed>  $options
     */
    public static function select(string $name, array $list = [], mixed $selected = null, array $options = []): HtmlString
    {
        $selected = self::value($name, $selected);
        $attrs = self::attributes(array_merge(['name' => $name, 'id' => $name], $options), ['name', 'id']);

        $html = '<select name="'.e($name).'" id="'.e($name).'"'.$attrs.'>';

        foreach ($list as $key => $label) {
            $isSelected = (string) $selected === (string) $key ? ' selected' : '';
            $html .= '<option value="'.e((string) $key).'"'.$isSelected.'>'.e((string) $label).'</option>';
        }

        $html .= '</select>';

        return new HtmlString($html);
    }

    /**
     * @param  array<string, mixed>  $options
     */
    private static function input(string $type, string $name, mixed $value = null, array $options = []): HtmlString
    {
        $value = self::value($name, $value);
        $attrs = self::attributes(array_merge([
            'type' => $type,
            'name' => $name,
            'id' => $name,
            'value' => $value,
        ], $options), ['type', 'name', 'id', 'value']);

        return new HtmlString(
            '<input type="'.e($type).'" name="'.e($name).'" id="'.e($name).'" value="'.e((string) ($value ?? '')).'"'.$attrs.'>'
        );
    }

    private static function value(string $name, mixed $value = null): mixed
    {
        if ($value !== null) {
            return $value;
        }

        $old = old($name);

        if ($old !== null) {
            return $old;
        }

        if (self::$model !== null) {
            return data_get(self::$model, $name);
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $options
     */
    private static function resolveAction(array $options): string
    {
        if (isset($options['url'])) {
            return (string) $options['url'];
        }

        if (isset($options['route'])) {
            $route = $options['route'];

            if (is_array($route)) {
                $name = array_shift($route);

                return route($name, $route);
            }

            return route((string) $route);
        }

        return url()->current();
    }

    /**
     * @param  array<string, mixed>  $options
     * @param  list<string>  $skip
     */
    private static function attributes(array $options, array $skip = []): string
    {
        $html = '';

        foreach ($options as $key => $value) {
            if (in_array($key, $skip, true) || $value === null || $value === false) {
                continue;
            }

            if ($value === true) {
                $html .= ' '.e((string) $key);

                continue;
            }

            if (! is_scalar($value)) {
                continue;
            }

            $html .= ' '.e((string) $key).'="'.e((string) $value).'"';
        }

        /** @var ViewErrorBag $errors */
        $errors = session()->get('errors', app(ViewErrorBag::class));

        if (isset($options['name']) && $errors instanceof ViewErrorBag && $errors->has((string) $options['name'])) {
            // keep class as provided; host CSS can style is-invalid if added by views
        }

        return $html;
    }
}
