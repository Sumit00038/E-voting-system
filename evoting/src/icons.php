<?php
/**
 * Local SVG icon helper. The icon set lives in assets/icons.svg.
 */
declare(strict_types=1);

function icon(string $name, string $class = '', ?string $base = null): string
{
    $base = $base ?? (string) ($GLOBALS['icon_base'] ?? 'assets/icons.svg');
    $name = preg_replace('/[^a-z0-9-]/', '', strtolower($name)) ?? '';
    $cls = 'icon' . ($class !== '' ? ' ' . e($class) : '');
    return '<svg class="' . $cls . '" aria-hidden="true" focusable="false"><use href="'
        . e($base) . '#i-' . e($name) . '"></use></svg>';
}
