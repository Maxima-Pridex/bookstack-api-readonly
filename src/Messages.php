<?php
namespace ApiReadOnly;

final class Messages
{
    public static function root(): string
    {
        return dirname(__DIR__);
    }

    public static function get(?string $locale = null): array
    {
        $locale = $locale ?? app()->getLocale();
        $language = strtolower(explode('-', str_replace('_', '-', $locale))[0]);
        return require dirname(__DIR__) . '/lang/' . ($language === 'ru' ? 'ru' : 'en') . '/api-readonly.php';
    }
}
